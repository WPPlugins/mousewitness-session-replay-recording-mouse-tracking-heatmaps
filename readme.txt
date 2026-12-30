=== MouseWitness – Session Replay & Recording, Mouse Tracking & Heatmaps ===
Contributors: tagmanager
Tags: session replay, session recording, heatmap, mouse tracking, user behavior
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Session replay and heatmaps for rage clicks, dead clicks and failed forms. MouseWitness groups issues and ranks them by visitors affected.

== Description ==

**MouseWitness saves a session replay when a visit triggers a frustration signal you choose.**

If visitors repeatedly click a broken button, MouseWitness groups those recordings into one issue. Issues are ranked by the number of visitors affected. Open a replay from WordPress to see what happened just before the click, then use the page heatmap to see where visitors tried to interact.

This plugin connects your WordPress site to MouseWitness (https://mousewitness.com) and adds the recorder to your public pages. You need a MouseWitness account. A free one is enough.

= What you see =

* **Session replays of the odd visits.** Mouse movements, clicks and scrolling, page by page. The moment it went wrong is marked on the timeline. A replay also shows about two minutes before that moment, if the visit is that long.
* **Issues found for you.** Rage clicks on the same button, a form that keeps failing, a page that sends people back.
* **Click and scroll heatmaps.** Where visitors click and how far they scroll, by page and device.
* **The latest odd visits in WordPress.** They are on the plugin's screen and in a Dashboard widget, for administrators only. Replays open on mousewitness.com.

= What starts a replay =

These signals are on from the start:

* rage clicks, dead clicks and clicks that break something
* clicks after the page jumped, and key mashing
* erratic mouse movement, and scrolling up and down
* U-turns, repeated reloads and error pages (404, 500)
* form errors, and long pauses on a field
* failed requests

You can also switch on abandoned forms, script errors, slow pages and a few more. You choose the signals for each site in MouseWitness.

= Who it is for =

* store owners on WooCommerce
* marketers working on conversion rate optimization (CRO)
* UX designers who want to understand user behavior
* developers who need to see the bug a customer ran into

= What the plugin does on your site =

* **Connects in one click.** Press Connect, sign in or create a free account, and pick your site. No code to copy.
* **Follows your cookie banner.** It works with the WP Consent API, Complianz, CookieYes, Borlabs Cookie, Real Cookie Banner and Cookiebot. Recording waits for consent to statistics and stops when a visitor withdraws it.
* **Records public pages only.** Never wp-admin, the login page, feeds, embeds or the customizer. You can exclude more pages, such as `/my-account/*`.
* **Leaves logged-in users out.** You can switch them on. Administrators, editors and shop managers are never recorded.
* **Stays small.** The loader is under 2.5 KB gzipped and loads asynchronously. The recorder itself is fetched only when recording may start.
* **Works with performance plugins.** WP Rocket, LiteSpeed Cache, Autoptimize, SiteGround Optimizer, Perfmatters, W3 Total Cache and Jetpack Boost are told not to delay, defer or combine the recorder.
* **Checks itself.** It looks at your home page once a day. The plugin's screen and Tools → Site Health tell you when the recorder is missing or pasted twice.

= Privacy and consent =

* **Before consent, only the small loader file is fetched** from mousewitness.com. Until the visitor agrees, nothing is recorded, stored in the browser or sent. This holds wherever recording waits for consent, which is the default.
* **What visitors type into fields is masked** in their browser. It is never sent.
* **Text your site shows is part of a replay.** An order confirmation may show a name and address. Mask such parts in MouseWitness, add `data-mw-mask` to the HTML, or exclude the page.
* **Only odd sessions are uploaded as replays.** A sample of all visits also sends figures per page, such as click positions and scroll depth.
* **No cookies.** After consent, the recorder uses the browser's local storage and session storage.
* **Text for your privacy policy** is suggested in WordPress's privacy policy guide (Settings → Privacy).
* **A data processing agreement** is at https://mousewitness.com/dpa

The section "External services" below lists every address and what is sent there.

= Plans =

* **Free:** one site, up to 90 replays a month, the newest 3 are kept. No card needed.
* **Pro:** more replays, kept for longer, more sites, a weekly digest by e-mail and share links.
* **Team:** everything in Pro with higher limits, AI summaries, and issue alerts by e-mail.

Limits and prices: https://mousewitness.com/pricing

= Source code =

* The admin screen and the Dashboard widget are built from the human-readable source in `src/`, which is shipped with the plugin.
* To build them, run `npm install && npm run build` (it uses `@wordpress/scripts`).
* The Geist font is in `assets/admin/fonts` under the SIL Open Font License (`OFL-geist.txt`). Nothing is loaded from a font service.

== Installation ==

1. Install and activate the plugin.
2. Open **MouseWitness** in the admin menu and press **Connect to MouseWitness**.
3. Sign in or sign up, choose the site and press Connect.

You are back in WordPress, and the recorder is on your pages.

**Connect does not work on your site?** This happens, for example, when wp-admin has another address than the site. Use the site key instead:

1. In MouseWitness, check that your site's address is one of the site's domains. Add it if not.
2. Copy the site key (`mw_…`) or the snippet from the site's install page.
3. In WordPress, press **Paste the code instead** and paste it.

With a site key, two things are different:

* Odd sessions are not listed in WordPress. You find them on mousewitness.com.
* The plugin does not follow later changes of the cookie consent setting in MouseWitness. Paste the new snippet after a change.

== Frequently Asked Questions ==

= What is session replay? =

A session replay rebuilds a visit so you can watch what a visitor saw and did. It is made from the page structure, mouse movements, clicks and scrolling. It is not a video of the screen. It is also called session recording, visitor recording, mouse recording or mouse tracking.

= Is MouseWitness an alternative to Hotjar or Microsoft Clarity? =

Yes, for session replay and heatmaps. The difference is what you get to watch. MouseWitness keeps replays only of sessions where something went wrong, groups similar ones into issues and ranks them. You watch a few replays instead of searching through all of them.

= What do the heatmaps show? =

* **Click map:** where visitors click or tap on a page.
* **Scroll map:** how far down they get.

Both are per page and per device (desktop, tablet, phone). They are built from a sample of all visits, not only the odd ones.

= Is there a free plan? =

Yes. It covers one site and needs no card. It records up to 90 replays a month and keeps the newest 3. You can create the account while you connect.

= Does the plugin send anything before I connect? =

No. Nothing is sent to MouseWitness until you press Connect or save a site key.

= Does it work with my cookie banner? =

Yes, with the WP Consent API, Complianz, CookieYes, Borlabs Cookie, Real Cookie Banner and Cookiebot. Recording starts only after the visitor accepts statistics cookies.

* **Real Cookie Banner:** add a service with the unique name `mousewitness` to the Statistics group. Until then, nothing is recorded.
* **WP Consent API:** it needs a cookie banner that uses it. Without one, nothing is recorded.
* **Cookiebot plugin with a Usercentrics ID:** keep Google Consent Mode switched on. MouseWitness reads the choice from there.

= What if I have another banner, or none? =

Then the cookie consent setting of your site in MouseWitness decides. The default is Google Consent Mode v2: recording starts when `analytics_storage` is granted. If your site does not use Consent Mode, nothing is recorded until you choose another setting.

= Does it record what visitors type? =

No. What visitors type into fields is masked in their browser before anything is sent. This includes passwords, addresses and card numbers.

Text that your site itself prints on a page is recorded, for example an address on an order confirmation. You can mask it or exclude the page.

= Will it slow down my site? =

The loader is under 2.5 KB gzipped and loads asynchronously, so your page does not wait for it. The recorder itself (under 70 KB gzipped) is loaded later, and only when recording may start.

= Does it work with WooCommerce? =

Yes. Session recording and heatmaps work on product, cart and checkout pages. What customers type at the checkout is masked. We suggest excluding pages that show customer data, such as `/my-account/*` and the order confirmation (`/checkout/order-received/*`).

= Does it work with caching plugins? =

Yes. WP Rocket, LiteSpeed Cache, Autoptimize, SiteGround Optimizer, Perfmatters, W3 Total Cache and Jetpack Boost are handled for you. When the recorder changes, the plugin also clears the common page caches. If the recorder is still missing after that, clear your page cache by hand.

= What happens when I disconnect? =

* The plugin tells MouseWitness to end the connection.
* It removes the recorder from your pages and clears the page cache.
* Replays you already have stay in your MouseWitness account, as long as your plan keeps them.
* On a copy of your site (at another address), the plugin only forgets the connection there. Your live site stays connected.

Deactivating the plugin also takes the recorder off your pages but keeps the connection. Deleting the plugin ends the connection and removes its settings.

== Screenshots ==

1. Once connected: the latest odd sessions and what went wrong in each, with your plan and settings beside them.
2. The Dashboard widget (administrators only): this week's odd sessions at a glance.
3. Before connecting: press Connect to MouseWitness, approve on mousewitness.com and pick your site. Nothing to paste.
4. Tools → Site Health tells you when the recorder is missing from your pages or pasted twice.

== External services ==

This plugin needs **MouseWitness** (https://mousewitness.com), a session replay service run by the plugin's authors. Nothing is sent before you press Connect or save a site key.

Two hosts are used. If your site has a Content Security Policy, allow both:

* `https://mousewitness.com` for the recorder scripts, the settings and the connection (`script-src` and `connect-src`).
* `https://api.usebecky.com` for the recordings (`connect-src`). This is the hosting platform MouseWitness runs on, operated by the same company.

With one of the supported cookie banners, the plugin also prints a small inline script on the page. It passes the visitor's choice to the recorder.

= What your visitors' browsers send =

This starts when you connect or save a site key. It applies to public pages only.

* **On every page with the recorder**, the browser loads the loader from `https://mousewitness.com/mw.js`. This also happens before consent and after a refusal. As with any file on the web, the request carries the visitor's IP address and browser type.
* **Once recording may start**, the browser asks for your site's settings at `https://mousewitness.com/api/config/` (with your site key) and then loads the recorder from `https://mousewitness.com/mw/`. If the settings cannot be loaded there, it asks `https://api.usebecky.com` instead.
* **Recordings and page figures** go to `https://api.usebecky.com/functions/v1/ingest`.

"Once recording may start" means after the visitor's consent. Only if you chose recording without consent for your site in MouseWitness is it the first page view.

A replay of an odd session contains:

* mouse movements, clicks and scrolling
* the page's structure, styles and text as shown, never typed text
* page addresses and titles, and the website the visitor came from
* what went wrong, such as script errors and failed requests
* window size, browser language and a random visitor ID

Page figures from a sample of visits contain the page address, time on the page, scroll depth, click positions and what went wrong.

Query strings in page addresses are dropped, except campaign tags (`utm_…`) and parameters you choose to keep. MouseWitness reads the browser, the device type and the country from the request. It does not store the IP address with a recording.

= What your WordPress site sends =

* **When you press Connect**, your browser opens `https://mousewitness.com/api/wordpress/connect` with your site address, the address of this plugin's admin page (with a WordPress security code), a random state value, a PKCE code challenge and the plugin version. After you confirm, your server sends the one-time code, the PKCE verifier and the same two addresses to `https://mousewitness.com/api/wordpress/v1/token`. It receives a connection token.
* **About once an hour while connected**, your server fetches the recorder settings from `https://mousewitness.com/api/wordpress/v1/payload`. If that is overdue, it also happens when an administrator opens wp-admin.
* **When an administrator opens the plugin's screen or the WordPress Dashboard**, your server fetches the site's status and the latest odd sessions from `https://mousewitness.com/api/wordpress/v1/status` and `https://mousewitness.com/api/wordpress/v1/odd-sessions`. The answers are kept for five minutes.
* **When you disconnect, connect again, switch to a site key or delete the plugin**, your server tells `https://mousewitness.com/api/wordpress/v1/disconnect` to end the old connection.

All requests after Connect carry the connection token. Every request from your server also carries a User-Agent with the plugin version, the WordPress version and your site address.

= Terms and privacy =

These cover both hosts:

* Terms of service: https://mousewitness.com/terms
* Privacy policy: https://mousewitness.com/privacy
* Data processing agreement: https://mousewitness.com/dpa

== Changelog ==

= 0.1.0 =
* First version: Connect (PKCE), site key fallback, recorder on public pages, consent relay for common cookie banners, optimizer exclusions, cache purge, home page check, Site Health tests.
