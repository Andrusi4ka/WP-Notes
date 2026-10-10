<?php

if (! defined('ABSPATH')) {
	exit;
}

class WP_Notes_Admin {
	private $repository;
	private $i18n;
	private $permissions;

	const DEFAULT_NOTE_THEME = 'default';
	// Image types the editor accepts: extension (as wp_check_filetype() takes it) => MIME.
	const UPLOAD_TYPES = array(
		'jpg|jpeg|jpe' => 'image/jpeg',
		'png'          => 'image/png',
		'gif'          => 'image/gif',
		'webp'         => 'image/webp',
	);
	const NOTE_THEMES        = array('default', 'sky', 'mint', 'peach', 'rose', 'lavender', 'lemon', 'ice', 'sage', 'sand');

	public function __construct($repository, $i18n, $permissions) {
		$this->repository  = $repository;
		$this->i18n        = $i18n;
		$this->permissions = $permissions;
	}

	public function register() {
		add_action('admin_menu', array($this, 'register_menu'));
		add_action('admin_bar_menu', array($this, 'register_admin_bar'), 100);
		add_action('admin_enqueue_scripts', array($this, 'enqueue_assets'));
		add_action('admin_footer', array($this, 'render_modal_root'));
		add_action('admin_post_wp_notes_export_html', array($this, 'handle_export_html'));
		add_action('admin_post_wp_notes_save_note', array($this, 'handle_save_note'));
		add_action('admin_post_wp_notes_delete_note', array($this, 'handle_delete_note'));
		add_action('admin_post_wp_notes_download_note', array($this, 'handle_download_note_markdown'));
		add_action('wp_ajax_wp_notes_get_note_form', array($this, 'handle_get_note_form'));
		add_action('wp_ajax_wp_notes_save_note', array($this, 'handle_save_note_ajax'));
		add_action('wp_ajax_wp_notes_delete_note', array($this, 'handle_delete_note_ajax'));
		add_action('wp_ajax_wp_notes_upload_image', array($this, 'handle_upload_image'));
	}

	public static function allowed_html() {
		$allowed = wp_kses_allowed_html('post');
		$allowed['a'] = array('href' => true, 'rel' => true, 'rev' => true, 'name' => true, 'target' => true, 'download' => true, 'class' => true);
		$allowed['p'] = array('class' => true, 'style' => true);
		$allowed['h1'] = array('class' => true, 'style' => true);
		$allowed['h2'] = array('class' => true, 'style' => true);
		$allowed['h3'] = array('class' => true, 'style' => true);
		$allowed['blockquote'] = array('class' => true, 'style' => true);
		$allowed['pre'] = array('class' => true);
		$allowed['code'] = array('class' => true);
		$allowed['span'] = array('class' => true, 'style' => true);
		$allowed['ol'] = array('class' => true, 'style' => true);
		$allowed['ul'] = array('class' => true, 'style' => true);
		$allowed['li'] = array('class' => true, 'style' => true);
		$allowed['img'] = array('src' => true, 'alt' => true, 'class' => true, 'width' => true, 'height' => true, 'style' => true);
		$allowed['hr']  = array('class' => true);
		return $allowed;
	}

	public static function sanitize_note_content($content) {
		add_filter('safe_style_css', array(__CLASS__, 'allow_note_css_properties'));
		$sanitized = wp_kses($content, self::allowed_html());
		remove_filter('safe_style_css', array(__CLASS__, 'allow_note_css_properties'));

		return $sanitized;
	}

	public static function allow_note_css_properties($properties) {
		$required = array(
			'color',
			'background',
			'background-color',
			'text-align',
		);

		foreach ($required as $property) {
			if (! in_array($property, $properties, true)) {
				$properties[] = $property;
			}
		}

		return $properties;
	}

	public static function normalize_note_theme($theme) {
		$theme = sanitize_key((string) $theme);

		return in_array($theme, self::NOTE_THEMES, true) ? $theme : self::DEFAULT_NOTE_THEME;
	}

	public static function normalize_collapsed_height($height) {
		$height = absint($height);

		if ($height <= 0) {
			return 0;
		}

		return min(100, $height);
	}

	public static function get_note_theme_class($note) {
		$theme = '';

		if (is_array($note) && isset($note['note_theme'])) {
			$theme = $note['note_theme'];
		} elseif (is_string($note)) {
			$theme = $note;
		}

		return 'wp-notes-theme--' . self::normalize_note_theme($theme);
	}

	private function can_create_screen_note_for_current_screen() {
		if (! function_exists('get_current_screen')) {
			return false;
		}

		$screen = get_current_screen();
		if (! $screen) {
			return false;
		}

		return 'post' === $screen->base && 'page' === $screen->post_type;
	}

	private function can_create_screen_note_for_request($screen_id, $page_url = '') {
		$screen_id = (string) $screen_id;
		$page_url  = (string) $page_url;

		if ($this->can_create_screen_note_for_current_screen()) {
			$current_screen_id = WP_Notes_Context::current_screen_id();
			$current_page_url  = WP_Notes_Context::current_admin_url();

			if ($screen_id === $current_screen_id || ('' !== $page_url && $page_url === $current_page_url)) {
				return true;
			}
		}

		if ('' !== $screen_id && 0 === strpos($screen_id, 'page')) {
			return true;
		}

		if ('' !== $page_url) {
			$query = wp_parse_url($page_url, PHP_URL_QUERY);
			if (is_string($query)) {
				parse_str($query, $params);
				$post_id = 0;

				foreach (array('post', 'post_ID') as $key) {
					if (! empty($params[$key])) {
						$post_id = absint($params[$key]);
						if ($post_id > 0) {
							break;
						}
					}
				}

				if ($post_id > 0) {
					return 'page' === get_post_type($post_id);
				}
			}
		}

		return false;
	}

	public function register_menu() {
		$capability = 'edit_pages';
		add_menu_page($this->i18n->t('menu_root'), $this->i18n->t('menu_root'), $capability, 'wp-notes', array($this, 'render_all_notes_page'), 'dashicons-welcome-write-blog', 58);
		add_submenu_page('wp-notes', $this->i18n->t('page_title_all'), $this->i18n->t('menu_all_notes'), $capability, 'wp-notes', array($this, 'render_all_notes_page'));
		add_submenu_page('wp-notes', $this->i18n->t('page_title_settings'), $this->i18n->t('menu_settings'), 'manage_options', 'wp-notes-settings', array($this, 'render_settings_page'));
		add_submenu_page('', $this->i18n->t('page_title_add'), $this->i18n->t('page_title_add'), $capability, 'wp-notes-add', array($this, 'render_note_form_page'));
		add_submenu_page('', $this->i18n->t('page_title_edit'), $this->i18n->t('page_title_edit'), $capability, 'wp-notes-edit', array($this, 'render_note_form_page'));
	}

