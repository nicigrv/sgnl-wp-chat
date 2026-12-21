<?php
/**
 * Plugin Name:       SG Neptun Chat
 * Plugin URI:        https://sgnl.de/
 * Description:       Chat auf der Website der SG Neptun: Der KI-Assistent „Neptun“ (Claude) beantwortet Fragen direkt aus den Inhalten der Website. Hilft das nicht, geht der Chat ans Team. Das Team antwortet im Dashboard – die Antwort erscheint im Chat und kommt per E-Mail (Microsoft 365). Ersetzt Chatwoot.
 * Version:           1.1.1
 * Requires at least: 6.6
 * Tested up to:      7.1
 * Requires PHP:      7.4
 * Author:            greylo.de
 * Author URI:        https://greylo.de/
 * License:           GPL-3.0-or-later
 * Text Domain:       sgnl-chat
 * Update URI:        https://github.com/nicigrv/sgnl-wp-chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SGNL_CHAT_VERSION', '1.1.1' );
define( 'SGNL_CHAT_FILE', __FILE__ );
define( 'SGNL_CHAT_DIR', plugin_dir_path( __FILE__ ) );
define( 'SGNL_CHAT_URL', plugin_dir_url( __FILE__ ) );

require SGNL_CHAT_DIR . 'inc/class-github-updater.php';

// Updates direkt aus GitHub (Dashboard → Aktualisierungen).
new SGNL_Chat_GitHub_Updater( array(
	'type'  => 'plugin',
	'repo'  => 'nicigrv/sgnl-wp-chat',
	'slug'  => dirname( plugin_basename( __FILE__ ) ),
	'file'  => plugin_basename( __FILE__ ),
	'asset' => 'sgnl-chat.zip',
	'name'  => 'SG Neptun Chat',
) );

require SGNL_CHAT_DIR . 'inc/settings.php';
require SGNL_CHAT_DIR . 'inc/db.php';
require SGNL_CHAT_DIR . 'inc/index.php';
require SGNL_CHAT_DIR . 'inc/ai.php';
require SGNL_CHAT_DIR . 'inc/mail.php';
require SGNL_CHAT_DIR . 'inc/conversations.php';
require SGNL_CHAT_DIR . 'inc/rest.php';
require SGNL_CHAT_DIR . 'inc/widget.php';
require SGNL_CHAT_DIR . 'inc/chatwoot.php';
if ( is_admin() ) {
	require SGNL_CHAT_DIR . 'inc/admin.php';
}

/**
 * Version einer Datei für Cache-Busting.
 *
 * @param string $rel Pfad im Plugin.
 * @return string
 */
function sgnl_chat_ver( $rel ) {
	$f = SGNL_CHAT_DIR . $rel;
	return file_exists( $f ) ? (string) filemtime( $f ) : SGNL_CHAT_VERSION;
}

register_activation_hook( __FILE__, function () {
	sgnl_chat_install();
	sgnl_chat_caps();
	if ( ! wp_next_scheduled( 'sgnl_chat_daily' ) ) {
		wp_schedule_event( time() + 300, 'daily', 'sgnl_chat_daily' );
	}
	// Inhalte beim nächsten Aufruf im Hintergrund indexieren
	update_option( 'sgnl_chat_index_pending', 1, false );
} );

register_deactivation_hook( __FILE__, function () {
	wp_clear_scheduled_hook( 'sgnl_chat_daily' );
	wp_clear_scheduled_hook( 'sgnl_chat_index_batch' );
} );

// Nach Updates: Tabellen und Rechte aktuell halten
add_action( 'plugins_loaded', function () {
	if ( get_option( 'sgnl_chat_db_version' ) !== SGNL_CHAT_VERSION ) {
		sgnl_chat_migrate_texts();
		sgnl_chat_install();
		sgnl_chat_caps();
		if ( ! wp_next_scheduled( 'sgnl_chat_daily' ) ) {
			wp_schedule_event( time() + 300, 'daily', 'sgnl_chat_daily' );
		}
	}
} );

/** Rechte: Admins + Redakteure antworten; zusätzlich Rolle „Chat-Team“. */
function sgnl_chat_caps() {
	foreach ( array( 'administrator', 'editor' ) as $r ) {
		$role = get_role( $r );
		if ( $role ) {
			$role->add_cap( 'sgnl_chat_answer' );
		}
	}
	$admin = get_role( 'administrator' );
	if ( $admin ) {
		$admin->add_cap( 'sgnl_chat_manage' );
	}
	if ( ! get_role( 'sgnl_chat_team' ) ) {
		add_role( 'sgnl_chat_team', __( 'Chat-Team', 'sgnl-chat' ), array( 'read' => true, 'sgnl_chat_answer' => true ) );
	}
}
