<?php
/**
 * REST-Schnittstelle.
 *
 * Öffentlich (Chatfenster, ohne Anmeldung – Zugriff nur mit dem geheimen Gesprächsschlüssel):
 *   POST /sgnl-chat/v1/start     Gespräch beginnen (Name, E-Mail, Einwilligung)
 *   POST /sgnl-chat/v1/message   Nachricht senden (Antwort des Assistenten kommt direkt zurück)
 *   POST /sgnl-chat/v1/handoff   ans Team übergeben
 *   GET  /sgnl-chat/v1/poll      neue Nachrichten abholen
 *   POST /sgnl-chat/v1/forget    eigenes Gespräch löschen
 * Team (Recht sgnl_chat_answer):
 *   GET  /sgnl-chat/v1/admin/list, GET /admin/conv/<id>, POST /admin/conv/<id>/reply|note|status, DELETE /admin/conv/<id>
 *
 * @package sgnl-chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Antwort ohne Zwischenspeicherung.
 *
 * @param mixed $data   Daten.
 * @param int   $status HTTP-Status.
 * @return WP_REST_Response
 */
function sgnl_chat_resp( $data, $status = 200 ) {
	$r = new WP_REST_Response( $data, $status );
	$r->header( 'Cache-Control', 'no-store, private' );
	return $r;
}

/**
 * Fehler für das Chatfenster.
 *
 * @param string $msg    Text.
 * @param int    $status HTTP-Status.
 * @return WP_REST_Response
 */
function sgnl_chat_err( $msg, $status = 400 ) {
	return sgnl_chat_resp( array( 'error' => $msg ), $status );
}

/**
 * Nachrichten für den Besucher (ohne interne Notizen).
 *
 * @param array $conv  Gespräch.
 * @param int   $after Ab ID.
 * @return array
 */
function sgnl_chat_public_msgs( array $conv, $after = 0 ) {
	return array_values( array_map( 'sgnl_chat_msg_public', array_filter( sgnl_chat_msgs( $conv['id'], $after ), function ( $m ) {
		return 'note' !== $m['sender'];
	} ) ) );
}

/**
 * Gesprächsdaten für den Besucher.
 *
 * @param array $conv Gespräch.
 * @return array
 */
function sgnl_chat_public_conv( array $conv ) {
	return array(
		'status' => $conv['status'],
		'name'   => $conv['name'],
		'email'  => $conv['email'],
	);
}