	public function enqueue_assets($hook) {
		wp_enqueue_style('quill-snow', WP_NOTES_URL . 'assets/vendor/quill/quill.snow.css', array(), '1.3.7');
		wp_enqueue_style('highlightjs-theme', WP_NOTES_URL . 'assets/vendor/highlightjs/github.min.css', array(), '11.11.1');
		wp_enqueue_style('wp-notes-admin', WP_NOTES_URL . 'assets/css/admin.css', array(), WP_NOTES_VERSION);
		wp_enqueue_script('quill', WP_NOTES_URL . 'assets/vendor/quill/quill.min.js', array(), '1.3.7', true);
		wp_enqueue_script('highlightjs', WP_NOTES_URL . 'assets/vendor/highlightjs/highlight.min.js', array(), '11.11.1', true);
		wp_enqueue_script('quill-image-resize', WP_NOTES_URL . 'assets/vendor/quill-image-resize/image-resize.min.js', array('quill'), '3.0.0', true);
		wp_enqueue_script('wp-notes-admin-core', WP_NOTES_URL . 'assets/js/admin-core.js', array('jquery'), WP_NOTES_VERSION, true);
		wp_enqueue_script('wp-notes-admin-code', WP_NOTES_URL . 'assets/js/admin-code.js', array('wp-notes-admin-core', 'highlightjs'), WP_NOTES_VERSION, true);
		wp_enqueue_script('wp-notes-admin-editor', WP_NOTES_URL . 'assets/js/admin-editor.js', array('wp-notes-admin-core', 'wp-notes-admin-code', 'quill-image-resize'), WP_NOTES_VERSION, true);
		wp_enqueue_script('wp-notes-admin-modal', WP_NOTES_URL . 'assets/js/admin-modal.js', array('wp-notes-admin-editor'), WP_NOTES_VERSION, true);
		wp_enqueue_script('wp-notes-admin-notes', WP_NOTES_URL . 'assets/js/admin-notes.js', array('wp-notes-admin-modal'), WP_NOTES_VERSION, true);
		wp_enqueue_script('wp-notes-admin', WP_NOTES_URL . 'assets/js/admin.js', array('wp-notes-admin-notes'), WP_NOTES_VERSION, true);
		wp_localize_script('wp-notes-admin', 'wpNotesAdmin', array(
			'ajaxUrl'         => admin_url('admin-ajax.php'),
			'formNonce'       => wp_create_nonce('wp_notes_get_note_form'),
			'saveNonce'       => wp_create_nonce('wp_notes_save_note'),
			'deleteNonce'     => wp_create_nonce('wp_notes_delete_note'),
			'uploadNonce'     => wp_create_nonce('wp_notes_upload_image'),
			'uploadError'     => $this->i18n->t('upload_error'),
			'modalTitleAdd'   => $this->i18n->t('page_title_add'),
			'loadingText'     => $this->i18n->t('loading'),
			'savingText'      => $this->i18n->t('saving'),
			'genericError'    => $this->i18n->t('generic_error'),
			'deleteError'     => $this->i18n->t('delete_error'),
			'deleteConfirm'   => $this->i18n->t('delete_confirm'),
			'emptyNotes'      => $this->i18n->t('no_notes'),
			'copyCode'        => $this->i18n->t('copy_code'),
			'copiedText'      => $this->i18n->t('copied'),
			'showMoreCode'    => $this->i18n->t('show_more_code'),
			'showLessCode'    => $this->i18n->t('show_less_code'),
			'copyIconUrl'     => WP_NOTES_URL . 'assets/img/copy.svg',
			'closeIconUrl'    => WP_NOTES_URL . 'assets/img/close.svg',
			'currentScreenId' => WP_Notes_Context::current_screen_id(),
		));
	}

	public function register_admin_bar($admin_bar) {
		if (! is_admin() || ! is_admin_bar_showing() || ! $this->permissions->can_create()) {
			return;
		}

		$screen = get_current_screen();
		if (! $screen) {
			return;
		}

		$current_url   = WP_Notes_Context::current_admin_url();
		$page_title    = WP_Notes_Context::current_page_title();
		$screen_key    = WP_Notes_Context::current_screen_id();
		$page_exists   = $this->repository->exists('screen', $screen_key, $current_url);
		$global_exists = $this->repository->exists('global');
		$page_allowed  = $this->can_create_screen_note_for_current_screen();

		$admin_bar->add_node(array('id' => 'wp-notes-root', 'title' => $this->i18n->t('admin_bar_root')));

		$page_href = add_query_arg(array(
			'page'       => 'wp-notes-add',
			'scope'      => 'screen',
			'screen_id'  => rawurlencode($screen_key),
			'return_url' => rawurlencode($current_url),
			'page_title' => rawurlencode($page_title),
		), admin_url('admin.php'));

		$page_args = array(
			'id'     => 'wp-notes-page',
			'parent' => 'wp-notes-root',
			'title'  => $page_allowed ? ($page_exists ? $this->i18n->t('note_exists') : $this->i18n->t('admin_bar_page')) : $this->i18n->t('admin_bar_page_unavailable'),
			'meta'   => array(
				'class'      => (! $page_allowed || $page_exists) ? 'wp-notes-admin-bar__item is-disabled' : 'wp-notes-admin-bar__item',
				'data-modal' => (! $page_allowed || $page_exists) ? '0' : '1',
			),
		);
		if ($page_allowed && ! $page_exists) {
			$page_args['href'] = $page_href;
		}
		$admin_bar->add_node($page_args);

		$global_href = add_query_arg(array(
			'page'       => 'wp-notes-add',
			'scope'      => 'global',
			'return_url' => rawurlencode($current_url),
			'page_title' => rawurlencode(get_bloginfo('name')),
		), admin_url('admin.php'));

		$global_args = array(
			'id'     => 'wp-notes-global',
			'parent' => 'wp-notes-root',
			'title'  => $global_exists ? $this->i18n->t('note_exists') : $this->i18n->t('admin_bar_global'),
			'meta'   => array(
				'class'      => $global_exists ? 'wp-notes-admin-bar__item is-disabled' : 'wp-notes-admin-bar__item',
				'data-modal' => $global_exists ? '0' : '1',
			),
		);
		if (! $global_exists) {
			$global_args['href'] = $global_href;
		}
		$admin_bar->add_node($global_args);
	}

