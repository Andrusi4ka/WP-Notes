<?php
/**
 * Plugin Name:       WP Notes
 * Plugin URI:        https://github.com/Andrusi4ka/WP-Notes
 * Description:       Admin notes for WordPress screens with per-note permissions and plugin-managed uploads.
 * Version:           5.3.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Relevant AS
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

define('WP_NOTES_VERSION', '5.3.0');
define('WP_NOTES_REPOSITORY', 'https://github.com/Andrusi4ka/WP-Notes/');
define('WP_NOTES_FILE', __FILE__);
define('WP_NOTES_PATH', plugin_dir_path(__FILE__));
define('WP_NOTES_URL', plugin_dir_url(__FILE__));

require_once WP_NOTES_PATH . 'beacon/load.php';
require_once WP_NOTES_PATH . 'includes/class-wp-notes-i18n.php';
require_once WP_NOTES_PATH . 'includes/class-wp-notes-context.php';
require_once WP_NOTES_PATH . 'includes/class-wp-notes-repository.php';
require_once WP_NOTES_PATH . 'includes/class-wp-notes-permissions.php';
require_once WP_NOTES_PATH . 'includes/class-wp-notes-renderer.php';
require_once WP_NOTES_PATH . 'includes/class-wp-notes-markdown.php';
require_once WP_NOTES_PATH . 'includes/class-wp-notes-admin.php';
require_once WP_NOTES_PATH . 'includes/class-wp-notes-plugin.php';

/**
 * Whether this copy of the plugin is a git working copy (a ".git" folder in
 * the plugin folder). An update replaces the whole folder, so it would wipe
 * the work in progress: such a copy is never offered updates.
 *
 * @return bool
 */
function wp_notes_is_working_copy() {
	/**
	 * Filters whether the plugin folder counts as a git working copy.
	 *
	 * @param bool $working_copy True when the folder holds ".git".
	 */
	return (bool) apply_filters('wp_notes_is_working_copy', file_exists(WP_NOTES_PATH . '.git'));
}

/**
 * Updates from the GitHub releases, shown under Plugins like any other update.
 * Not for a git working copy.
 * The site reads the release's update.json (.github/update-json.php), a plain
 * file: GitHub's API allows 60 requests an hour from one server, too few for
 * many sites with many plugins on it ("HTTP status code: 403").
 */
function wp_notes_updates() {
	$library = WP_NOTES_PATH . 'vendor/plugin-update-checker/plugin-update-checker.php';
	// Only where WordPress looks for updates: the admin and its cron.
	if ((! is_admin() && ! wp_doing_cron()) || ! file_exists($library) || wp_notes_is_working_copy()) {
		return;
	}
	require_once $library;

	$checker = YahnisElsts\PluginUpdateChecker\v5\PucFactory::buildUpdateChecker(WP_NOTES_REPOSITORY . 'releases/latest/download/update.json', WP_NOTES_FILE, 'wp-notes');
	// A file takes no questions: nothing about the site (its versions, its language) goes with the request.
	$checker->addQueryArgFilter('__return_empty_array');
}
add_action('plugins_loaded', 'wp_notes_updates');

register_activation_hook(__FILE__, array('WP_Notes_Plugin', 'install'));

WP_Notes_Plugin::instance();

// Reports to Relevant (beacon/README.md): never on the site's own pages.
Relevant_Beacon_Loader::plugin('wp-notes', __FILE__, 'WP Notes', 'edit_pages', 'Andrusi4ka/WP-Notes');
