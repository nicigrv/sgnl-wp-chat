<?php
/**
 * E-Mail-Versand: Ist im Plugin SG Neptun Funktionen (ab 1.21.0) der zentrale Versand eingerichtet
 * (Einstellungen → E-Mail-Versand), geht alles darüber. Sonst wie bisher:
 * Microsoft 365 (Graph, App mit Client-Secret wie beim Anmeldeportal).
 * Ist Microsoft 365 nicht eingerichtet, geht die Mail über den normalen
 * WordPress-Versand (wp_mail).
 *
 * In der App-Registrierung nötig: Anwendungsberechtigung „Mail.Send“ (Microsoft Graph)
 * mit Administratorzustimmung.
 *
 * @package sgnl-chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ist der zentrale Versand (sgnl-core) eingerichtet?
 *
 * @return bool
 */
function sgnl_chat_mail_central() {
	return function_exists( 'sgnl_mail_ready' ) && sgnl_mail_ready();
}

/**
 * Ist Microsoft 365 im Chat selbst eingerichtet?
 *
 * @return bool
 */
function sgnl_chat_graph_ready() {
	$o = sgnl_chat_opt();
	return '' !== $o['graph_tenant'] && '' !== $o['graph_client'] && '' !== $o['graph_secret'] && is_email( $o['graph_sender'] );
}

/**
 * Zugriffstoken für Microsoft Graph (1 Stunde zwischengespeichert).
 *
 * @return string|WP_Error
 */
function sgnl_chat_graph_token() {
	$o   = sgnl_chat_opt();
	$key = 'sgnl_chat_graph_' . md5( $o['graph_tenant'] . $o['graph_client'] . $o['graph_secret'] );
	$tok = get_transient( $key );
	if ( $tok ) {
		return $tok;
	}
	$res = wp_remote_post( 'https://login.microsoftonline.com/' . rawurlencode( $o['graph_tenant'] ) . '/oauth2/v2.0/token', array(
		'timeout' => 20,
		'body'    => array(
			'client_id'     => $o['graph_client'],
			'client_secret' => $o['graph_secret'],
			'scope'         => 'https://graph.microsoft.com/.default',
			'grant_type'    => 'client_credentials',
		),
	) );
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	$d = json_decode( (string) wp_remote_retrieve_body( $res ), true );
	if ( empty( $d['access_token'] ) ) {
		return new WP_Error( 'sgnl_chat_graph', 'Anmeldung bei Microsoft 365 fehlgeschlagen: ' . ( $d['error_description'] ?? ( 'HTTP ' . wp_remote_retrieve_response_code( $res ) ) ) );
	}
	set_transient( $key, $d['access_token'], max( 60, (int) ( $d['expires_in'] ?? 3600 ) - 120 ) );
	return $d['access_token'];
}

/**
 * E-Mail senden.
 *
 * @param string|string[] $to       Empfänger.
 * @param string          $subject  Betreff.
 * @param string          $html     Inhalt (HTML).
 * @param string          $reply_to Antwortadresse.
 * @return true|WP_Error
 */
function sgnl_chat_mail( $to, $subject, $html, $reply_to = '' ) {
	$to = array_values( array_filter( (array) $to, 'is_email' ) );
	if ( ! $to ) {
		return new WP_Error( 'sgnl_chat_mail', 'Keine gültige Empfängeradresse.' );
	}
	$pre = apply_filters( 'sgnl_chat_pre_mail', null, $to, $subject, $html, $reply_to );
	if ( null !== $pre ) {
		return $pre;
	}
	if ( sgnl_chat_mail_central() ) {
		delete_option( 'sgnl_chat_mail_error' ); // Störungen meldet der zentrale Versand
	} elseif ( sgnl_chat_graph_ready() ) {
		$tok = sgnl_chat_graph_token();
		if ( ! is_wp_error( $tok ) ) {
			$msg = array(
				'subject'      => $subject,
				'body'         => array( 'contentType' => 'HTML', 'content' => $html ),
				'toRecipients' => array_map( function ( $a ) {
					return array( 'emailAddress' => array( 'address' => $a ) );
				}, $to ),
			);
			if ( is_email( $reply_to ) ) {
				$msg['replyTo'] = array( array( 'emailAddress' => array( 'address' => $reply_to ) ) );
			}
			$res = wp_remote_post( 'https://graph.microsoft.com/v1.0/users/' . rawurlencode( sgnl_chat_opt( 'graph_sender' ) ) . '/sendMail', array(
				'timeout' => 20,
				'headers' => array( 'Authorization' => 'Bearer ' . $tok, 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( array( 'message' => $msg, 'saveToSentItems' => true ) ),
			) );
			if ( ! is_wp_error( $res ) && 202 === (int) wp_remote_retrieve_response_code( $res ) ) {
				delete_option( 'sgnl_chat_mail_error' );
				return true;
			}
			$err = is_wp_error( $res ) ? $res->get_error_message() : 'HTTP ' . wp_remote_retrieve_response_code( $res ) . ' ' . mb_substr( (string) wp_remote_retrieve_body( $res ), 0, 200 );
		} else {
			$err = $tok->get_error_message();
		}
		update_option( 'sgnl_chat_mail_error', array( 'time' => time(), 'msg' => $err ), false );
		// weiter mit wp_mail als Rückfallebene
	}
	$headers = array( 'Content-Type: text/html; charset=UTF-8' );
	if ( is_email( $reply_to ) ) {
		$headers[] = 'Reply-To: ' . $reply_to;
	}
	return wp_mail( $to, $subject, $html, $headers ) ? true : new WP_Error( 'sgnl_chat_mail', 'E-Mail konnte nicht gesendet werden.' );
}

/**
 * Einfache Mail-Vorlage im Vereinsdesign.
 *
 * @param string $heading Überschrift.
 * @param string $inner   Inhalt (HTML).
 * @param string $button  Knopftext.
 * @param string $url     Knopf-Adresse.
 * @return string
 */
function sgnl_chat_mail_tpl( $heading, $inner, $button = '', $url = '' ) {
	$btn = $button && $url ? '<p style="margin:24px 0 8px"><a href="' . esc_url( $url ) . '" style="display:inline-block;background:#1F44B8;color:#fff;text-decoration:none;font-weight:600;padding:12px 22px;border-radius:999px">' . esc_html( $button ) . '</a></p>' : '';
	return '<!doctype html><html lang="de"><body style="margin:0;background:#EEF5FA;font-family:Segoe UI,Arial,sans-serif;color:#2F3D55">'
		. '<div style="max-width:560px;margin:0 auto;padding:24px 16px">'
		. '<div style="background:#0B2A5B;color:#fff;border-radius:16px 16px 0 0;padding:18px 24px;font-weight:700;letter-spacing:.06em">SG NEPTUN LAMPERTHEIM</div>'
		. '<div style="background:#fff;border-radius:0 0 16px 16px;padding:24px;border:1px solid #DCE6F0;border-top:0">'
		. '<h1 style="font-size:20px;color:#0B2A5B;margin:0 0 14px">' . esc_html( $heading ) . '</h1>' . $inner . $btn . '</div>'
		. '<p style="font-size:12px;color:#5B6B83;text-align:center;margin:16px 0 0">SG Neptun Lampertheim e.V. · <a href="' . esc_url( home_url( '/' ) ) . '" style="color:#5B6B83">' . esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ) . '</a></p>'
		. '</div></body></html>';
}