	public function render_all_notes_page() {
		if (! $this->permissions->can_manage_plugin()) {
			wp_die(esc_html($this->i18n->t('visibility_denied')));
		}

		$notes = array_filter($this->repository->get_all(), array($this, 'filter_visible_note'));
		echo '<div class="wrap wp-notes-admin-page">';
		echo '<h1>' . esc_html($this->i18n->t('page_title_all')) . '</h1>';
		$this->render_notice();
		if (empty($notes)) {
			echo '<p class="wp-notes-empty" data-wp-notes-empty="1">' . esc_html($this->i18n->t('no_notes')) . '</p>';
		} else {
			echo '<table class="widefat striped wp-notes-table" data-wp-notes-table="1"><thead><tr>';
			echo '<th>' . esc_html($this->i18n->t('column_side')) . '</th>';
			echo '<th>' . esc_html($this->i18n->t('column_scope')) . '</th>';
			echo '<th>' . esc_html($this->i18n->t('column_author')) . '</th>';
			echo '<th>' . esc_html($this->i18n->t('column_updated')) . '</th>';
			echo '<th>' . esc_html($this->i18n->t('column_edit')) . '</th>';
			echo '<th>' . esc_html($this->i18n->t('column_actions')) . '</th>';
			echo '</tr></thead><tbody>';
			foreach ($notes as $note) {
				echo $this->get_note_table_row_html($note);
			}
			echo '</tbody></table>';
		}
		echo '</div>';
	}

	public function render_settings_page() {
		if (! current_user_can('manage_options')) {
			wp_die(esc_html($this->i18n->t('visibility_denied')));
		}

		if (! function_exists('get_plugin_data')) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$plugin_data = get_plugin_data(WP_NOTES_FILE, false, false);
		echo '<div class="wrap wp-notes-admin-page">';
		echo '<h1>' . esc_html($this->i18n->t('page_title_settings')) . '</h1>';
		$this->render_notice();
		echo '<section class="wp-notes-settings-readme" aria-labelledby="wp-notes-readme-title">';
		echo '<h2 id="wp-notes-readme-title" class="wp-notes-settings-readme__title">' . esc_html($this->i18n->t('settings_about_title')) . '</h2>';
		echo '<p class="wp-notes-settings-readme__intro">' . esc_html($this->i18n->t('settings_about_intro')) . '</p>';
		echo '<h3 class="wp-notes-settings-readme__subtitle">' . esc_html($this->i18n->t('settings_about_features_title')) . '</h3>';
		echo '<ul class="wp-notes-settings-readme__list">';
		echo '<li>' . esc_html($this->i18n->t('settings_about_feature_1')) . '</li>';
		echo '<li>' . esc_html($this->i18n->t('settings_about_feature_2')) . '</li>';
		echo '<li>' . esc_html($this->i18n->t('settings_about_feature_3')) . '</li>';
		echo '<li>' . esc_html($this->i18n->t('settings_about_feature_4')) . '</li>';
		echo '</ul>';
		echo '</section>';
		echo '<section class="wp-notes-settings-readme" aria-labelledby="wp-notes-export-tools-title">';
		echo '<h2 id="wp-notes-export-tools-title" class="wp-notes-settings-readme__title">' . esc_html($this->i18n->t('export_tools_title')) . '</h2>';
		echo '<p class="wp-notes-settings-readme__intro">' . esc_html($this->i18n->t('export_tools_intro')) . '</p>';
		echo '<p>';
		echo '<a class="button button-primary" href="' . esc_url($this->get_export_download_url()) . '">' . esc_html($this->i18n->t('export_download_button')) . '</a>';
		echo '</p>';
		echo '</section>';
		echo '<div class="wp-notes-settings-footer"><div class="wp-notes-settings-footer__version">' . esc_html($this->i18n->t('version') . ': ' . $plugin_data['Version']) . '</div><div class="wp-notes-settings-footer__promo"><img class="wp-notes-settings-footer__logo" src="' . esc_url(WP_NOTES_URL . 'assets/img/Relevant.svg') . '" alt="Relevant"></div></div>';
		echo '</div>';
	}

	public function handle_export_html() {
		if (! current_user_can('manage_options')) {
			wp_die(esc_html($this->i18n->t('visibility_denied')));
		}

		check_admin_referer('wp_notes_export_html');

		$notes    = $this->get_exportable_notes();
		$filename = 'wp-notes-export-' . gmdate('Y-m-d') . '.html';

		nocache_headers();
		header('Content-Type: text/html; charset=' . get_option('blog_charset'));
		header('Content-Disposition: attachment; filename="' . $filename . '"');

		echo $this->get_export_document($notes);
		exit;
	}

	public function render_note_form_page() {
		try {
			$note_data = $this->get_note_form_state($_GET);
		} catch (Exception $exception) {
			wp_die(esc_html($exception->getMessage()));
		}

		echo '<div class="wrap wp-notes-admin-page wp-notes-editor-page"><h1>' . esc_html($this->get_note_form_title($note_data)) . '</h1>';
		echo $this->get_note_form_html($note_data, false);
		echo '</div>';
	}

	public function handle_get_note_form() {
		if (! $this->permissions->can_create()) {
			wp_send_json_error(array('message' => $this->i18n->t('create_denied')), 403);
		}

		check_ajax_referer('wp_notes_get_note_form', 'nonce');

		try {
			$note_data = $this->get_note_form_state($_GET);
		} catch (Exception $exception) {
			wp_send_json_error(array('message' => $exception->getMessage()), 400);
		}

		wp_send_json_success(array(
			'html'       => $this->get_note_form_html($note_data, true),
			'noteId'     => (int) $note_data['id'],
			'scope'      => $note_data['scope'],
			'screenId'   => $note_data['screen_id'],
			'modalTitle' => $this->get_note_form_title($note_data),
		));
	}

	public function handle_save_note() {
		if (! $this->permissions->can_create()) {
			wp_die(esc_html($this->i18n->t('create_denied')));
		}

		check_admin_referer('wp_notes_save_note');
		$result = $this->save_note_from_request($_POST);
		if (is_wp_error($result)) {
			wp_die(esc_html($result->get_error_message()));
		}

		wp_safe_redirect(add_query_arg(array('page' => 'wp-notes', 'notice' => 'note-saved'), admin_url('admin.php')));
		exit;
	}

	public function handle_save_note_ajax() {
		if (! $this->permissions->can_create()) {
			wp_send_json_error(array('message' => $this->i18n->t('create_denied')), 403);
		}

		check_ajax_referer('wp_notes_save_note', 'nonce');
		$result = $this->save_note_from_request($_POST);
		if (is_wp_error($result)) {
			wp_send_json_error(array('message' => $result->get_error_message()), 400);
		}

		$note = $this->repository->get($result);
		if (! $note) {
			wp_send_json_error(array('message' => $this->i18n->t('generic_error')), 500);
		}

		$can_view = $this->permissions->can_view($note);

		wp_send_json_success(array(
			'message'  => $this->i18n->t('note_saved'),
			'noteId'   => (int) $note['id'],
			'scope'    => $note['scope'],
			'screenId' => $note['screen_id'],
			'rowHtml'  => $can_view ? $this->get_note_table_row_html($note) : '',
			'cardHtml' => $can_view ? WP_Notes_Renderer::render_card_html($note, $this->i18n, $this->permissions) : '',
		));
	}

