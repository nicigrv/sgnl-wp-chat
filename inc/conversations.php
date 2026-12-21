<?php
/**
 * Gespräche und Nachrichten.
 *
 * Status eines Gesprächs:
 * - bot      Der Assistent antwortet.
 * - waiting  An das Team übergeben, noch keine Antwort.
 * - open     Das Team hat geantwortet, Gespräch läuft.
 * - closed   Erledigt (schreibt der Besucher wieder, antwortet erst einmal der Assistent).
 *
 * @package sgnl-chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Status-Bezeichnungen.
 *
 * @return string[]
 */
function sgnl_chat_statuses() {
	return array(
		'waiting' => __( 'Wartet auf Antwort', 'sgnl-chat' ),
		'open'    => __( 'Offen', 'sgnl-chat' ),
		'bot'     => __( 'Nur', 'sgnl-chat' ) . ' ' . sgnl_chat_bot_name(),
		'closed'  => __( 'Erledigt', 'sgnl-chat' ),
	);
}

/**
 * Gespräch anlegen.
 *
 * @param string $name  Name.
 * @param string $email E-Mail.
 * @param string $page  Seite, auf der der Chat begonnen wurde.
 * @return array
 */
function sgnl_chat_conv_create( $name, $email, $page = '' ) {
	global $wpdb;
	$now = current_time( 'mysql', true );
	$wpdb->insert( sgnl_chat_table( 'conv' ), array(
		'token'   => wp_generate_password( 40, false, false ),
		'name'    => mb_substr( sanitize_text_field( $name ), 0, 120 ),
		'email'   => mb_substr( sanitize_email( $email ), 0, 190 ),
		'status'  => 'bot',
		'page'    => mb_substr( esc_url_raw( $page ), 0, 255 ),
		'ip_hash' => sgnl_chat_ip_hash(),
		'created' => $now,
		'updated' => $now,
	) );
	return sgnl_chat_conv_get( (int) $wpdb->insert_id );
}

/**
 * Gespräch per ID.
 *
 * @param int $id ID.
 * @return array|null
 */
function sgnl_chat_conv_get( $id ) {
	global $wpdb;
	$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . sgnl_chat_table( 'conv' ) . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore
	return $r ? $r : null;
}

/**
 * Gespräch per Schlüssel (Besucher).
 *
 * @param string $token Schlüssel.
 * @return array|null
 */
function sgnl_chat_conv_by_token( $token ) {
	global $wpdb;
	$token = preg_replace( '/[^A-Za-z0-9]/', '', (string) $token );
	if ( 40 !== strlen( $token ) ) {
		return null;
	}
	$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . sgnl_chat_table( 'conv' ) . ' WHERE token = %s', $token ), ARRAY_A ); // phpcs:ignore
	return $r && hash_equals( $r['token'], $token ) ? $r : null;
}

/**
 * Gespräch ändern.
 *
 * @param int   $id     ID.
 * @param array $fields Felder.
 */
function sgnl_chat_conv_update( $id, array $fields ) {
	global $wpdb;
	$wpdb->update( sgnl_chat_table( 'conv' ), $fields, array( 'id' => (int) $id ) );
}

/**
 * Gespräch samt Nachrichten löschen.
 *
 * @param int $id ID.
 */
function sgnl_chat_delete_conv( $id ) {
	global $wpdb;
	$wpdb->delete( sgnl_chat_table( 'msg' ), array( 'conv_id' => (int) $id ) );
	$wpdb->delete( sgnl_chat_table( 'conv' ), array( 'id' => (int) $id ) );
}

/**
 * Nachricht speichern.
 *
 * @param int    $conv_id Gespräch.
 * @param string $sender  visitor|bot|agent|system.
 * @param string $body    Text (Markdown).
 * @param array  $meta    Zusatzdaten (Quellen, Übergabe …).
 * @param int    $user_id Teammitglied.
 * @return int ID.
 */
