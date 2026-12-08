<?php
/**
 * Plugin Name: Prime Cache – Page Cache on Activation & One-Click Speed Optimization
 * Plugin URI:  https://raplsworks.com/plugins/prime-cache/
 * Description: Page caching that works the moment you activate it, plus one-click speed tuning. Runs on shared hosting without editing wp-config.php.
 * Version: 1.10.68
 * Requires PHP: 7.4
 * Author: rapls
 * Author URI:  https://raplsworks.com/
 * License: GPL-2.0-or-later
 * Text Domain: prime-cache
 */

defined( 'ABSPATH' ) || exit;

define( 'PRIME_CACHE_VERSION', '1.10.68' );
define( 'PRIME_CACHE_FILE', __FILE__ );
define( 'PRIME_CACHE_PATH', plugin_dir_path( __FILE__ ) );

if ( ! defined( 'PRIME_CACHE_CACHE_DIR' ) ) {
	define( 'PRIME_CACHE_CACHE_DIR', WP_CONTENT_DIR . '/cache/prime-cache/' );
}
if ( ! defined( 'PRIME_CACHE_CONFIG_DIR' ) ) {
	// Lives under wp-content/cache/ (a sanctioned cache location, sibling of the
	// page-cache and file-optimizer dirs) — never inside the plugin folder, which
	// is wiped on upgrade and publicly readable. Kept separate from the
	// page-cache dir so a cache purge never deletes the drop-in's settings.
	define( 'PRIME_CACHE_CONFIG_DIR', WP_CONTENT_DIR . '/cache/prime-cache-config/' );
}

define( 'PRIME_CACHE_DROPIN_SOURCE', PRIME_CACHE_PATH . 'dropins/page-cache.php' );

// Standard mode: when the WP_CACHE drop-in path is not active (the site owner
// has not added the optional WP_CACHE line, so WordPress never loaded
// advanced-cache.php), run the same page-cache engine from the plugin itself.
// Page caching works out of the box with no wp-config.php change; the engine's
// own guards skip admin/login/cron, non-GET requests, and logged-in users.
// Adding `define( 'WP_CACHE', true );` manually upgrades serving to the
// earlier (faster) drop-in path — PRIME_CACHE_SERVING is then already defined
// by the time this file loads, and this block is a no-op. Skipped when
// WP_CACHE is true but our drop-in did not run (another plugin owns
// advanced-cache.php) and on multisite (page caching unsupported there).
if ( ! defined( 'PRIME_CACHE_SERVING' )
	&& ( ! defined( 'WP_CACHE' ) || ! WP_CACHE )
	&& ! is_multisite() ) {
	define( 'PRIME_CACHE_STANDARD_MODE', true );
	require PRIME_CACHE_DROPIN_SOURCE;
}

/**
 * Check if the optional add-on is active. The separate add-on can set this
 * filter to true when present.
 *
 * @return bool
 */
function prime_cache_is_pro() {
	return (bool) apply_filters( 'prime_cache_is_pro', false );
}

/**
 * Tag a raplsworks.com link so a visit from inside the plugin can be told
 * apart in the site's analytics. Nothing is sent: the tags are part of the
 * link the administrator chooses to follow, and name only where it sits.
 * Only for raplsworks.com -- never WordPress.org, GitHub or anyone else.
 *
 * @param string $url     raplsworks.com URL (an existing query string is kept).
 * @param string $medium  Where the link sits: settings, plugin-row, ...
 * @param string $content Which of several links in the same place, if any.
 * @return string Unescaped; pass it through esc_url() on output.
 */
function prime_cache_utm_url( $url, $medium, $content = '' ) {
	$args = array(
		'utm_source'   => 'plugin',
		'utm_medium'   => $medium,
		'utm_campaign' => 'prime-cache',
	);
	if ( '' !== $content ) {
		$args['utm_content'] = $content;
	}
	return add_query_arg( $args, $url );
}

// Core classes (always loaded).
require_once PRIME_CACHE_PATH . 'includes/class-cache-storage.php';
require_once PRIME_CACHE_PATH . 'includes/class-config.php';
require_once PRIME_CACHE_PATH . 'includes/class-purge.php';
require_once PRIME_CACHE_PATH . 'includes/class-htaccess.php';
require_once PRIME_CACHE_PATH . 'includes/class-nginx.php';
require_once PRIME_CACHE_PATH . 'includes/class-file-optimizer.php';
require_once PRIME_CACHE_PATH . 'includes/class-preload.php';
require_once PRIME_CACHE_PATH . 'includes/class-lazyload.php';
require_once PRIME_CACHE_PATH . 'includes/class-media-optimizer.php';
require_once PRIME_CACHE_PATH . 'includes/class-image-converter.php';
require_once PRIME_CACHE_PATH . 'includes/class-post-metabox.php';
require_once PRIME_CACHE_PATH . 'includes/class-compatibility.php';
require_once PRIME_CACHE_PATH . 'includes/class-performance-tweaks.php';