	public function handle_delete_note() {
		$note_id = isset($_GET['note_id']) ? absint($_GET['note_id']) : 0;
		check_admin_referer('wp_notes_delete_' . $note_id);

		$result = $this->delete_note_from_request($_GET);
		if (is_wp_error($result)) {
			wp_die(esc_html($result->get_error_message()));
		}

		wp_safe_redirect(add_query_arg(array('page' => 'wp-notes', 'notice' => 'note-deleted'), admin_url('admin.php')));
		exit;
	}

	public function handle_download_note_markdown() {
		$note_id = isset($_GET['note_id']) ? absint($_GET['note_id']) : 0;
		check_admin_referer('wp_notes_download_' . $note_id);

		$note = $note_id ? $this->repository->get($note_id) : null;
		if (! $note || ! $this->permissions->can_view($note)) {
			wp_die(esc_html($this->i18n->t('visibility_denied')));
		}

		$markdown = WP_Notes_Markdown::convert($note['content']);
		$filename = $this->get_note_markdown_filename($note);

		nocache_headers();
		header('Content-Type: text/markdown; charset=UTF-8');
		header('Content-Disposition: attachment; filename="' . $filename . '"');

		echo $markdown;
		exit;
	}

	public function handle_delete_note_ajax() {
		check_ajax_referer('wp_notes_delete_note', 'nonce');

		$result = $this->delete_note_from_request($_POST);
		if (is_wp_error($result)) {
			wp_send_json_error(array('message' => $result->get_error_message()), 400);
		}

		wp_send_json_success(array(
			'message'  => $this->i18n->t('note_deleted'),
			'noteId'   => (int) $result['note_id'],
			'scope'    => $result['scope'],
			'screenId' => $result['screen_id'],
		));
	}

	public function handle_upload_image() {
		if (! $this->permissions->can_create()) {
			wp_send_json_error(array('message' => $this->i18n->t('create_denied')), 403);
		}
		check_ajax_referer('wp_notes_upload_image', 'nonce');
		if (empty($_FILES['file']['name'])) {
			wp_send_json_error(array('message' => $this->i18n->t('upload_error')), 400);
		}

		$file = $_FILES['file'];
		$type = wp_check_filetype_and_ext($file['tmp_name'], $file['name'], self::UPLOAD_TYPES);
		if (empty($type['ext']) || ! empty($file['error'])) {
			wp_send_json_error(array('message' => $this->i18n->t('upload_error')), 400);
		}

		WP_Notes_Plugin::ensure_storage();
		$filename = wp_unique_filename(WP_Notes_Plugin::storage_path(), sanitize_file_name($file['name']));
		$target   = WP_Notes_Plugin::storage_path() . $filename;
		if (! @move_uploaded_file($file['tmp_name'], $target)) {
			wp_send_json_error(array('message' => $this->i18n->t('upload_error')), 500);
		}

		wp_send_json_success(array('url' => WP_Notes_Plugin::storage_url() . rawurlencode($filename)));
	}

	public function get_note_table_row_html($note) {
		$edit_url   = add_query_arg(array('page' => 'wp-notes-edit', 'note_id' => $note['id']), admin_url('admin.php'));
		$delete_url = wp_nonce_url(add_query_arg(array('action' => 'wp_notes_delete_note', 'note_id' => $note['id']), admin_url('admin-post.php')), 'wp_notes_delete_' . $note['id']);
		$side_label = $this->resolve_note_side_label($note);
		$theme_class = self::get_note_theme_class($note);

		ob_start();
		echo '<tr class="wp-notes-table__row ' . esc_attr($theme_class) . '" data-note-row-id="' . esc_attr($note['id']) . '" data-note-scope="' . esc_attr($note['scope']) . '" data-note-screen-id="' . esc_attr($note['screen_id']) . '">';
		if ('global' === $note['scope']) {
			echo '<td><span class="wp-notes-theme-swatch ' . esc_attr($theme_class) . '" aria-hidden="true"></span>' . esc_html($this->i18n->t('all_side')) . '</td>';
		} else {
			echo '<td><span class="wp-notes-theme-swatch ' . esc_attr($theme_class) . '" aria-hidden="true"></span><a class="wp-notes-table__title" href="' . esc_url($note['page_url']) . '">' . esc_html($side_label) . '</a></td>';
		}
		echo '<td>' . esc_html('global' === $note['scope'] ? $this->i18n->t('scope_global') : $this->i18n->t('scope_screen')) . '</td>';
		echo '<td>' . esc_html($this->user_label($note['author_id'])) . '</td>';
		echo '<td>' . esc_html(mysql2date('Y-m-d H:i', $note['updated_at'])) . '</td>';
		echo '<td>' . esc_html($this->access_label($note['edit_mode'])) . '</td>';
		echo '<td class="wp-notes-table__actions">';
		if ($this->permissions->can_edit($note)) {
			echo '<a class="button button-small wp-notes-open-modal" href="' . esc_url($edit_url) . '">' . esc_html($this->i18n->t('edit')) . '</a> ';
			echo '<a class="button button-small wp-notes-delete-note" data-confirm="' . esc_attr($this->i18n->t('delete_confirm')) . '" href="' . esc_url($delete_url) . '" data-note-id="' . esc_attr($note['id']) . '" data-note-scope="' . esc_attr($note['scope']) . '" data-note-screen-id="' . esc_attr($note['screen_id']) . '">' . esc_html($this->i18n->t('delete')) . '</a>';
		}
		echo '</td>';
		echo '</tr>';
		return ob_get_clean();
	}

	public function render_modal_root() {
		if (! is_admin() || ! $this->permissions->can_create()) {
			return;
		}

		echo '<div class="wp-notes-modal" data-wp-notes-modal hidden>';
		echo '<div class="wp-notes-modal__backdrop" data-wp-notes-close></div>';
		echo '<div class="wp-notes-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="wp-notes-modal-title">';
		echo '<div class="wp-notes-modal__header"><h2 id="wp-notes-modal-title" class="wp-notes-modal__title"></h2><button type="button" class="wp-notes-modal__close" data-wp-notes-close aria-label="' . esc_attr($this->i18n->t('close')) . '">&times;</button></div>';
		echo '<div class="wp-notes-modal__content" data-wp-notes-modal-content></div>';
		echo '</div>';
		echo '</div>';
	}

