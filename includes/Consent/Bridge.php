<?php
/**
 * Relays the cookie banner's statistics choice to the recorder.
 *
 * @package MouseWitness
 */

namespace MouseWitness\Consent;

defined( 'ABSPATH' ) || exit;

/**
 * A small inline script (ES5) printed right before the recorder's tag, which
 * then carries `data-consent="api"`. It defines the command queue the install
 * guide documents, asks each source in order for the visitor's choice for the
 * statistics/analytics category and calls `mousewitness('consent', true|false)`
 * when the answer changes.
 *
 * `false` is sent only for an explicit choice (a denial or a withdrawal): the
 * loader forgets the visitor on false, so "the banner has not loaded yet" must
 * never look like a denial. No answer: nothing is sent and nothing is recorded.
 * The one exception: consent that was there and is gone (a banner that reset
 * its cookies) is a withdrawal, so `false` follows a `true` nobody confirms.
 *
 * Signals per source (each also listened to as an event, then asked again):
 *   wp_consent_api      wp_has_consent('statistics'), only once a banner has set the consent type
 *                       (window.wp_consent_type, or consent_api.consent_type unless
 *                       waitfor_consent_hook says the visitor's region is still being looked up):
 *                       without one the API answers yes to everything, which is no consent;
 *                       cookie <prefix>_statistics=deny;
 *                       events wp_listen_for_consent_change, wp_consent_type_defined
 *   complianz           cookie <complianz.prefix>statistics=allow|deny (the prefix is cmplz_rt_ on the
 *                       main site of a multisite); cmplz_has_consent('statistics') only once
 *                       window.wp_consent_type is set: before that a banner with geo-IP answers for the
 *                       default region, not for the visitor's;
 *                       events cmplz_status_change, cmplz_fire_categories, cmplz_revoke
 *   cookieyes           getCkyConsent().categories.analytics, .isUserActionCompleted;
 *                       events cookieyes_consent_update, cookieyes_banner_load.
 *                       The legacy banner (sites from before version 3) has neither: cookies
 *                       viewed_cookie_policy and cookielawinfo-checkbox-analytics, asked again after a click
 *   cookiebot           Cookiebot.consent.statistics, Cookiebot.hasResponse;
 *                       events CookiebotOnConsentReady, CookiebotOnAccept, CookiebotOnDecline
 *   borlabs             BorlabsCookie.Consents.hasConsentForServiceGroup('statistics') (3.x),
 *                       BorlabsCookie.checkCookieGroupConsent('statistics') (2.x);
 *                       event borlabs-cookie-consent-saved
 *   real_cookie_banner  consentApi.consentSync('mousewitness'): the service the site owner adds there.
 *                       It does not feed the WP Consent API. No such service: `cookie` is null and
 *                       `cookieOptIn` true, which is no consent; events RCB/OptIn/All, RCB/OptOut/All
 */
final class Bridge {

	const TEMPLATE = <<<'JS'
(function (w, d, sources) {
  var mwConsentBridge = 1, last = null;
  w.mousewitness = w.mousewitness || function () {
    (w.mousewitness.q = w.mousewitness.q || []).push(arguments);
  };
  function cookie(name) {
    var m = d.cookie.match(new RegExp('(?:^|;\\s*)' + name + '=([^;]*)'));
    return m ? m[1] : null;
  }
  var read = {
    wp_consent_api: function () {
      var api = w.consent_api || {};
      if (typeof w.wp_has_consent !== 'function' || !(w.wp_consent_type || (!api.waitfor_consent_hook && api.consent_type))) return null;
      if (w.wp_has_consent('statistics')) return true;
      return cookie((api.cookie_prefix || 'wp_consent') + '_statistics') === 'deny' ? false : null;
    },
    complianz: function () {
      var c = cookie(((w.complianz && w.complianz.prefix) || 'cmplz_') + 'statistics');
      if (c === 'allow' || c === 'deny') return c === 'allow';
      return w.wp_consent_type && typeof w.cmplz_has_consent === 'function' && w.cmplz_has_consent('statistics') ? true : null;
    },
    cookieyes: function () {
      if (typeof w.getCkyConsent !== 'function') {
        var seen = cookie('viewed_cookie_policy'), a = cookie('cookielawinfo-checkbox-analytics');
        return seen === 'no' ? false : seen === 'yes' && a !== null ? a === 'yes' : null;
      }
      var c = w.getCkyConsent();
      if (!c || !c.categories) return null;
      if (c.categories.analytics) return true;
      return c.isUserActionCompleted ? false : null;
    },
    cookiebot: function () {
      var c = w.Cookiebot;
      if (!c || !c.consent) return null;
      if (c.consent.statistics) return true;
      return c.hasResponse ? false : null;
    },
    borlabs: function () {
      var b = w.BorlabsCookie, v = null;
      if (!b) return null;
      if (b.Consents && typeof b.Consents.hasConsentForServiceGroup === 'function') v = b.Consents.hasConsentForServiceGroup('statistics');
      else if (typeof b.checkCookieGroupConsent === 'function') v = b.checkCookieGroupConsent('statistics');
      if (v === true) return true;
      return v === false && cookie('borlabs-cookie') !== null ? false : null;
    },
    real_cookie_banner: function () {
      var a = w.consentApi, c = a && typeof a.consentSync === 'function' ? a.consentSync('mousewitness') : null;
      return c && c.cookie && c.consentGiven ? c.cookieOptIn === true : null;
    }
  };
  function tell(v) {
    if (v !== last) { last = v; w.mousewitness('consent', v); }
  }
  function check() {
    for (var i = 0; i < sources.length; i++) {
      var v = null;
      try { v = read[sources[i]] ? read[sources[i]]() : null; } catch (e) { v = null; }
      if (v === true || v === false) return tell(v);
    }
    if (last === true) tell(false);
  }
  function later() { setTimeout(check, 0); }
  var on = [
    [d, 'wp_listen_for_consent_change'], [d, 'wp_consent_type_defined'], [d, 'cmplz_status_change'], [d, 'cmplz_fire_categories'], [d, 'cmplz_revoke'],
    [d, 'cookieyes_consent_update'], [d, 'cookieyes_banner_load'],
    [w, 'CookiebotOnConsentReady'], [w, 'CookiebotOnAccept'], [w, 'CookiebotOnDecline'],
    [d, 'borlabs-cookie-consent-saved'], [d, 'RCB/OptIn/All'], [d, 'RCB/OptOut/All']
  ];
  for (var i = 0; i < on.length; i++) on[i][0].addEventListener(on[i][1], later);
  if (sources.indexOf('cookieyes') !== -1) {
    d.addEventListener('click', function () { if (typeof w.getCkyConsent !== 'function') setTimeout(check, 300); }, true);
  }
  d.addEventListener('DOMContentLoaded', check);
  w.addEventListener('load', check);
  check();
})(window, document, __SOURCES__);
JS;

	/**
	 * The relay for some sources. Only known source ids reach the page.
	 *
	 * @param string[] $sources CmpDetector::sources().
	 */
	public static function javascript( array $sources ): string {
		$known = array_values( array_intersect( $sources, array_keys( CmpDetector::NAMES ) ) );
		$json  = wp_json_encode( $known, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
		return str_replace( '__SOURCES__', is_string( $json ) ? $json : '[]', self::TEMPLATE );
	}
}
