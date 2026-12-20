<?php
/**
 * Chatfenster auf der Website (unten links).
 *
 * Kein externer Dienst wird geladen: Das Fenster ist Teil der Website. Erst wenn
 * jemand den Chat mit E-Mail-Adresse und Einwilligung startet, werden Daten
 * gespeichert bzw. Fragen an den KI-Assistenten geschickt.
 *
 * @package sgnl-chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_enqueue_scripts', function () {
	if ( ! sgnl_chat_opt( 'enabled' ) || is_admin() || is_feed() || is_embed() || ! apply_filters( 'sgnl_chat_show', true ) ) {
		return;
	}
	$o = sgnl_chat_opt();
	wp_enqueue_style( 'sgnl-chat', SGNL_CHAT_URL . 'assets/widget.css', array(), sgnl_chat_ver( 'assets/widget.css' ) );
	wp_enqueue_script( 'sgnl-chat', SGNL_CHAT_URL . 'assets/widget.js', array(), sgnl_chat_ver( 'assets/widget.js' ), array(
		'in_footer' => true,
		'strategy'  => 'defer',
	) );
	wp_localize_script( 'sgnl-chat', 'sgnlChat', array(
		'api'       => esc_url_raw( rest_url( 'sgnl-chat/v1/' ) ),
		'title'     => $o['title'],
		'greeting'  => $o['greeting'],
		'replyTime' => $o['reply_time'],
		'privacy'   => $o['privacy_url'],
		'position'  => 'right' === $o['position'] ? 'right' : 'left',
		'ai'        => sgnl_chat_ai_ready() ? 1 : 0,
		'logo'      => sgnl_chat_logo_url(),
	) );
} );

/**
 * Logo für den Kopf des Chatfensters.
 *
 * @return string
 */
function sgnl_chat_logo_url() {
	$icon = get_site_icon_url( 96 ); // Vereinssiegel
	if ( $icon ) {
		return $icon;
	}
	$id  = (int) get_theme_mod( 'custom_logo' );
	$src = $id ? wp_get_attachment_image_src( $id, 'thumbnail' ) : false;
	return $src ? $src[0] : '';
}