	private function get_note_form_html($note_data, $is_modal) {
		ob_start();
		echo '<form class="wp-notes-form' . ($is_modal ? ' is-modal' : '') . '" method="post" action="' . esc_url(admin_url('admin-post.php')) . '" data-wp-notes-form="1">';
		wp_nonce_field('wp_notes_save_note');
		echo '<input type="hidden" name="action" value="wp_notes_save_note">';
		echo '<input type="hidden" name="note_id" value="' . esc_attr($note_data['id']) . '">';
		echo '<input type="hidden" name="scope" value="' . esc_attr($note_data['scope']) . '">';
		echo '<input type="hidden" name="screen_id" value="' . esc_attr($note_data['screen_id']) . '">';
		echo '<input type="hidden" name="page_url" value="' . esc_attr($note_data['page_url']) . '">';
		echo '<input type="hidden" name="page_title" value="' . esc_attr($note_data['page_title']) . '">';
		echo '<div class="wp-notes-form__messages" data-wp-notes-form-messages></div>';
		echo '<table class="form-table wp-notes-form__table">';
		if (! $is_modal) {
			echo '<tr><th scope="row">' . esc_html($this->i18n->t('form_scope')) . '</th><td>' . esc_html('global' === $note_data['scope'] ? $this->i18n->t('scope_global') : $this->i18n->t('scope_screen')) . '</td></tr>';
			echo '<tr><th scope="row">' . esc_html($this->i18n->t('form_page_title')) . '</th><td>' . esc_html($note_data['page_title']) . '</td></tr>';
			echo '<tr><th scope="row">' . esc_html($this->i18n->t('form_page_url')) . '</th><td><code>' . esc_html($note_data['page_url']) . '</code></td></tr>';
		}
		echo '<tr><th scope="row"></th><td><div class="wp-notes-editor-tools"><input type="file" class="wp-notes-upload-input" accept="' . esc_attr(implode(',', self::UPLOAD_TYPES)) . '" hidden></div>';
		echo $this->theme_field('note_theme', $note_data['note_theme']);
		echo '<div class="wp-notes-rich-editor" data-quill-root="1">';
		echo '<div class="wp-notes-rich-editor__surface" data-quill-editor="1">' . self::sanitize_note_content($note_data['content']) . '</div>';
		echo '<textarea class="wp-notes-form__textarea" id="wp_notes_content" name="content" rows="16" data-quill-input="1" hidden>' . esc_textarea($note_data['content']) . '</textarea>';
		echo '</div>';
		echo '</td></tr>';
		echo '<tr><th scope="row">' . esc_html($this->i18n->t('form_edit_access')) . '</th><td>' . $this->access_field('edit_mode', $note_data['edit_mode']) . '</td></tr>';
		echo '<tr><th scope="row">' . esc_html($this->i18n->t('form_collapsed_height')) . '</th><td>' . $this->collapsed_height_field('collapse_mode', 'collapsed_height', $note_data['collapsed_height']) . '</td></tr>';
		echo '</table>';
		echo '<div class="wp-notes-form__actions">';
		submit_button($note_data['id'] ? $this->i18n->t('update_note') : $this->i18n->t('save_note'), 'primary', 'submit', false, array('data-wp-notes-submit' => '1', 'data-label' => $note_data['id'] ? $this->i18n->t('update_note') : $this->i18n->t('save_note')));
		if ($is_modal) {
			echo ' <button type="button" class="button wp-notes-form__cancel" data-wp-notes-close>' . esc_html($this->i18n->t('cancel')) . '</button>';
		} else {
			echo ' <a class="button wp-notes-form__cancel" href="' . esc_url(admin_url('admin.php?page=wp-notes')) . '">' . esc_html($this->i18n->t('cancel')) . '</a>';
		}
		echo '</div></form>';
		return ob_get_clean();
	}

	private function access_field($mode_name, $mode_value) {
		ob_start(); ?>
		<fieldset class="wp-notes-access-field">
			<div class="wp-notes-access-field__row">
				<label class="wp-notes-access-field__option"><input type="radio" name="<?php echo esc_attr($mode_name); ?>" value="author" <?php checked($mode_value, 'author'); ?>> <?php echo esc_html($this->i18n->t('access_author')); ?></label>
			</div>
			<div class="wp-notes-access-field__row">
				<label class="wp-notes-access-field__option"><input type="radio" name="<?php echo esc_attr($mode_name); ?>" value="anyone" <?php checked($mode_value, 'anyone'); ?>> <?php echo esc_html($this->i18n->t('access_anyone')); ?></label>
			</div>
		</fieldset>
		<?php
		return ob_get_clean();
	}

	private function collapsed_height_field($mode_name, $height_name, $height_value) {
		$height_value = self::normalize_collapsed_height($height_value);
		$mode         = $height_value > 0 ? 'custom' : 'default';
		$input_value  = $height_value > 0 ? $height_value : 60;

		ob_start(); ?>
		<fieldset class="wp-notes-collapse-field">
			<div class="wp-notes-collapse-field__row">
				<label class="wp-notes-collapse-field__option"><input type="radio" name="<?php echo esc_attr($mode_name); ?>" value="default" data-wp-notes-collapse-mode <?php checked($mode, 'default'); ?>> <?php echo esc_html($this->i18n->t('collapse_default')); ?></label>
			</div>
			<div class="wp-notes-collapse-field__row">
				<label class="wp-notes-collapse-field__option"><input type="radio" name="<?php echo esc_attr($mode_name); ?>" value="custom" data-wp-notes-collapse-mode <?php checked($mode, 'custom'); ?>> <?php echo esc_html($this->i18n->t('collapse_custom')); ?></label>
				<input type="number" class="small-text wp-notes-collapse-field__height" name="<?php echo esc_attr($height_name); ?>" min="1" max="100" step="1" value="<?php echo esc_attr($input_value); ?>" <?php disabled('custom' !== $mode); ?>>
				<span class="wp-notes-collapse-field__unit">px</span>
			</div>
		</fieldset>
		<?php
		return ob_get_clean();
	}

	private function theme_field($field_name, $selected_theme) {
		$themes = $this->note_theme_options();

		ob_start(); ?>
		<fieldset class="wp-notes-theme-field">
			<legend class="wp-notes-theme-field__label"><?php echo esc_html($this->i18n->t('form_note_background')); ?></legend>
			<div class="wp-notes-theme-row">
				<?php foreach ($themes as $theme_key => $theme_label) : ?>
					<label class="wp-notes-theme-option" title="<?php echo esc_attr($theme_label); ?>">
						<input type="radio" name="<?php echo esc_attr($field_name); ?>" value="<?php echo esc_attr($theme_key); ?>" <?php checked(self::normalize_note_theme($selected_theme), $theme_key); ?>>
						<span class="wp-notes-theme-option__swatch <?php echo esc_attr(self::get_note_theme_class($theme_key)); ?>" aria-hidden="true"></span>
						<span class="screen-reader-text"><?php echo esc_html($theme_label); ?></span>
					</label>
				<?php endforeach; ?>
			</div>
		</fieldset>
		<?php
		return ob_get_clean();
	}

	private function filter_visible_note($note) {
		return $this->permissions->can_view($note);
	}