add_action( 'rest_api_init', function () {
	$ns = 'sgnl-chat/v1';

	register_rest_route( $ns, '/start', array(
		'methods'             => 'POST',
		'permission_callback' => '__return_true',
		'callback'            => function ( WP_REST_Request $r ) {
			if ( ! sgnl_chat_opt( 'enabled' ) ) {
				return sgnl_chat_err( __( 'Der Chat ist gerade ausgeschaltet.', 'sgnl-chat' ), 403 );
			}
			if ( '' !== trim( (string) $r->get_param( 'website' ) ) ) { // Falle für Spam-Programme
				return sgnl_chat_err( __( 'Ungültige Anfrage.', 'sgnl-chat' ) );
			}
			$email = trim( (string) $r->get_param( 'email' ) );
			if ( ! is_email( $email ) ) {
				return sgnl_chat_err( __( 'Bitte gib eine gültige E-Mail-Adresse an – dorthin schicken wir auch die Antwort des Teams.', 'sgnl-chat' ) );
			}
			if ( ! $r->get_param( 'consent' ) ) {
				return sgnl_chat_err( __( 'Bitte stimme der Datenschutzerklärung zu.', 'sgnl-chat' ) );
			}
			if ( ! sgnl_chat_rate_ok( 'start', 8 ) ) {
				return sgnl_chat_err( __( 'Zu viele neue Chats in kurzer Zeit. Bitte versuche es später noch einmal.', 'sgnl-chat' ), 429 );
			}
			$conv = sgnl_chat_conv_create( (string) $r->get_param( 'name' ), $email, (string) $r->get_param( 'page' ) );
			return sgnl_chat_resp( array(
				'token'    => $conv['token'],
				'conv'     => sgnl_chat_public_conv( $conv ),
				'messages' => array(),
			) );
		},
	) );

	register_rest_route( $ns, '/message', array(
		'methods'             => 'POST',
		'permission_callback' => '__return_true',
		'callback'            => function ( WP_REST_Request $r ) {
			$conv = sgnl_chat_conv_by_token( (string) $r->get_param( 'token' ) );
			if ( ! $conv ) {
				return sgnl_chat_err( __( 'Dieses Gespräch gibt es nicht mehr. Bitte starte einen neuen Chat.', 'sgnl-chat' ), 404 );
			}
			$text = trim( (string) $r->get_param( 'text' ) );
			if ( '' === $text ) {
				return sgnl_chat_err( __( 'Bitte schreib eine Nachricht.', 'sgnl-chat' ) );
			}
			if ( ! sgnl_chat_rate_ok( 'msg', max( 5, (int) sgnl_chat_opt( 'rate_limit' ) ) ) ) {
				return sgnl_chat_err( __( 'Du hast sehr viele Nachrichten geschickt. Bitte warte etwas – oder gib deine Frage ans Team weiter.', 'sgnl-chat' ), 429 );
			}
			$new  = sgnl_chat_visitor_message( $conv, $text );
			$conv = sgnl_chat_conv_get( $conv['id'] );
			return sgnl_chat_resp( array(
				'conv'     => sgnl_chat_public_conv( $conv ),
				'messages' => array_values( array_filter( $new, function ( $m ) {
					return 'note' !== $m['from'];
				} ) ),
			) );
		},
	) );

	register_rest_route( $ns, '/handoff', array(
		'methods'             => 'POST',
		'permission_callback' => '__return_true',
		'callback'            => function ( WP_REST_Request $r ) {
			$conv = sgnl_chat_conv_by_token( (string) $r->get_param( 'token' ) );
			if ( ! $conv ) {
				return sgnl_chat_err( __( 'Dieses Gespräch gibt es nicht mehr. Bitte starte einen neuen Chat.', 'sgnl-chat' ), 404 );
			}
			$after = (int) $r->get_param( 'after' );
			$note  = trim( (string) $r->get_param( 'text' ) );
			if ( '' !== $note ) {
				sgnl_chat_msg_add( $conv['id'], 'visitor', mb_substr( sanitize_textarea_field( $note ), 0, 2000 ) );
			}
			sgnl_chat_handoff( $conv, 'visitor' );
			$conv = sgnl_chat_conv_get( $conv['id'] );
			return sgnl_chat_resp( array(
				'conv'     => sgnl_chat_public_conv( $conv ),
				'messages' => sgnl_chat_public_msgs( $conv, $after ),
			) );
		},
	) );

	register_rest_route( $ns, '/poll', array(
		'methods'             => 'GET',
		'permission_callback' => '__return_true',
		'callback'            => function ( WP_REST_Request $r ) {
			$conv = sgnl_chat_conv_by_token( (string) $r->get_param( 'token' ) );
			if ( ! $conv ) {
				return sgnl_chat_err( 'gone', 404 );
			}
			return sgnl_chat_resp( array(
				'conv'     => sgnl_chat_public_conv( $conv ),
				'messages' => sgnl_chat_public_msgs( $conv, (int) $r->get_param( 'after' ) ),
			) );
		},
	) );

	register_rest_route( $ns, '/forget', array(
		'methods'             => 'POST',
		'permission_callback' => '__return_true',
		'callback'            => function ( WP_REST_Request $r ) {
			$conv = sgnl_chat_conv_by_token( (string) $r->get_param( 'token' ) );
			if ( $conv ) {
				sgnl_chat_delete_conv( (int) $conv['id'] );
			}
			return sgnl_chat_resp( array( 'ok' => true ) );
		},
	) );

	/* ---------- Team ---------- */
	$can = function () {
		return current_user_can( 'sgnl_chat_answer' );
	};

	register_rest_route( $ns, '/admin/list', array(
		'methods'             => 'GET',
		'permission_callback' => $can,
		'callback'            => function ( WP_REST_Request $r ) {
			return sgnl_chat_resp( sgnl_chat_admin_list( (string) $r->get_param( 'status' ), (string) $r->get_param( 'q' ) ) );
		},
	) );

	register_rest_route( $ns, '/admin/conv/(?P<id>\d+)', array(
		array(
			'methods'             => 'GET',
			'permission_callback' => $can,
			'callback'            => function ( WP_REST_Request $r ) {
				$conv = sgnl_chat_conv_get( (int) $r['id'] );
				if ( ! $conv ) {
					return sgnl_chat_err( 'Nicht gefunden.', 404 );
				}
				if ( $conv['team_unread'] && in_array( $conv['status'], array( 'open', 'closed', 'bot' ), true ) ) {
					sgnl_chat_conv_update( $conv['id'], array( 'team_unread' => 0 ) );
				}
				return sgnl_chat_resp( sgnl_chat_admin_conv( $conv, (int) $r->get_param( 'after' ) ) );
			},
		),
		array(
			'methods'             => 'DELETE',
			'permission_callback' => function () {
				return current_user_can( 'sgnl_chat_manage' );
			},
			'callback'            => function ( WP_REST_Request $r ) {
				sgnl_chat_delete_conv( (int) $r['id'] );
				return sgnl_chat_resp( array( 'ok' => true ) );
			},
		),
	) );

	register_rest_route( $ns, '/admin/conv/(?P<id>\d+)/(?P<action>reply|note|status)', array(
		'methods'             => 'POST',
		'permission_callback' => $can,
		'callback'            => function ( WP_REST_Request $r ) {
			$conv = sgnl_chat_conv_get( (int) $r['id'] );
			if ( ! $conv ) {
				return sgnl_chat_err( 'Nicht gefunden.', 404 );
			}
			$text = trim( (string) $r->get_param( 'text' ) );
			switch ( $r['action'] ) {
				case 'reply':
					if ( '' === $text ) {
						return sgnl_chat_err( 'Bitte eine Antwort schreiben.' );
					}
					sgnl_chat_agent_reply( $conv, get_current_user_id(), $text, false !== $r->get_param( 'mail' ) && '0' !== (string) $r->get_param( 'mail' ) );
					if ( $r->get_param( 'close' ) ) {
						sgnl_chat_conv_update( $conv['id'], array( 'status' => 'closed' ) );
					}
					break;
				case 'note':
					if ( '' === $text ) {
						return sgnl_chat_err( 'Bitte eine Notiz schreiben.' );
					}
					sgnl_chat_msg_add( $conv['id'], 'note', mb_substr( sanitize_textarea_field( $text ), 0, 5000 ), array(), get_current_user_id() );
					break;
				case 'status':
					$st = (string) $r->get_param( 'status' );
					if ( ! isset( sgnl_chat_statuses()[ $st ] ) ) {
						return sgnl_chat_err( 'Unbekannter Status.' );
					}
					sgnl_chat_conv_update( $conv['id'], array( 'status' => $st, 'team_unread' => 0 ) );
					break;
			}
			return sgnl_chat_resp( sgnl_chat_admin_conv( sgnl_chat_conv_get( $conv['id'] ), (int) $r->get_param( 'after' ) ) );
		},
	) );
} );