function sgnl_chat_msg_add( $conv_id, $sender, $body, array $meta = array(), $user_id = 0 ) {
	global $wpdb;
	$now = current_time( 'mysql', true );
	$wpdb->insert( sgnl_chat_table( 'msg' ), array(
		'conv_id' => (int) $conv_id,
		'sender'  => $sender,
		'user_id' => (int) $user_id,
		'body'    => (string) $body,
		'meta'    => $meta ? wp_json_encode( $meta ) : null,
		'created' => $now,
	) );
	$id = (int) $wpdb->insert_id;
	sgnl_chat_conv_update( $conv_id, array( 'updated' => $now ) );
	return $id;
}

/**
 * Nachrichten eines Gesprächs.
 *
 * @param int $conv_id Gespräch.
 * @param int $after   Nur neuere als diese ID.
 * @return array[]
 */
function sgnl_chat_msgs( $conv_id, $after = 0 ) {
	global $wpdb;
	return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . sgnl_chat_table( 'msg' ) . ' WHERE conv_id = %d AND id > %d ORDER BY id ASC', $conv_id, $after ), ARRAY_A ); // phpcs:ignore
}

/**
 * Name eines Teammitglieds für den Chat (Vorname).
 *
 * @param int $user_id Nutzer.
 * @return string
 */
function sgnl_chat_agent_name( $user_id ) {
	$u = get_userdata( $user_id );
	if ( ! $u ) {
		return __( 'Team', 'sgnl-chat' );
	}
	return $u->first_name ? $u->first_name : $u->display_name;
}

/**
 * Nachricht für das Chatfenster.
 *
 * @param array $m Nachricht.
 * @return array
 */
function sgnl_chat_msg_public( array $m ) {
	$meta = $m['meta'] ? (array) json_decode( $m['meta'], true ) : array();
	return array(
		'id'      => (int) $m['id'],
		'from'    => $m['sender'],
		'name'    => 'agent' === $m['sender'] ? sgnl_chat_agent_name( (int) $m['user_id'] ) : '',
		'text'    => $m['body'],
		'time'    => strtotime( $m['created'] . ' UTC' ),
		'sources' => $meta['sources'] ?? array(),
		'handoff' => ! empty( $meta['handoff'] ),
	);
}

/**
 * Verlauf als [ [sender, text], … ] für den Assistenten.
 *
 * @param int $conv_id Gespräch.
 * @return array
 */
function sgnl_chat_history( $conv_id ) {
	return array_map( function ( $m ) {
		return array( $m['sender'], $m['body'] );
	}, sgnl_chat_msgs( $conv_id ) );
}

/**
 * Gekürzter Hash der IP-Adresse (für die Begrenzung von Anfragen).
 *
 * @return string
 */
function sgnl_chat_ip_hash() {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : ''; // phpcs:ignore
	return hash( 'sha256', $ip . wp_salt( 'nonce' ) );
}

/**
 * Anfragen begrenzen (pro Stunde).
 *
 * @param string $what  Art.
 * @param int    $limit Höchstzahl.
 * @return bool true = erlaubt.
 */
function sgnl_chat_rate_ok( $what, $limit ) {
	$key = 'sgnl_chat_rl_' . $what . '_' . substr( sgnl_chat_ip_hash(), 0, 20 );
	$n   = (int) get_transient( $key );
	if ( $n >= $limit ) {
		return false;
	}
	set_transient( $key, $n + 1, HOUR_IN_SECONDS );
	return true;
}

/**
 * Nachricht des Besuchers verarbeiten.
 *
 * @param array  $conv Gespräch.
 * @param string $text Text.
 * @return array Neue Nachrichten (öffentliches Format) nach der des Besuchers.
 */