	private function access_label($mode) {
		if ('anyone' === $mode) {
			return $this->i18n->t('access_anyone');
		}

		return $this->i18n->t('access_author');
	}

	private function user_label($user_id) {
		$user = get_user_by('id', $user_id);
		return $user ? $user->display_name : '#' . (int) $user_id;
	}

	private function render_notice() {
		$notice  = isset($_GET['notice']) ? sanitize_key(wp_unslash($_GET['notice'])) : '';
		$message = '';
		if ('note-saved' === $notice) {
			$message = $this->i18n->t('note_saved');
		} elseif ('note-deleted' === $notice) {
			$message = $this->i18n->t('note_deleted');
		}
		if ($message) {
			echo '<div class="notice notice-success is-dismissible wp-notes-notice"><p>' . esc_html($message) . '</p></div>';
		}
	}

	private function get_export_download_url() {
		return wp_nonce_url(
			add_query_arg(array('action' => 'wp_notes_export_html'), admin_url('admin-post.php')),
			'wp_notes_export_html'
		);
	}

	private function get_exportable_notes() {
		$notes = $this->repository->get_all();

		return array_values(array_filter($notes, array($this, 'filter_visible_note')));
	}

	private function get_export_document($notes) {
		$charset = get_option('blog_charset');

		return '<!doctype html><html lang="' . esc_attr(get_locale()) . '"><head><meta charset="' . esc_attr($charset) . '"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' . esc_html(get_bloginfo('name') . ' - ' . $this->i18n->t('export_document_title')) . '</title><style>' . $this->get_export_styles() . '</style></head><body>' . $this->get_export_document_markup($notes) . '<script>' . $this->get_export_script() . '</script></body></html>';
	}

	private function get_export_script() {
		$labels = wp_json_encode(array(
			'more' => $this->i18n->t('show_more_code'),
			'less' => $this->i18n->t('show_less_code'),
		));

		return 'document.addEventListener("DOMContentLoaded",function(){'
			. 'var labels=' . $labels . ';'
			. 'var threshold=260;'
			. 'document.querySelectorAll(".wp-notes-export-note__content pre").forEach(function(block){'
			. 'if(block.scrollHeight<=threshold){return;}'
			. 'var wrap=document.createElement("div");'
			. 'wrap.className="wp-notes-code-wrap is-collapsed";'
			. 'block.parentNode.insertBefore(wrap,block);'
			. 'wrap.appendChild(block);'
			. 'var toggle=document.createElement("button");'
			. 'toggle.type="button";'
			. 'toggle.className="wp-notes-code-toggle";'
			. 'toggle.textContent=labels.more;'
			. 'toggle.addEventListener("click",function(){'
			. 'var collapsed=!wrap.classList.contains("is-collapsed");'
			. 'wrap.classList.toggle("is-collapsed",collapsed);'
			. 'toggle.textContent=collapsed?labels.more:labels.less;'
			. '});'
			. 'wrap.appendChild(toggle);'
			. '});'
			. '});';
	}

	private function get_export_document_markup($notes) {
		$title        = get_bloginfo('name');
		$generated_at = current_time('mysql');
		$count        = count($notes);

		ob_start();
		echo '<div class="wp-notes-export">';
		echo '<header class="wp-notes-export__header">';
		echo '<p class="wp-notes-export__eyebrow">' . esc_html($this->i18n->t('menu_root')) . '</p>';
		echo '<h1 class="wp-notes-export__title">' . esc_html($title) . '</h1>';
		echo '<p class="wp-notes-export__summary">' . esc_html($this->i18n->t('export_generated_at')) . ': ' . esc_html(mysql2date('Y-m-d H:i', $generated_at)) . '</p>';
		echo '<p class="wp-notes-export__summary">' . esc_html($this->i18n->t('export_total_notes')) . ': ' . esc_html((string) $count) . '</p>';
		echo '</header>';

		if (empty($notes)) {
			echo '<section class="wp-notes-export__empty"><p>' . esc_html($this->i18n->t('no_notes')) . '</p></section>';
		} else {
			foreach ($notes as $note) {
				echo $this->get_export_note_html($note);
			}
		}

		echo '</div>';
		return ob_get_clean();
	}

	private function get_export_note_html($note) {
		$scope_label = 'global' === $note['scope'] ? $this->i18n->t('scope_global') : $this->i18n->t('scope_screen');
		$side_label  = $this->resolve_note_side_label($note);
		$content     = $this->inline_export_images(self::sanitize_note_content($note['content']));

		ob_start();
		echo '<article class="wp-notes-export-note">';
		echo '<header class="wp-notes-export-note__header">';
		echo '<div>';
		echo '<p class="wp-notes-export-note__scope">' . esc_html($scope_label) . '</p>';
		echo '<h2 class="wp-notes-export-note__title">' . esc_html($side_label) . '</h2>';
		echo '</div>';
		echo '<div class="wp-notes-export-note__meta">';
		echo '<p><strong>' . esc_html($this->i18n->t('column_author')) . ':</strong> ' . esc_html($this->user_label($note['author_id'])) . '</p>';
		echo '<p><strong>' . esc_html($this->i18n->t('column_updated')) . ':</strong> ' . esc_html(mysql2date('Y-m-d H:i', $note['updated_at'])) . '</p>';
		echo '<p><strong>' . esc_html($this->i18n->t('form_edit_access')) . ':</strong> ' . esc_html($this->access_label($note['edit_mode'])) . '</p>';
		if (! empty($note['page_url'])) {
			echo '<p><strong>' . esc_html($this->i18n->t('form_page_url')) . ':</strong> <a href="' . esc_url($note['page_url']) . '">' . esc_html($note['page_url']) . '</a></p>';
		}
		echo '</div>';
		echo '</header>';
		echo '<div class="wp-notes-export-note__content">' . $content . '</div>';
		echo '</article>';

		return ob_get_clean();
	}

	private function inline_export_images($content) {
		if ('' === (string) $content || false === strpos((string) $content, '<img')) {
			return (string) $content;
		}

		return preg_replace_callback(
			'/<img\b[^>]*\bsrc=(["\'])(.*?)\1/i',
			array($this, 'replace_export_image_source'),
			(string) $content
		);
	}

	private function replace_export_image_source($matches) {
		$quote = isset($matches[1]) ? $matches[1] : '"';
		$src   = isset($matches[2]) ? esc_url_raw(html_entity_decode((string) $matches[2])) : '';

		if ('' === $src) {
			return $matches[0];
		}

		$data_uri = $this->build_export_image_data_uri($src);
		if ('' === $data_uri) {
			return $matches[0];
		}

		return str_replace('src=' . $quote . $matches[2] . $quote, 'src=' . $quote . esc_attr($data_uri) . $quote, $matches[0]);
	}