/**
 * Liste für das Dashboard.
 *
 * @param string $status Filter (leer = alle außer „Nur Assistent“).
 * @param string $q      Suche nach Name/E-Mail.
 * @return array
 */
function sgnl_chat_admin_list( $status = '', $q = '' ) {
	global $wpdb;
	$c     = sgnl_chat_table( 'conv' );
	$m     = sgnl_chat_table( 'msg' );
	$where = array( '1=1' );
	$args  = array();
	if ( 'all' === $status ) {
		$where[] = '1=1';
	} elseif ( isset( sgnl_chat_statuses()[ $status ] ) ) {
		$where[] = 'c.status = %s';
		$args[]  = $status;
	} else {
		$where[] = "c.status IN ('waiting','open')";
	}
	if ( '' !== $q ) {
		$where[] = '(c.name LIKE %s OR c.email LIKE %s)';
		$like    = '%' . $wpdb->esc_like( $q ) . '%';
		$args[]  = $like;
		$args[]  = $like;
	}
	$sql  = "SELECT c.*, (SELECT body FROM $m WHERE conv_id = c.id AND sender IN ('visitor','bot','agent') ORDER BY id DESC LIMIT 1) AS last_body,
		(SELECT sender FROM $m WHERE conv_id = c.id AND sender IN ('visitor','bot','agent') ORDER BY id DESC LIMIT 1) AS last_sender,
		(SELECT COUNT(*) FROM $m WHERE conv_id = c.id AND sender = 'visitor') AS n_visitor
		FROM $c c WHERE " . implode( ' AND ', $where ) . " ORDER BY FIELD(c.status,'waiting','open','bot','closed'), c.updated DESC LIMIT 200";
	$rows = $wpdb->get_results( $args ? $wpdb->prepare( $sql, $args ) : $sql, ARRAY_A ); // phpcs:ignore
	$counts = array();
	foreach ( (array) $wpdb->get_results( "SELECT status, COUNT(*) AS n, SUM(team_unread) AS u FROM $c GROUP BY status", ARRAY_A ) as $r ) { // phpcs:ignore
		$counts[ $r['status'] ] = array( 'n' => (int) $r['n'], 'unread' => (int) $r['u'] );
	}
	return array(
		'items'  => array_map( function ( $r ) {
			return array(
				'id'          => (int) $r['id'],
				'name'        => $r['name'],
				'email'       => $r['email'],
				'status'      => $r['status'],
				'unread'      => (bool) $r['team_unread'],
				'updated'     => strtotime( $r['updated'] . ' UTC' ),
				'last'        => mb_substr( (string) $r['last_body'], 0, 140 ),
				'last_sender' => (string) $r['last_sender'],
				'questions'   => (int) $r['n_visitor'],
			);
		}, (array) $rows ),
		'counts' => $counts,
	);
}

/**
 * Gespräch für das Dashboard.
 *
 * @param array $conv  Gespräch.
 * @param int   $after Ab ID.
 * @return array
 */
function sgnl_chat_admin_conv( array $conv, $after = 0 ) {
	return array(
		'conv'     => array(
			'id'      => (int) $conv['id'],
			'name'    => $conv['name'],
			'email'   => $conv['email'],
			'status'  => $conv['status'],
			'page'    => $conv['page'],
			'created' => strtotime( $conv['created'] . ' UTC' ),
			'updated' => strtotime( $conv['updated'] . ' UTC' ),
		),
		'messages' => array_map( function ( $m ) {
			$p = sgnl_chat_msg_public( $m );
			if ( 'note' === $m['sender'] ) {
				$p['name'] = $m['user_id'] ? sgnl_chat_agent_name( (int) $m['user_id'] ) : '';
			}
			$p['html'] = sgnl_chat_md_html( $m['body'] );
			return $p;
		}, sgnl_chat_msgs( $conv['id'], $after ) ),
	);
}
