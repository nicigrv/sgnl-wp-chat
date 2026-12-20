<?php
/**
 * Chatwoot ablösen.
 *
 * Solange das alte Plugin (greylo-chatwoot) noch aktiv ist, wird sein Chat auf der
 * Website nicht mehr ausgegeben. Beim ersten Aufruf des Dashboards wird es
 * deaktiviert; danach kann es unter Plugins gelöscht werden.
 *
 * @package sgnl-chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Datei des alten Chatwoot-Plugins (falls aktiv).
 *
 * @return string
 */
function sgnl_chat_chatwoot_plugin() {
	foreach ( (array) get_option( 'active_plugins', array() ) as $p ) {
		if ( false !== stripos( $p, 'chatwoot' ) ) {
			return $p;
		}
	}
	return '';
}

// Website: Chatwoot nicht mehr ausgeben (vor sgnl-core, das ihn sonst hinter der Zustimmung neu einhängt)
add_action( 'wp', function () {
	if ( ! sgnl_chat_opt( 'enabled' ) || is_admin() ) {
		return;
	}
	if ( function_exists( 'greylo_cw_render_widget' ) ) {
		remove_action( 'wp_footer', 'greylo_cw_render_widget', 100 );
	}
}, 5 );

// Dashboard: altes Plugin einmalig deaktivieren
add_action( 'admin_init', function () {
	if ( ! sgnl_chat_opt( 'enabled' ) || ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	$p = sgnl_chat_chatwoot_plugin();
	if ( ! $p ) {
		return;
	}
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	deactivate_plugins( $p, true );
	update_option( 'sgnl_chat_chatwoot_off', $p, false );
} );

add_action( 'admin_notices', function () {
	$p = get_option( 'sgnl_chat_chatwoot_off' );
	if ( ! $p || ! current_user_can( 'delete_plugins' ) ) {
		return;
	}
	if ( ! file_exists( WP_PLUGIN_DIR . '/' . $p ) ) {
		delete_option( 'sgnl_chat_chatwoot_off' );
		return;
	}
	echo '<div class="notice notice-info"><p><strong>SG Neptun Chat:</strong> ' . esc_html__( 'Das alte Chatwoot-Plugin wurde deaktiviert – der neue Chat ersetzt es. Du kannst es unter Plugins löschen.', 'sgnl-chat' ) . ' <a href="' . esc_url( admin_url( 'plugins.php?plugin_status=inactive' ) ) . '">' . esc_html__( 'Zu den Plugins', 'sgnl-chat' ) . '</a></p></div>';
} );