function sgnl_chat_visitor_message( array $conv, $text ) {
	$text = trim( mb_substr( sanitize_textarea_field( $text ), 0, 2000 ) );
	$vid  = sgnl_chat_msg_add( $conv['id'], 'visitor', $text );

	// Team ist dran: Nachricht ins Dashboard, Team ggf. benachrichtigen
	if ( in_array( $conv['status'], array( 'waiting', 'open' ), true ) ) {
		sgnl_chat_conv_update( $conv['id'], array( 'team_unread' => 1 ) );
		sgnl_chat_notify_team( sgnl_chat_conv_get( $conv['id'] ), 'message', $text );
		return array_map( 'sgnl_chat_msg_public', sgnl_chat_msgs( $conv['id'], $vid ) );
	}
	if ( 'closed' === $conv['status'] ) {
		sgnl_chat_conv_update( $conv['id'], array( 'status' => 'bot' ) );
	}

	$history = sgnl_chat_history( $conv['id'] );
	array_pop( $history ); // die gerade gespeicherte Frage
	$ans = sgnl_chat_ai_answer( $history, $text );
	if ( is_wp_error( $ans ) ) {
		// Assistent nicht verfügbar → direkt ans Team
		sgnl_chat_handoff( sgnl_chat_conv_get( $conv['id'] ), 'ai_error' );
	} else {
		sgnl_chat_msg_add( $conv['id'], 'bot', $ans['text'], array_filter( array(
			'sources' => $ans['sources'],
			'handoff' => $ans['handoff'],
		) ) );
	}
	return array_map( 'sgnl_chat_msg_public', sgnl_chat_msgs( $conv['id'], $vid ) );
}

/**
 * Gespräch ans Team übergeben.
 *
 * @param array  $conv   Gespräch.
 * @param string $reason visitor|ai_error.
 */
function sgnl_chat_handoff( array $conv, $reason = 'visitor' ) {
	if ( in_array( $conv['status'], array( 'waiting', 'open' ), true ) ) {
		return;
	}
	sgnl_chat_conv_update( $conv['id'], array(
		'status'      => 'waiting',
		'team_unread' => 1,
		'handoff_at'  => current_time( 'mysql', true ),
	) );
	$first = 'ai_error' === $reason
		? __( 'Der digitale Assistent ist gerade nicht erreichbar – deine Frage ist deshalb direkt an unser Team gegangen.', 'sgnl-chat' )
		: __( 'Deine Frage ist an unser Team weitergeleitet.', 'sgnl-chat' );
	/* translators: %s: E-Mail-Adresse */
	$mail = sprintf( __( 'Die Antwort bekommst du hier im Chat und per E-Mail an %s.', 'sgnl-chat' ), $conv['email'] );
	sgnl_chat_msg_add( $conv['id'], 'system', $first . ' ' . $mail . ' ' . sgnl_chat_opt( 'reply_time' ) );
	$conv = sgnl_chat_conv_get( $conv['id'] );
	sgnl_chat_notify_team( $conv, 'handoff' );
	// Bestätigung an den Besucher
	$inner = '<p>Hallo' . ( $conv['name'] ? ' ' . esc_html( $conv['name'] ) : '' ) . ',</p>'
		. '<p>danke für deine Nachricht! Deine Frage ist bei unserem Team angekommen. ' . esc_html( sgnl_chat_opt( 'reply_time' ) ) . '</p>'
		. sgnl_chat_mail_transcript( $conv, 6 );
	sgnl_chat_mail( $conv['email'], __( 'Deine Frage an die SG Neptun', 'sgnl-chat' ), sgnl_chat_mail_tpl( __( 'Deine Frage ist angekommen', 'sgnl-chat' ), $inner, __( 'Zum Chat', 'sgnl-chat' ), sgnl_chat_visitor_url( $conv ) ), sgnl_chat_reply_to() );
}

/**
 * Antwort aus dem Team.
 *
 * @param array  $conv    Gespräch.
 * @param int    $user_id Teammitglied.
 * @param string $text    Text.
 * @param bool   $mail    Auch per E-Mail senden.
 * @return int Nachrichten-ID.
 */
