<?php
/**
 * Plugin Name:       WP Notes
 * Plugin URI:        https://github.com/Andrusi4ka/WP-Notes
 * Description:       Admin notes for WordPress screens with per-note permissions and plugin-managed uploads.
 * Version:           5.2.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Relevant AS (Andrii Boiko)
 * Author URI:        https://relevant.no/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wp-notes
 * Update URI:        https://github.com/Andrusi4ka/WP-Notes
 */

// "Update URI": updates come from this plugin's GitHub releases
// (wp_notes_updates()), never from a wordpress.org plugin of the same folder name.

if (! defined('ABSPATH')) {
	exit;
}

define('WP_NOTES_VERSION', '5.2.0');
define('WP_NOTES_REPOSITORY', 'https://github.com/Andrusi4ka/WP-Notes/');
define('WP_NOTES_FILE', __FILE__);
define('WP_NOTES_PATH', plugin_dir_path(__FILE__));
define('WP_NOTES_URL', plugin_dir_url(__FILE__));

require_once WP_NOTES_PATH . 'includes/class-wp-notes-i18n.php';
require_once WP_NOTES_PATH . 'includes/class-wp-notes-context.php';
require_once WP_NOTES_PATH . 'includes/class-wp-notes-repository.php';
require_once WP_NOTES_PATH . 'includes/class-wp-notes-permissions.php';
require_once WP_NOTES_PATH . 'includes/class-wp-notes-renderer.php';
require_once WP_NOTES_PATH . 'includes/class-wp-notes-markdown.php';
require_once WP_NOTES_PATH . 'includes/class-wp-notes-admin.php';
require_once WP_NOTES_PATH . 'includes/class-wp-notes-plugin.php';

/**
 * Updates from the GitHub releases, shown under Plugins like any other update.
 */
function wp_notes_updates() {
	$library = WP_NOTES_PATH . 'vendor/plugin-update-checker/plugin-update-checker.php';
	// Only where WordPress looks for updates: the admin and its cron.
	if ((! is_admin() && ! wp_doing_cron()) || ! file_exists($library)) {
		return;
	}
	require_once $library;

	$checker = YahnisElsts\PluginUpdateChecker\v5\PucFactory::buildUpdateChecker(WP_NOTES_REPOSITORY, WP_NOTES_FILE, 'wp-notes');
	// The release's zip, which holds just the plugin (not the repository's dev files).
	$checker->getVcsApi()->enableReleaseAssets('/wp-notes\.zip($|[?&#])/i');
}
add_action('plugins_loaded', 'wp_notes_updates');

register_activation_hook(__FILE__, array('WP_Notes_Plugin', 'install'));

WP_Notes_Plugin::instance();
