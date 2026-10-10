<?php

if (! defined('ABSPATH')) {
	exit;
}

class WP_Notes_Plugin {
	// Option holding the plugin version whose table / storage setup last ran.
	const DB_VERSION_OPTION = 'wp_notes_db_version';

	private static $instance = null;
	private $repository;
	private $i18n;
	private $permissions;
	private $admin;
	private $renderer;

	public static function instance() {
		if (null === self::$instance) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Table (created or brought up to date) and storage folder. On activation,
	 * and once after each update: WordPress does not run the activation hook
	 * when a plugin is updated.
	 */
	public static function install() {
		$repository = new WP_Notes_Repository();
		$repository->create_table();
		$repository->relink_uploads(self::storage_url());

		self::ensure_storage();
		update_option(self::DB_VERSION_OPTION, WP_NOTES_VERSION);
	}

	private function __construct() {
		$this->repository  = new WP_Notes_Repository();
		$this->i18n        = new WP_Notes_I18n();
		$this->permissions = new WP_Notes_Permissions();
		$this->admin       = new WP_Notes_Admin($this->repository, $this->i18n, $this->permissions);
		$this->renderer    = new WP_Notes_Renderer($this->repository, $this->i18n, $this->permissions);

		add_action('init', array($this, 'bootstrap'));

		// Uploaded images live in the plugin folder, which an update replaces.
		add_filter('upgrader_pre_install', array(__CLASS__, 'backup_storage'), 10, 2);
		add_filter('upgrader_post_install', array(__CLASS__, 'restore_storage'), 10, 3);
	}

	public function bootstrap() {
		if (WP_NOTES_VERSION !== get_option(self::DB_VERSION_OPTION)) {
			self::install();
		}

		if (is_admin()) {
			$this->admin->register();
			$this->renderer->register();
		}
	}

	public static function storage_path() {
		return trailingslashit(WP_NOTES_PATH . 'storage/uploads');
	}

	public static function storage_url() {
		return trailingslashit(WP_NOTES_URL . 'storage/uploads');
	}

	/**
	 * Path of an uploaded note image from its URL, or '' when the URL is not
	 * one of the plugin's uploads.
	 *
	 * @param string $src Image URL.
	 * @return string
	 */
	public static function storage_file_for_src($src) {
		$storage_url  = self::storage_url();
		$storage_host = (string) wp_parse_url($storage_url, PHP_URL_HOST);
		$storage_path = untrailingslashit((string) wp_parse_url($storage_url, PHP_URL_PATH));
		$src_host     = (string) wp_parse_url($src, PHP_URL_HOST);
		$src_path     = (string) wp_parse_url($src, PHP_URL_PATH);

		if ('' === $src_path || $src_host !== $storage_host || 0 !== strpos($src_path, $storage_path . '/')) {
			return '';
		}

		$filename = wp_basename(rawurldecode($src_path));

		return '' === $filename ? '' : self::storage_path() . $filename;
	}

	public static function ensure_storage() {
		$base_path = WP_NOTES_PATH . 'storage';
		$path      = self::storage_path();

		if (! file_exists($base_path)) {
			wp_mkdir_p($base_path);
		}

		if (! file_exists($path)) {
			wp_mkdir_p($path);
		}

		$index_file = trailingslashit($base_path) . 'index.php';
		if (! file_exists($index_file)) {
			self::write_index_file($index_file);
		}

		$uploads_index = trailingslashit($path) . 'index.php';
		if (! file_exists($uploads_index)) {
			self::write_index_file($uploads_index);
		}
	}

	private static function backup_path() {
		return WP_CONTENT_DIR . '/upgrade/wp-notes-storage-backup';
	}

	/**
	 * Before WordPress replaces the plugin folder (an update, or a zip
	 * uploaded over it): copy the uploaded images aside.
	 *
	 * @param bool|WP_Error $response   Installation response.
	 * @param array         $hook_extra Upgrader context.
	 * @return bool|WP_Error
	 */
	public static function backup_storage($response, $hook_extra) {
		if (is_wp_error($response) || ! self::is_own_package($hook_extra)) {
			return $response;
		}

		$source = untrailingslashit(self::storage_path());
		if (! is_dir($source) || ! self::has_uploads($source)) {
			return $response;
		}

		global $wp_filesystem;
		if (! $wp_filesystem && ! self::init_filesystem()) {
			return $response;
		}

		$backup = self::backup_path();
		$wp_filesystem->delete($backup, true);
		wp_mkdir_p($backup);
		copy_dir($source, $backup);

		return $response;
	}

	/**
	 * After the new plugin files are in place: put the images back into its
	 * storage folder (files the package itself ships are kept).
	 *
	 * @param bool|WP_Error $response   Installation response.
	 * @param array         $hook_extra Upgrader context.
	 * @param array         $result     Installation result (destination...).
	 * @return bool|WP_Error
	 */
	public static function restore_storage($response, $hook_extra, $result) {
		$backup = self::backup_path();
		if (! is_dir($backup)) {
			return $response;
		}

		global $wp_filesystem;
		if (! $wp_filesystem && ! self::init_filesystem()) {
			return $response;
		}

		$destination = isset($result['destination']) ? untrailingslashit($result['destination']) : '';
		if (! is_wp_error($response) && '' !== $destination && wp_basename($destination) === wp_basename(untrailingslashit(WP_NOTES_PATH))) {
			$target = $destination . '/storage/uploads';
			wp_mkdir_p($target);
			copy_dir($backup, $target);
		}

		$wp_filesystem->delete($backup, true);

		return $response;
	}

	/**
	 * Whether an upgrader run is about to replace this plugin: an update of
	 * it, or a plugin zip installed over it.
	 *
	 * @param array $hook_extra Upgrader context.
	 * @return bool
	 */
	private static function is_own_package($hook_extra) {
		if (! empty($hook_extra['plugin'])) {
			return plugin_basename(WP_NOTES_FILE) === $hook_extra['plugin'];
		}

		return isset($hook_extra['type'], $hook_extra['action']) && 'plugin' === $hook_extra['type'] && 'install' === $hook_extra['action'];
	}

	private static function has_uploads($path) {
		foreach ((array) scandir($path) as $file) {
			if (! in_array($file, array('.', '..', 'index.php'), true)) {
				return true;
			}
		}

		return false;
	}

	private static function init_filesystem() {
		if (! function_exists('WP_Filesystem')) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		return WP_Filesystem();
	}

	private static function write_index_file($path) {
		global $wp_filesystem;

		if (! self::init_filesystem()) {
			return false;
		}

		return (bool) $wp_filesystem->put_contents($path, "<?php\n", FS_CHMOD_FILE);
	}
}