// Add-on classes are loaded by the separate optional add-on plugin, not here:
// class-cloudflare.php, class-sucuri.php, class-varnish.php,
// class-cdn.php, class-heartbeat.php, class-database-optimizer.php,
// class-webp.php, object cache dropins

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once PRIME_CACHE_PATH . 'includes/class-cli.php';
}
require_once PRIME_CACHE_PATH . 'includes/class-html-pipeline.php';
require_once PRIME_CACHE_PATH . 'includes/class-prime-cache.php';

// Global HTML pipeline — single ob_start for all HTML transformations.
global $prime_cache_html_pipeline;
$prime_cache_html_pipeline = new Prime_Cache_HTML_Pipeline();
add_action( 'template_redirect', function() {
	global $prime_cache_html_pipeline;
	if ( ! is_admin() && ! wp_doing_ajax() && ! wp_doing_cron() ) {
		$prime_cache_html_pipeline->start();
	}
}, 0 );

if ( is_admin() ) {
	require_once PRIME_CACHE_PATH . 'includes/admin/class-admin-settings.php';
	require_once PRIME_CACHE_PATH . 'includes/admin/class-promo-notice.php';
}

/**
 * Get plugin settings with defaults.
 *
 * @return array
 */
function prime_cache_get_settings( $force = false ) {
	static $cached = null;
	if ( null !== $cached && ! $force ) {
		return $cached;
	}
	$defaults = array(
		'cache_enabled'         => true,
		'cache_mobile'          => true,
		'cache_mobile_separate' => false,
		'cache_logged_in'       => false,
		'gzip_compression'      => true,
		'cache_reject_uri'      => '',
		'cache_reject_cookies'  => '',
		'cache_reject_ua'       => '',
		'cache_reject_referrer' => '',
		'cache_vary_cookies'    => '',
		'cache_query_strings'   => '',
		'purge_additional_urls' => '',
		'purge_on_post_update'  => true,
		'purge_on_post_delete'  => true,
		'purge_on_comment'      => true,
		'purge_on_term_change'  => true,
		'purge_on_theme_switch' => true,
		'purge_on_permalink'    => true,
		'purge_on_plugin_change' => true,
		'purge_on_customizer'   => true,
		'purge_on_widget'       => true,
		'purge_on_nav_menu'     => true,
		'purge_on_core_update'  => true,
		'purge_on_user_update'  => true,
		'minify_html'           => false,
		'minify_html_dom'       => false,
		'remove_html_comments'  => false,
		'minify_css'            => false,
		'combine_css'           => false,
		'combine_mobile_only'   => false,
		'optimize_css_delivery'  => false,
		'css_delivery_method'   => 'remove_unused_css',
		'async_css'             => false,
		'async_css_free'        => false,
		'critical_css'          => '',
		'critical_css_auto'     => false,
		'remove_unused_css'     => false,
		'ucss_safelist'         => '',
		'exclude_css'           => '',
		'minify_js'             => false,
		'combine_js'            => false,
		'defer_js'              => false,
		'delay_js'              => false,
		// 5s default fallback so analytics/consent/ads on no-interaction
		// sessions still fire. Set explicitly to 0 in the admin UI to revert
		// to the "wait for interaction only" mode.
		'delay_js_timeout'      => 5000,
		'exclude_js'            => 'wp-consent-api',
		'exclude_inline_js'     => 'consent_api',
		'exclude_defer_js'      => "wp-consent-api\nconsent_api",
		'exclude_delay_js'      => "wp-consent-api\nconsent_api",
		'combine_google_fonts'  => false,
		'self_host_google_fonts' => false,
		// Default off: when set, every front-end response goes through the
		// HTML pipeline (OB capture + scanning) just to detect Google Fonts
		// links. Sites that don't use Google Fonts paid that cost on every
		// page for no observable benefit. Operators who use Google Fonts
		// can enable this in the admin UI.
		'google_fonts_display'  => false,
		'remove_query_strings'  => false,
		'rewrite_file_optimizer' => false,
		'preload_enabled'       => false,
		'preload_homepage'      => true,
		'preload_public_posts'  => true,
		'preload_public_tax'    => true,
		'preload_sitemap_enabled' => false,
		'preload_sitemap'       => '',
		'preload_interval'      => 2,
		'preload_max_posts'     => 500,
		'preload_max_terms'     => 200,
		'preload_excluded_uri'  => '',
		'preload_links'         => true,
		'preload_fonts'         => false,
		'lcp_optimization'      => false,
		'lcp_excluded'          => '',
		'prefetch_dns'          => '',
		'preconnect'            => '',
		'varnish_enabled'       => false,
		'varnish_ip'            => '',
		'sucuri_enabled'        => false,
		'sucuri_api_key'        => '',
		'heartbeat_enabled'     => false,
		'heartbeat_frontend'    => 'disable',
		'heartbeat_admin'       => 'modify',
		'heartbeat_editor'      => 'enable',
		'heartbeat_admin_interval'    => 120,
		'heartbeat_frontend_interval' => 60,
		'lazyload_images'       => false,
		'lazyload_iframes'      => false,
		'lazyload_videos'       => false,
		'lazyload_disable_native' => false,
		'lazyload_skip_first'   => 3,
		'lazyload_exclude'      => '',
		'cdn_enabled'           => false,
		'cdn_hostname'          => '',
		'cdn_include_dirs'      => 'wp-content,wp-includes',
		'cdn_exclude'           => '.php',
		'cdn_relative'          => true,
		'cloudflare_enabled'    => false,
		'cloudflare_email'      => '',
		'cloudflare_api_key'    => '',
		'cloudflare_auth_mode'  => 'token',
		'cloudflare_zone_id'    => '',
		'img_conversion_enabled' => false,
		'webp_enabled'          => false,
		'avif_enabled'          => false,
		'img_quality_mode'      => 'lossy',
		'webp_quality'          => 80,
		'avif_quality'          => 60,
		'img_strip_exif'        => false,
		'img_resize'            => false,
		'img_max_width'         => 2560,
		'img_max_height'        => 2560,
		'img_auto_optimize'     => false,
		'img_auto_remove_larger' => true,
		'img_exclude_png'       => false,
		'img_include_uploads'   => true,
		'img_include_themes'    => false,
		'img_include_plugins'   => false,
		'img_include_custom'    => '',
		'img_exclude_folders'   => '',
		'img_delivery_method'   => 'rewrite',
		'img_converter'         => 'auto',
		'youtube_thumbnail'     => false,
		'add_missing_dimensions' => false,
		'hsts_enabled'          => false,
		'hsts_max_age'          => 31536000,
		'security_headers'      => false,
		'disable_emoji'         => false,
		'disable_jquery_migrate' => false,
		'disable_wp_embed'      => false,
		'disable_dashicons'     => false,
		'disable_wp_version'    => false,
		'disable_xmlrpc'        => false,
		'disable_self_pingback' => false,
		'limit_revisions'       => false,
		'revisions_max'         => 5,
		'disable_rss_feeds'     => false,
		'disable_oembed'        => false,
		'disable_block_css'     => false,
		'disable_google_fonts'  => false,
		'disable_global_styles' => false,
		'disable_shortlink'     => false,
		'disable_rsd_wlw'       => false,
		'disable_rest_api_link' => false,
		'disable_wp_sitemap'    => false,
		'add_blank_favicon'     => false,
		'local_jquery'          => false,
		'limit_dns_prefetch'    => true,
		'woo_disable_scripts'   => false,
		'woo_disable_cart_frag' => false,
		'delay_js_safe_mode'    => false,
		'delay_js_presets'      => '',
		// Maximum Delay: also delay jQuery core and inline scripts. The delay
		// loader executes everything in document order after interaction, so
		// dependency order is preserved — but any script excluded from delay
		// that needs jQuery at parse time will break. Off by default.
		'delay_js_max'          => false,
		// Apply Delay JS on desktop responses too (default: mobile only).
		'delay_js_desktop'      => false,
		'inline_small_css'      => false,
		'inline_css_threshold'  => 8192,
		'local_analytics'       => false,
		'preload_resources'     => '',
		'speculation_rules'     => false,
		'cache_404'             => false,
		// Default false: site has a single scheme — the dropin trusts wp_parse_url(home_url(), PHP_URL_SCHEME).
		// Set true only for sites that intentionally serve both http:// and https:// versions of the same URL.
		'cache_mixed_scheme'    => false,
		'debug_log'             => false,
		'db_revisions'          => false,
		'db_auto_drafts'        => false,
		'db_trashed_posts'      => false,
		'db_spam_comments'      => false,
		'db_trashed_comments'   => false,
		'db_expired_transients' => false,
		'db_all_transients'     => false,
		'db_optimize_tables'    => false,
		'db_auto_cleanup'       => false,
		'db_cleanup_frequency'  => 'weekly',
		'htaccess_enabled'      => false,
		'browser_cache'         => false,
		'browser_cache_css_js'  => 31536000,
		'browser_cache_images'  => 15552000,
		'browser_cache_fonts'   => 15552000,
		'browser_cache_html'    => 0,
		'brotli_compression'    => false,
		'cache_control_immutable' => false,
		'cache_lifespan'        => 0,
		'cache_footprint'       => true,
		'cache_ignore_qs'       => 'utm_source, utm_medium, utm_campaign, utm_term, utm_content, utm_expid, fbclid, gclid, ga_source, ga_medium, ga_campaign, ga_term, ga_content',
	);

	$settings = get_option( 'prime_cache_settings', array() );

	$cached = wp_parse_args( $settings, $defaults );
	return $cached;
}

/*
 * No load_plugin_textdomain(). The catalogue is not shipped any more:
 * WordPress.org builds it from translate.wordpress.org and serves it into
 * wp-content/languages/plugins/, where core's just-in-time loader finds it
 * without being asked. The plugin has no languages/ folder; the translations
 * live only on translate.wordpress.org.
 *
 * The two windows this call used to cover are now simply uncovered, and that
 * was the trade accepted when the bundle was dropped: strings newer than the
 * published pack read English until GlotPress catches up, and an install that
 * did not come from WordPress.org has no translations at all.
 */

register_activation_hook( __FILE__, array( 'Prime_Cache', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Prime_Cache', 'deactivate' ) );

Prime_Cache::get_instance();
