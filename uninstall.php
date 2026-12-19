<?php

if (! defined('WP_UNINSTALL_PLUGIN')) {
	exit;
}

global $wpdb;

$table_name = $wpdb->prefix . 'wp_notes';
$wpdb->query("DROP TABLE IF EXISTS {$table_name}");
delete_option('wp_notes_db_version');

$storage_path = trailingslashit(plugin_dir_path(__FILE__)) . 'storage';

if (is_dir($storage_path)) {
	$iterator = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator($storage_path, RecursiveDirectoryIterator::SKIP_DOTS),
		RecursiveIteratorIterator::CHILD_FIRST
	);

	foreach ($iterator as $item) {
		if ($item->isDir()) {
			rmdir($item->getPathname());
		} else {
			unlink($item->getPathname());
		}
	}

	rmdir($storage_path);
}

// Tells the centre, and removes what the beacon stored (with the last of Relevant's plugins).
require_once __DIR__ . '/beacon/load.php';
Relevant_Beacon_Loader::uninstall('wp-notes');