function sgnl_chat_agent_reply( array $conv, $user_id, $text, $mail = true ) {
	$text = trim( mb_substr( sanitize_textarea_field( $text ), 0, 5000 ) );
	$id   = sgnl_chat_msg_add( $conv['id'], 'agent', $text, array(), $user_id );
	sgnl_chat_conv_update( $conv['id'], array(
		'status'      => 'open',
		'team_unread' => 0,
		'assigned'    => (int) $user_id,
	) );
	if ( $mail ) {
		$name  = sgnl_chat_agent_name( $user_id );
		$inner = '<p>Hallo' . ( $conv['name'] ? ' ' . esc_html( $conv['name'] ) : '' ) . ',</p>'
			/* translators: %s: Vorname */
			. '<p>' . esc_html( sprintf( __( '%s aus dem Team der SG Neptun hat dir geantwortet:', 'sgnl-chat' ), $name ) ) . '</p>'
			. '<div style="background:#EEF5FA;border-radius:12px;padding:14px 16px;margin:12px 0">' . sgnl_chat_md_html( $text ) . '</div>'
			. '<p style="color:#5B6B83;font-size:14px">Du kannst direkt im Chat weiterschreiben oder einfach auf diese E-Mail antworten.</p>';
		$res = sgnl_chat_mail( $conv['email'], __( 'Antwort von der SG Neptun', 'sgnl-chat' ), sgnl_chat_mail_tpl( __( 'Wir haben dir geantwortet', 'sgnl-chat' ), $inner, __( 'Im Chat weiterschreiben', 'sgnl-chat' ), sgnl_chat_visitor_url( $conv ) ), sgnl_chat_reply_to() );
		if ( is_wp_error( $res ) ) {
			sgnl_chat_msg_add( $conv['id'], 'note', 'E-Mail an ' . $conv['email'] . ' konnte nicht gesendet werden: ' . $res->get_error_message() );
		}
	}
	return $id;
}

/**
 * Antwortadresse für Mails an Besucher.
 *
 * @return string
 */
function sgnl_chat_reply_to() {
	$r = trim( (string) sgnl_chat_opt( 'reply_to' ) );
	if ( is_email( $r ) ) {
		return $r;
	}
	$n = sgnl_chat_notify_list();
	return $n[0] ?? '';
}

/**
 * Link, mit dem der Besucher sein Gespräch wieder öffnet.
 *
 * @param array $conv Gespräch.
 * @return string
 */
function sgnl_chat_visitor_url( array $conv ) {
	return add_query_arg( 'sgnl-chat', $conv['token'], home_url( '/' ) );
}

/**
 * Link ins Dashboard.
 *
 * @param array $conv Gespräch.
 * @return string
 */
function sgnl_chat_admin_url( array $conv ) {
	return admin_url( 'admin.php?page=sgnl-chat&c=' . (int) $conv['id'] );
}

/**
 * Verlauf für E-Mails.
 *
 * @param array $conv  Gespräch.
 * @param int   $limit Letzte n Nachrichten.
 * @return string
 */
function sgnl_chat_mail_transcript( array $conv, $limit = 12 ) {
	$rows = array_slice( array_filter( sgnl_chat_msgs( $conv['id'] ), function ( $m ) {
		return in_array( $m['sender'], array( 'visitor', 'bot', 'agent' ), true );
	} ), -$limit );
	if ( ! $rows ) {
		return '';
	}
	$h = '<div style="border-top:1px solid #DCE6F0;margin-top:18px;padding-top:12px;font-size:14px">';
	foreach ( $rows as $m ) {
		$who = 'visitor' === $m['sender'] ? ( $conv['name'] ? $conv['name'] : 'Besucher' ) : ( 'bot' === $m['sender'] ? sgnl_chat_bot_name() : sgnl_chat_agent_name( (int) $m['user_id'] ) . ' (Team)' );
		$h  .= '<p style="margin:0 0 10px"><strong style="color:#0B2A5B">' . esc_html( $who ) . ':</strong><br>' . sgnl_chat_md_html( $m['body'] ) . '</p>';
	}
	return $h . '</div>';
}