	private function build_export_image_data_uri($src) {
		$file_path = WP_Notes_Plugin::storage_file_for_src($src);
		if ('' === $file_path || ! file_exists($file_path) || ! is_readable($file_path)) {
			return '';
		}

		$filetype = wp_check_filetype($file_path);
		$mime     = ! empty($filetype['type']) ? $filetype['type'] : 'application/octet-stream';
		$content  = file_get_contents($file_path);

		if (false === $content) {
			return '';
		}

		return 'data:' . $mime . ';base64,' . base64_encode($content);
	}

	private function get_export_styles() {
		return 'body{margin:0;padding:32px;background:#f3f0e8;color:#1f1c18;font:16px/1.6 "Segoe UI",Arial,sans-serif}a{color:#704f1e}img{max-width:100%;height:auto}pre{overflow:auto;padding:16px;background:#1f2430;color:#f5f5f5;border-radius:12px}.wp-notes-code-wrap{position:relative;margin:1em 0;border:1px solid #333c4d;border-radius:12px;overflow:hidden}.wp-notes-code-wrap pre{margin:0;border:0;border-radius:0}.wp-notes-code-wrap.is-collapsed pre{max-height:40px;overflow:hidden}.wp-notes-code-wrap.is-collapsed::after{content:"";position:absolute;left:0;right:0;bottom:30px;height:24px;background:linear-gradient(to bottom,rgba(31,36,48,0) 0%,rgba(31,36,48,.85) 65%,#1f2430 100%);pointer-events:none}.wp-notes-code-toggle{display:block;width:100%;margin-top:0;padding:6px 10px;border:0;border-radius:0;background:#1f2430;color:#9fd0ff;font:600 12px/1.4 "Segoe UI",Arial,sans-serif;cursor:pointer;text-align:center}.wp-notes-code-toggle:hover,.wp-notes-code-toggle:focus{background:#242b3a}code{font-family:Consolas,"Courier New",monospace}blockquote{margin:0;padding:16px 20px;border-left:4px solid #c9a66b;background:#fffaf0}.wp-notes-export{max-width:960px;margin:0 auto}.wp-notes-export__header{margin-bottom:32px;padding:28px 32px;border-radius:24px;background:linear-gradient(135deg,#fff6df,#f3e2b7);box-shadow:0 16px 40px rgba(88,63,18,.12)}.wp-notes-export__eyebrow{margin:0 0 8px;text-transform:uppercase;letter-spacing:.08em;font:700 12px/1.2 "Segoe UI",Arial,sans-serif;color:#7a5a24}.wp-notes-export__title{margin:0 0 12px;font-size:40px;line-height:1.1}.wp-notes-export__summary{margin:4px 0;color:#5b5145}.wp-notes-export__empty,.wp-notes-export-note{margin-bottom:24px;padding:24px 28px;border:1px solid #e4d7bd;border-radius:20px;background:#fffdf8;box-shadow:0 12px 28px rgba(53,40,18,.06)}.wp-notes-export-note__header{display:flex;justify-content:space-between;gap:24px;margin-bottom:20px;padding-bottom:18px;border-bottom:1px solid #eee0c7}.wp-notes-export-note__scope{margin:0 0 6px;font:700 12px/1.2 "Segoe UI",Arial,sans-serif;letter-spacing:.08em;text-transform:uppercase;color:#8a6a33}.wp-notes-export-note__title{margin:0;font-size:28px;line-height:1.2}.wp-notes-export-note__meta p{margin:0 0 8px;font-size:14px;color:#5b5145}.wp-notes-export-note__content>*:first-child{margin-top:0}.wp-notes-export-note__content>*:last-child{margin-bottom:0}@media print{body{background:#fff;padding:0}.wp-notes-export__header,.wp-notes-export-note{box-shadow:none;border-color:#d8d8d8}.wp-notes-export-note{break-inside:avoid}}@media (max-width:700px){body{padding:16px}.wp-notes-export__header,.wp-notes-export-note{padding:20px}.wp-notes-export-note__header{display:block}.wp-notes-export-note__title{font-size:24px}}';
	}

	private function get_note_form_state($request) {
		$note_id = isset($request['note_id']) ? absint($request['note_id']) : 0;
		$note    = $note_id ? $this->repository->get($note_id) : null;

		if ($note_id && ! $note) {
			throw new Exception($this->i18n->t('visibility_denied'));
		}

		if ($note && ! $this->permissions->can_edit($note)) {
			throw new Exception($this->i18n->t('edit_denied'));
		}

		$scope = $note ? $note['scope'] : (isset($request['scope']) ? sanitize_key(wp_unslash($request['scope'])) : 'screen');
		$scope = in_array($scope, array('screen', 'global'), true) ? $scope : 'screen';

		$screen_id  = $note ? $note['screen_id'] : (isset($request['screen_id']) ? sanitize_text_field(rawurldecode(wp_unslash($request['screen_id']))) : '');
		$page_url   = $note ? $note['page_url'] : (isset($request['return_url']) ? esc_url_raw(rawurldecode(wp_unslash($request['return_url']))) : (isset($request['page_url']) ? esc_url_raw(wp_unslash($request['page_url'])) : WP_Notes_Context::current_admin_url()));
		$page_title = $note ? $note['page_title'] : (isset($request['page_title']) ? sanitize_text_field(rawurldecode(wp_unslash($request['page_title']))) : WP_Notes_Context::current_page_title());

		if ('screen' === $scope && '' === $screen_id) {
			throw new Exception($this->i18n->t('missing_screen'));
		}

		if ('screen' === $scope && ! $note && ! $this->can_create_screen_note_for_request($screen_id, $page_url)) {
			throw new Exception($this->i18n->t('screen_note_page_only'));
		}

		return array(
			'id'         => $note ? $note['id'] : 0,
			'scope'      => $scope,
			'screen_id'  => $screen_id,
			'page_url'   => $page_url,
			'page_title' => $page_title,
			'content'    => $note ? $note['content'] : '',
			'edit_mode'  => ($note && 'anyone' === $note['edit_mode']) ? 'anyone' : 'author',
			'note_theme' => $note ? self::normalize_note_theme($note['note_theme']) : self::DEFAULT_NOTE_THEME,
			'collapsed_height' => $note ? self::normalize_collapsed_height($note['collapsed_height']) : 0,
		);
	}

