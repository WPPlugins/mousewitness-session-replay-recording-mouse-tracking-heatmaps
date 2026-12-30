// The plugin's own PostCSS config. Without it, @wordpress/scripts walks up and picks the app's
// Tailwind config (../../postcss.config.mjs), which breaks the admin build.
module.exports = { plugins: [] };