/**
 * Team benachrichtigen.
 *
 * @param array  $conv Gespräch.
 * @param string $type handoff|message.
 * @param string $text Neue Nachricht.
 */
function sgnl_chat_notify_team( array $conv, $type, $text = '' ) {
	// Bei weiteren Nachrichten höchstens alle 20 Minuten eine Mail pro Gespräch
	if ( 'message' === $type ) {
		$key = 'sgnl_chat_n_' . $conv['id'];
		if ( get_transient( $key ) ) {
			return;
		}
		set_transient( $key, 1, 20 * MINUTE_IN_SECONDS );
	}
	$who   = $conv['name'] ? $conv['name'] . ' <' . $conv['email'] . '>' : $conv['email'];
	$head  = 'handoff' === $type ? __( 'Neue Chat-Anfrage', 'sgnl-chat' ) : __( 'Neue Nachricht im Chat', 'sgnl-chat' );
	$inner = '<p><strong>' . esc_html( $who ) . '</strong>' . ( $conv['page'] ? '<br><span style="color:#5B6B83;font-size:13px">Seite: ' . esc_html( $conv['page'] ) . '</span>' : '' ) . '</p>'
		. sgnl_chat_mail_transcript( $conv, 'handoff' === $type ? 12 : 4 )
		. '<p style="color:#5B6B83;font-size:13px">Antworten bitte im Dashboard – die Antwort geht dann per E-Mail und im Chat an ' . esc_html( $conv['email'] ) . '.</p>';
	sgnl_chat_mail( sgnl_chat_notify_list(), $head . ': ' . ( $conv['name'] ? $conv['name'] : $conv['email'] ), sgnl_chat_mail_tpl( $head, $inner, __( 'Im Dashboard antworten', 'sgnl-chat' ), sgnl_chat_admin_url( $conv ) ), $conv['email'] );
}

/**
 * Kleines, sicheres Markdown → HTML (fett, kursiv, Links, Listen, Absätze).
 *
 * @param string $text Text.
 * @return string
 */
function sgnl_chat_md_html( $text ) {
	$t = esc_html( (string) $text );
	$t = preg_replace_callback( '/\[([^\]\n]{1,200})\]\((https?:\/\/[^\s)]+|\/[^\s)]*)\)/', function ( $m ) {
		$u = html_entity_decode( $m[2], ENT_QUOTES, 'UTF-8' );
		if ( 0 === strpos( $u, '/' ) ) {
			$u = home_url( $u );
		}
		return '<a href="' . esc_url( $u ) . '" style="color:#1F44B8">' . $m[1] . '</a>';
	}, $t );
	$t = preg_replace( '/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $t );
	$t = preg_replace( '/(?<![*\w])\*(?!\s)(.+?)(?<!\s)\*(?![*\w])/s', '<em>$1</em>', $t );
	$lines = explode( "\n", $t );
	$out   = '';
	$list  = false;
	foreach ( $lines as $l ) {
		if ( preg_match( '/^\s*(?:[-•*]|\d+\.)\s+(.*)$/', $l, $m ) ) {
			if ( ! $list ) {
				$out .= '<ul style="margin:6px 0;padding-left:20px">';
				$list = true;
			}
			$out .= '<li>' . $m[1] . '</li>';
			continue;
		}
		if ( $list ) {
			$out .= '</ul>';
			$list = false;
		}
		$out .= '' === trim( $l ) ? '<br>' : $l . '<br>';
	}
	if ( $list ) {
		$out .= '</ul>';
	}
	return preg_replace( '/(<br>)+$/', '', $out );
}
