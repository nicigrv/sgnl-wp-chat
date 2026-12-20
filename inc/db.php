<?php
/**
 * Datenbank: Gespräche, Nachrichten, Inhalts-Index.
 *
 * @package sgnl-chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tabellennamen.
 *
 * @param string $t conv|msg|index.
 * @return string
 */
function sgnl_chat_table( $t ) {
	global $wpdb;
	return $wpdb->prefix . 'sgnl_chat_' . $t;
}

/** Tabellen anlegen/aktualisieren. */
function sgnl_chat_install() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$cs = $wpdb->get_charset_collate();
	dbDelta( 'CREATE TABLE ' . sgnl_chat_table( 'conv' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		token char(40) NOT NULL,
		name varchar(120) NOT NULL DEFAULT '',
		email varchar(190) NOT NULL DEFAULT '',
		status varchar(20) NOT NULL DEFAULT 'bot',
		page varchar(255) NOT NULL DEFAULT '',
		ip_hash char(64) NOT NULL DEFAULT '',
		assigned bigint(20) unsigned NOT NULL DEFAULT 0,
		team_unread tinyint(1) NOT NULL DEFAULT 0,
		created datetime NOT NULL,
		updated datetime NOT NULL,
		handoff_at datetime NULL DEFAULT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY token (token),
		KEY status (status),
		KEY updated (updated)
	) $cs;" );
	dbDelta( 'CREATE TABLE ' . sgnl_chat_table( 'msg' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		conv_id bigint(20) unsigned NOT NULL,
		sender varchar(10) NOT NULL,
		user_id bigint(20) unsigned NOT NULL DEFAULT 0,
		body longtext NOT NULL,
		meta longtext NULL,
		created datetime NOT NULL,
		PRIMARY KEY  (id),
		KEY conv_id (conv_id)
	) $cs;" );
	dbDelta( 'CREATE TABLE ' . sgnl_chat_table( 'index' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		post_id bigint(20) unsigned NOT NULL DEFAULT 0,
		chunk smallint(5) unsigned NOT NULL DEFAULT 0,
		kind varchar(20) NOT NULL DEFAULT '',
		title text NOT NULL,
		url varchar(500) NOT NULL DEFAULT '',
		content mediumtext NOT NULL,
		modified datetime NOT NULL,
		PRIMARY KEY  (id),
		KEY post_id (post_id),
		FULLTEXT KEY ft (title,content)
	) $cs;" );
	update_option( 'sgnl_chat_db_version', SGNL_CHAT_VERSION );
}

/* Täglich: alte Gespräche löschen (Datenschutz) und Index auffrischen */
add_action( 'sgnl_chat_daily', function () {
	global $wpdb;
	$days = max( 7, (int) sgnl_chat_opt( 'retention_days' ) );
	$old  = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . sgnl_chat_table( 'conv' ) . ' WHERE updated < %s', gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) ); // phpcs:ignore
	foreach ( $old as $id ) {
		sgnl_chat_delete_conv( (int) $id );
	}
	sgnl_chat_index_start();
} );
