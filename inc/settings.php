<?php
/**
 * Einstellungen (Option "sgnl_chat").
 *
 * Geheimnisse können statt in der Datenbank auch in der wp-config.php stehen:
 *   define( 'SGNL_CHAT_ANTHROPIC_KEY', '…' );
 *   define( 'SGNL_CHAT_GRAPH_SECRET', '…' );
 *
 * @package sgnl-chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Standardwerte.
 *
 * @return array
 */
function sgnl_chat_defaults() {
	return array(
		'enabled'        => 1,
		'title'          => 'Frag Neptun',
		'bot_name'       => 'Neptun',
		'greeting'       => "Hallo, ich bin Neptun! 🔱 Der digitale Assistent der SG Neptun Lampertheim. Ich kenne alle Inhalte unserer Website – frag mich z. B. nach Trainingszeiten, Schwimmkursen, Terminen oder Ansprechpartnern.\n\nWenn ich nicht weiterhelfen kann, gebe ich deine Frage an unser Team weiter.",
		'reply_time'     => 'Unser Team antwortet in der Regel innerhalb von 1–2 Tagen – per E-Mail und hier im Chat.',
		'api_key'        => '',
		'model'          => 'claude-haiku-5-5',
		'graph_tenant'   => '',
		'graph_client'   => '',
		'graph_secret'   => '',
		'graph_sender'   => 'no-reply@sgnl.de',
		'notify'         => '',
		'reply_to'       => '',
		'privacy_url'    => '',
		'retention_days' => 180,
		'rate_limit'     => 30,
		'position'       => 'right',
		'extra'          => '',
	);
}

/**
 * Einstellungen lesen.
 *
 * @param string|null $key Einzelner Wert.
 * @return mixed
 */
function sgnl_chat_opt( $key = null ) {
	$o = wp_parse_args( (array) get_option( 'sgnl_chat', array() ), sgnl_chat_defaults() );
	if ( defined( 'SGNL_CHAT_ANTHROPIC_KEY' ) && SGNL_CHAT_ANTHROPIC_KEY ) {
		$o['api_key'] = SGNL_CHAT_ANTHROPIC_KEY;
	}
	if ( defined( 'SGNL_CHAT_GRAPH_SECRET' ) && SGNL_CHAT_GRAPH_SECRET ) {
		$o['graph_secret'] = SGNL_CHAT_GRAPH_SECRET;
	}
	if ( '' === $o['privacy_url'] ) {
		$o['privacy_url'] = (string) get_privacy_policy_url();
	}
	return null === $key ? $o : ( $o[ $key ] ?? null );
}

/**
 * Name des Assistenten.
 *
 * @return string
 */
function sgnl_chat_bot_name() {
	$n = trim( (string) sgnl_chat_opt( 'bot_name' ) );
	return '' !== $n ? $n : 'Neptun';
}

/**
 * Gespeicherte alte Standardtexte (vor 1.1.0) auf die neuen mit Neptun umstellen.
 */
function sgnl_chat_migrate_texts() {
	$o = get_option( 'sgnl_chat' );
	if ( ! is_array( $o ) ) {
		return;
	}
	$changed = false;
	if ( isset( $o['title'] ) && 'Fragen an die SG Neptun' === $o['title'] ) {
		$o['title'] = 'Frag Neptun';
		$changed    = true;
	}
	if ( isset( $o['greeting'] ) && 0 === strpos( str_replace( "\r", '', $o['greeting'] ), 'Hallo! 👋 Ich bin der digitale Assistent der SG Neptun Lampertheim.' ) ) {
		$o['greeting'] = sgnl_chat_defaults()['greeting'];
		$changed       = true;
	}
	// Ab 1.1.1 sitzt der Chat unten rechts (einmalig umstellen)
	if ( ! get_option( 'sgnl_chat_pos_moved' ) ) {
		if ( isset( $o['position'] ) && 'left' === $o['position'] ) {
			$o['position'] = 'right';
			$changed       = true;
		}
		update_option( 'sgnl_chat_pos_moved', 1, false );
	}
	if ( $changed ) {
		update_option( 'sgnl_chat', $o );
	}
}

/**
 * E-Mail-Adressen für Benachrichtigungen.
 *
 * @return string[]
 */
function sgnl_chat_notify_list() {
	$list = array_filter( array_map( 'trim', preg_split( '/[\s,;]+/', (string) sgnl_chat_opt( 'notify' ) ) ), 'is_email' );
	return $list ? array_values( $list ) : array( get_option( 'admin_email' ) );
}