	private function save_note_from_request($request) {
		$scope     = isset($request['scope']) ? sanitize_key(wp_unslash($request['scope'])) : 'screen';
		$scope     = in_array($scope, array('screen', 'global'), true) ? $scope : 'screen';
		$screen_id = isset($request['screen_id']) ? sanitize_text_field(wp_unslash($request['screen_id'])) : '';
		$page_url  = isset($request['page_url']) ? esc_url_raw(wp_unslash($request['page_url'])) : '';
		$note_id   = isset($request['note_id']) ? absint($request['note_id']) : 0;
		$existing  = $note_id ? $this->repository->get($note_id) : null;

		if ('screen' === $scope && '' === $screen_id) {
			return new WP_Error('missing_screen', $this->i18n->t('missing_screen'));
		}

		if ('screen' === $scope && ! $this->can_create_screen_note_for_request($screen_id, $page_url)) {
			return new WP_Error('screen_note_page_only', $this->i18n->t('screen_note_page_only'));
		}

		if (! $existing) {
			$existing = ('global' === $scope) ? $this->repository->get_global() : $this->repository->get_for_screen($screen_id, $page_url);
			if ($existing) {
				$note_id = (int) $existing['id'];
			}
		}

		if ($existing && ! $this->permissions->can_edit($existing)) {
			return new WP_Error('edit_denied', $this->i18n->t('edit_denied'));
		}

		$edit_mode     = isset($request['edit_mode']) ? sanitize_key(wp_unslash($request['edit_mode'])) : 'author';
		$allowed_modes = array('author', 'anyone');
		$edit_mode     = in_array($edit_mode, $allowed_modes, true) ? $edit_mode : 'author';
		$page_title    = isset($request['page_title']) ? sanitize_text_field(wp_unslash($request['page_title'])) : '';
		$content       = isset($request['content']) ? self::sanitize_note_content(wp_unslash($request['content'])) : '';
		$note_theme    = isset($request['note_theme']) ? self::normalize_note_theme(wp_unslash($request['note_theme'])) : self::DEFAULT_NOTE_THEME;
		$collapse_mode = isset($request['collapse_mode']) ? sanitize_key(wp_unslash($request['collapse_mode'])) : 'default';
		$collapsed_height = ('custom' === $collapse_mode && isset($request['collapsed_height'])) ? self::normalize_collapsed_height(wp_unslash($request['collapsed_height'])) : 0;
		$previous_note = $existing ? $existing : null;

		$saved_note_id = $this->repository->save(array(
			'id'         => $note_id,
			'scope'      => $scope,
			'screen_id'  => $screen_id,
			'page_url'   => $page_url,
			'page_title' => $page_title,
			'content'    => $content,
			'author_id'  => $existing ? $existing['author_id'] : get_current_user_id(),
			'edit_mode'  => $edit_mode,
			'note_theme' => $note_theme,
			'collapsed_height' => $collapsed_height,
		));

		if ($previous_note && $saved_note_id > 0) {
			$this->delete_removed_note_images($previous_note, array(
				'id'      => $saved_note_id,
				'content' => $content,
			));
		}

		return $saved_note_id;
	}

	private function delete_note_from_request($request) {
		$note_id = isset($request['note_id']) ? absint($request['note_id']) : 0;
		$note    = $note_id ? $this->repository->get($note_id) : null;
		if (! $note || ! $this->permissions->can_edit($note)) {
			return new WP_Error('edit_denied', $this->i18n->t('edit_denied'));
		}

		$this->delete_note_images($note);
		$this->repository->delete($note_id);

		return array(
			'note_id'   => $note_id,
			'scope'     => $note['scope'],
			'screen_id' => $note['screen_id'],
		);
	}

	private function get_note_markdown_filename($note) {
		$slug = sanitize_title($this->resolve_note_side_label($note));

		if ('' === $slug) {
			$slug = 'note';
		}

		return $slug . '-' . (int) $note['id'] . '.md';
	}

	private function resolve_note_side_label($note) {
		$object_id = $this->extract_object_id_from_note($note);
		if ($object_id > 0) {
			$post = get_post($object_id);
			if ($post && '' !== trim($post->post_title)) {
				return wp_strip_all_tags($post->post_title);
			}
		}

		return ! empty($note['page_title']) ? $note['page_title'] : get_bloginfo('name');
	}

	private function get_note_form_title($note_data) {
		$prefix = ! empty($note_data['id']) ? $this->i18n->t('form_title_edit_prefix') : $this->i18n->t('form_title_add_prefix');
		$type   = ('global' === $note_data['scope']) ? $this->i18n->t('whole_site_note_label') : $this->i18n->t('page_note_label');

		return trim($prefix . ' ' . $type);
	}

	private function extract_object_id_from_note($note) {
		if (! empty($note['screen_id']) && false !== strpos($note['screen_id'], ':')) {
			$parts = explode(':', (string) $note['screen_id']);
			$last  = end($parts);
			$id    = absint($last);
			if ($id > 0) {
				return $id;
			}
		}

		if (! empty($note['page_url'])) {
			$query = wp_parse_url($note['page_url'], PHP_URL_QUERY);
			if (is_string($query)) {
				parse_str($query, $params);
				foreach (array('post', 'post_ID') as $key) {
					if (! empty($params[$key])) {
						$id = absint($params[$key]);
						if ($id > 0) {
							return $id;
						}
					}
				}
			}
		}

		return 0;
	}

	private function delete_note_images($note) {
		$image_sources = $this->extract_local_note_image_sources($note);

		foreach ($image_sources as $source) {
			if ($this->repository->has_content_reference_excluding_note($source['src'], $note['id'])) {
				continue;
			}

			if (file_exists($source['path'])) {
				wp_delete_file($source['path']);
			}
		}
	}

	private function delete_removed_note_images($previous_note, $updated_note) {
		$previous_sources = $this->extract_local_note_image_sources($previous_note);
		$current_sources  = $this->extract_local_note_image_sources($updated_note);
		$current_by_src   = array();

		foreach ($current_sources as $source) {
			$current_by_src[$source['src']] = true;
		}

		foreach ($previous_sources as $source) {
			if (isset($current_by_src[$source['src']])) {
				continue;
			}

			if ($this->repository->has_content_reference_excluding_note($source['src'], $updated_note['id'])) {
				continue;
			}

			if (file_exists($source['path'])) {
				wp_delete_file($source['path']);
			}
		}
	}

	private function extract_local_note_image_sources($note) {
		$content = isset($note['content']) ? (string) $note['content'] : '';
		$matches = array();
		$sources = array();

		if ('' === $content) {
			return array();
		}

		preg_match_all('/<img[^>]+src=(["\'])(.*?)\1/i', $content, $matches);
		if (empty($matches[2])) {
			return array();
		}

		foreach ($matches[2] as $src) {
			$src = esc_url_raw(html_entity_decode((string) $src));

			$path = '' === $src ? '' : WP_Notes_Plugin::storage_file_for_src($src);
			if ('' === $path) {
				continue;
			}

			$sources[$src] = array(
				'src'  => $src,
				'path' => $path,
			);
		}

		return array_values($sources);
	}

	private function note_theme_options() {
		$options = array();
		foreach (self::NOTE_THEMES as $theme) {
			$options[$theme] = $this->i18n->t('theme_' . $theme);
		}

		return $options;
	}

}
