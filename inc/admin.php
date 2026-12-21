<?php
/**
 * Dashboard: Chat beantworten + Einstellungen.
 *
 * @package sgnl-chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Anzahl der Gespräche, die auf das Team warten bzw. ungelesen sind.
 *
 * @return int
 */
function sgnl_chat_pending_count() {
	global $wpdb;
	return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . sgnl_chat_table( 'conv' ) . " WHERE status = 'waiting' OR (status = 'open' AND team_unread = 1)" ); // phpcs:ignore
}

add_action( 'admin_menu', function () {
	$n     = sgnl_chat_pending_count();
	$badge = $n ? ' <span class="awaiting-mod count-' . $n . '"><span class="pending-count">' . $n . '</span></span>' : '';
	add_menu_page( __( 'Chat', 'sgnl-chat' ), __( 'Chat', 'sgnl-chat' ) . $badge, 'sgnl_chat_answer', 'sgnl-chat', 'sgnl_chat_page_inbox', 'dashicons-format-chat', 26 );
	add_submenu_page( 'sgnl-chat', __( 'Gespräche', 'sgnl-chat' ), __( 'Gespräche', 'sgnl-chat' ), 'sgnl_chat_answer', 'sgnl-chat', 'sgnl_chat_page_inbox' );
	add_submenu_page( 'sgnl-chat', __( 'Chat-Einstellungen', 'sgnl-chat' ), __( 'Einstellungen', 'sgnl-chat' ), 'sgnl_chat_manage', 'sgnl-chat-settings', 'sgnl_chat_page_settings' );
} );

// Wartende Chats auch in der Werkzeugleiste anzeigen
add_action( 'admin_bar_menu', function ( $bar ) {
	if ( ! current_user_can( 'sgnl_chat_answer' ) ) {
		return;
	}
	$n = sgnl_chat_pending_count();
	if ( ! $n ) {
		return;
	}
	$bar->add_node( array(
		'id'    => 'sgnl-chat',
		/* translators: %d: Anzahl */
		'title' => '<span class="ab-icon dashicons dashicons-format-chat" style="margin-top:2px"></span><span class="ab-label">' . esc_html( sprintf( _n( '%d Chat wartet', '%d Chats warten', $n, 'sgnl-chat' ), $n ) ) . '</span>',
		'href'  => admin_url( 'admin.php?page=sgnl-chat' ),
	) );
}, 80 );

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( 'toplevel_page_sgnl-chat' !== $hook ) {
		return;
	}
	wp_enqueue_style( 'sgnl-chat-admin', SGNL_CHAT_URL . 'assets/admin.css', array(), sgnl_chat_ver( 'assets/admin.css' ) );
	wp_enqueue_script( 'sgnl-chat-admin', SGNL_CHAT_URL . 'assets/admin.js', array(), sgnl_chat_ver( 'assets/admin.js' ), true );
	wp_localize_script( 'sgnl-chat-admin', 'sgnlChatAdmin', array(
		'api'      => esc_url_raw( rest_url( 'sgnl-chat/v1/admin/' ) ),
		'nonce'    => wp_create_nonce( 'wp_rest' ),
		'statuses' => sgnl_chat_statuses(),
		'canDel'   => current_user_can( 'sgnl_chat_manage' ) ? 1 : 0,
		'me'       => sgnl_chat_agent_name( get_current_user_id() ),
		'bot'      => sgnl_chat_bot_name(),
		'botImg'   => SGNL_CHAT_URL . 'assets/neptun.svg',
		'mail'     => sgnl_chat_graph_ready() ? 'Microsoft 365 (' . sgnl_chat_opt( 'graph_sender' ) . ')' : 'WordPress-Mailversand',
	) );
} );

/** Seite: Gespräche. */
function sgnl_chat_page_inbox() {
	echo '<div class="wrap sgnl-chat-admin-wrap"><h1 class="wp-heading-inline">' . esc_html__( 'Chat', 'sgnl-chat' ) . '</h1>';
	if ( ! sgnl_chat_ai_ready() && current_user_can( 'sgnl_chat_manage' ) ) {
		echo '<div class="notice notice-warning inline"><p>' . wp_kses_post( sprintf( __( 'Der KI-Assistent ist noch nicht eingerichtet – alle Fragen gehen direkt ans Team. <a href="%s">API-Schlüssel eintragen</a>', 'sgnl-chat' ), esc_url( admin_url( 'admin.php?page=sgnl-chat-settings' ) ) ) ) . '</p></div>';
	}
	echo '<div id="sgnl-chat-admin" class="sgnl-ca"><p>' . esc_html__( 'Wird geladen …', 'sgnl-chat' ) . '</p></div></div>';
}

/* =========================================================================
 * Einstellungen
 * ====================================================================== */

add_action( 'admin_init', function () {
	register_setting( 'sgnl_chat', 'sgnl_chat', array(
		'type'              => 'array',
		'sanitize_callback' => 'sgnl_chat_sanitize',
	) );
} );
add_filter( 'option_page_capability_sgnl_chat', function () {
	return 'sgnl_chat_manage';
} );

/**
 * Einstellungen prüfen. Leere Geheimnis-Felder behalten den gespeicherten Wert.
 *
 * @param array $in Eingabe.
 * @return array
 */
function sgnl_chat_sanitize( $in ) {
	$old = wp_parse_args( (array) get_option( 'sgnl_chat', array() ), sgnl_chat_defaults() );
	$in  = (array) $in;
	$out = $old;
	$out['enabled']        = empty( $in['enabled'] ) ? 0 : 1;
	foreach ( array( 'title', 'bot_name', 'model', 'graph_tenant', 'graph_client' ) as $k ) {
		$out[ $k ] = sanitize_text_field( $in[ $k ] ?? $old[ $k ] );
	}
	foreach ( array( 'greeting', 'reply_time', 'extra' ) as $k ) {
		$out[ $k ] = sanitize_textarea_field( $in[ $k ] ?? $old[ $k ] );
	}
	foreach ( array( 'graph_sender', 'reply_to' ) as $k ) {
		$out[ $k ] = sanitize_email( $in[ $k ] ?? $old[ $k ] );
	}
	if ( '' === $out['graph_sender'] ) {
		$out['graph_sender'] = 'no-reply@sgnl.de';
	}
	$out['notify']         = implode( ', ', array_filter( array_map( 'sanitize_email', preg_split( '/[\s,;]+/', (string) ( $in['notify'] ?? '' ) ) ) ) );
	$out['privacy_url']    = esc_url_raw( $in['privacy_url'] ?? '' );
	$out['retention_days'] = max( 7, min( 3650, (int) ( $in['retention_days'] ?? 180 ) ) );
	$out['rate_limit']     = max( 5, min( 500, (int) ( $in['rate_limit'] ?? 30 ) ) );
	$out['position']       = 'left' === ( $in['position'] ?? '' ) ? 'left' : 'right';
	foreach ( array( 'api_key', 'graph_secret' ) as $k ) {
		$v = trim( (string) ( $in[ $k ] ?? '' ) );
		if ( '__delete__' === $v ) {
			$out[ $k ] = '';
		} elseif ( '' !== $v ) {
			$out[ $k ] = $v;
		}
	}
	return $out;
}

/** Index neu aufbauen / Test-Frage / Test-Mail */
add_action( 'admin_post_sgnl_chat_tool', function () {
	if ( ! current_user_can( 'sgnl_chat_manage' ) ) {
		wp_die( esc_html__( 'Keine Berechtigung.', 'sgnl-chat' ) );
	}
	check_admin_referer( 'sgnl_chat_tool' );
	$tool = sanitize_key( $_POST['tool'] ?? '' );
	$msg  = array();
	if ( 'index' === $tool ) {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore
		}
		list( $posts, $chunks ) = sgnl_chat_index_all();
		/* translators: 1: Inhalte, 2: Abschnitte */
		$msg = array( 'type' => 'success', 'text' => sprintf( __( 'Index neu aufgebaut: %1$d Inhalte, %2$d Abschnitte.', 'sgnl-chat' ), $posts, $chunks ) );
	} elseif ( 'ask' === $tool ) {
		$q    = sanitize_textarea_field( wp_unslash( $_POST['q'] ?? '' ) );
		$hits = sgnl_chat_search( $q, 6 );
		$ans  = sgnl_chat_ai_answer( array(), $q );
		$msg  = array(
			'type' => is_wp_error( $ans ) ? 'error' : 'success',
			'q'    => $q,
			'ans'  => is_wp_error( $ans ) ? $ans->get_error_message() : $ans,
			'hits' => array_map( function ( $h ) {
				return array( 'title' => $h['title'], 'url' => $h['url'], 'score' => round( (float) $h['score'], 1 ) );
			}, $hits ),
		);
	} elseif ( 'mail' === $tool ) {
		$to  = wp_get_current_user()->user_email;
		$res = sgnl_chat_mail( $to, 'Test: SG Neptun Chat', sgnl_chat_mail_tpl( 'Test-E-Mail', '<p>Der Mailversand des Chats funktioniert. 🎉</p><p>Versand über: ' . esc_html( sgnl_chat_mail_central() ? 'zentraler E-Mail-Versand (' . sgnl_mail_settings()['absender'] . ')' : ( sgnl_chat_graph_ready() ? 'Microsoft 365 (' . sgnl_chat_opt( 'graph_sender' ) . ')' : 'WordPress (wp_mail)' ) ) . '</p>' ) );
		/* translators: %s: E-Mail */
		$msg = is_wp_error( $res ) ? array( 'type' => 'error', 'text' => $res->get_error_message() ) : array( 'type' => 'success', 'text' => sprintf( __( 'Test-E-Mail an %s gesendet.', 'sgnl-chat' ), $to ) );
		$err = get_option( 'sgnl_chat_mail_error' );
		if ( ! is_wp_error( $res ) && $err && $err['time'] > time() - 30 ) {
			$msg = array( 'type' => 'warning', 'text' => 'Microsoft 365 ging nicht (' . $err['msg'] . ') – die Mail wurde über WordPress verschickt.' );
		}
	}
	set_transient( 'sgnl_chat_tool_' . get_current_user_id(), $msg, 300 );
	wp_safe_redirect( admin_url( 'admin.php?page=sgnl-chat-settings&tool=1' ) );
	exit;
} );

/**
 * Formularzeile.
 *
 * @param string $label Beschriftung.
 * @param string $field HTML.
 * @param string $help  Hilfe.
 */
function sgnl_chat_row( $label, $field, $help = '' ) {
	echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . $field . ( $help ? '<p class="description">' . wp_kses_post( $help ) . '</p>' : '' ) . '</td></tr>'; // phpcs:ignore
}

/** Seite: Einstellungen. */
function sgnl_chat_page_settings() {
	$o    = sgnl_chat_opt();
	$raw  = wp_parse_args( (array) get_option( 'sgnl_chat', array() ), sgnl_chat_defaults() );
	$n    = 'sgnl_chat';
	$info = get_option( 'sgnl_chat_index_info' );
	$run  = get_option( 'sgnl_chat_index_run' );
	$tool = isset( $_GET['tool'] ) ? get_transient( 'sgnl_chat_tool_' . get_current_user_id() ) : false; // phpcs:ignore
	$secret = function ( $key, $const ) use ( $raw, $n ) {
		if ( defined( $const ) && constant( $const ) ) {
			return '<input type="text" class="regular-text" disabled value="' . esc_attr__( 'steht in der wp-config.php', 'sgnl-chat' ) . '">';
		}
		$set = '' !== $raw[ $key ];
		return '<input type="password" class="regular-text" autocomplete="new-password" name="' . $n . '[' . $key . ']" value="" placeholder="' . esc_attr( $set ? '•••••••• (gespeichert – leer lassen zum Behalten)' : '' ) . '">'
			. ( $set ? ' <label><input type="checkbox" onchange="this.closest(\'td\').querySelector(\'input[type=password]\').value=this.checked?\'__delete__\':\'\'"> ' . esc_html__( 'löschen', 'sgnl-chat' ) . '</label>' : '' );
	};
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Chat-Einstellungen', 'sgnl-chat' ); ?></h1>
		<?php
		if ( $tool ) {
			delete_transient( 'sgnl_chat_tool_' . get_current_user_id() );
			if ( isset( $tool['q'] ) ) {
				echo '<div class="notice notice-' . esc_attr( $tool['type'] ) . '"><p><strong>Frage:</strong> ' . esc_html( $tool['q'] ) . '</p>';
				if ( is_array( $tool['ans'] ) ) {
					echo '<div style="background:#f6f7f7;padding:10px 14px;border-radius:6px">' . sgnl_chat_md_html( $tool['ans']['text'] ) . '</div>'; // phpcs:ignore
					echo '<p>' . ( $tool['ans']['handoff'] ? '➜ <strong>Würde ans Team übergeben</strong>' : '✔ Assistent antwortet selbst' ) . '</p>';
				} else {
					echo '<p><strong>Fehler:</strong> ' . esc_html( $tool['ans'] ) . '</p>';
				}
				echo '<details><summary>Gefundene Abschnitte (' . count( $tool['hits'] ) . ')</summary><ol>';
				foreach ( $tool['hits'] as $h ) {
					echo '<li><a href="' . esc_url( $h['url'] ) . '" target="_blank" rel="noopener">' . esc_html( $h['title'] ) . '</a> <span style="color:#646970">(' . esc_html( $h['score'] ) . ')</span></li>';
				}
				echo '</ol></details></div>';
			} else {
				echo '<div class="notice notice-' . esc_attr( $tool['type'] ) . ' is-dismissible"><p>' . esc_html( $tool['text'] ) . '</p></div>';
			}
		}
		$err = get_option( 'sgnl_chat_ai_error' );
		if ( $err ) {
			echo '<div class="notice notice-error"><p><strong>KI-Assistent:</strong> ' . esc_html( wp_date( 'd.m.Y H:i', $err['time'] ) . ' – ' . $err['msg'] ) . '</p></div>';
		}
		$merr = get_option( 'sgnl_chat_mail_error' );
		if ( $merr ) {
			echo '<div class="notice notice-warning"><p><strong>Microsoft 365:</strong> ' . esc_html( wp_date( 'd.m.Y H:i', $merr['time'] ) . ' – ' . $merr['msg'] ) . '</p></div>';
		}
		?>
		<form method="post" action="options.php">
			<?php settings_fields( 'sgnl_chat' ); ?>
			<h2><?php esc_html_e( 'Allgemein', 'sgnl-chat' ); ?></h2>
			<table class="form-table" role="presentation">
				<?php
				sgnl_chat_row( __( 'Chat anzeigen', 'sgnl-chat' ), '<label><input type="checkbox" name="' . $n . '[enabled]" value="1" ' . checked( $o['enabled'], 1, false ) . '> ' . esc_html__( 'Chatfenster auf der Website anzeigen', 'sgnl-chat' ) . '</label>' );
				sgnl_chat_row( __( 'Position', 'sgnl-chat' ), '<select name="' . $n . '[position]"><option value="left"' . selected( $o['position'], 'left', false ) . '>unten links</option><option value="right"' . selected( $o['position'], 'right', false ) . '>unten rechts</option></select>' );
				sgnl_chat_row( __( 'Name des Assistenten', 'sgnl-chat' ), '<img src="' . esc_url( SGNL_CHAT_URL . 'assets/neptun.svg' ) . '" alt="" width="44" height="44" style="vertical-align:middle;margin-right:10px;border-radius:50%"><input type="text" class="regular-text" name="' . $n . '[bot_name]" value="' . esc_attr( $o['bot_name'] ) . '">', __( 'So heißt der Assistent im Chat („Frag Neptun“) und so stellt er sich vor.', 'sgnl-chat' ) );
				sgnl_chat_row( __( 'Fenstertitel', 'sgnl-chat' ), '<input type="text" class="regular-text" name="' . $n . '[title]" value="' . esc_attr( $o['title'] ) . '">', __( 'Für Screenreader (Beschriftung des Chatfensters).', 'sgnl-chat' ) );
				sgnl_chat_row( __( 'Begrüßung', 'sgnl-chat' ), '<textarea class="large-text" rows="4" name="' . $n . '[greeting]">' . esc_textarea( $o['greeting'] ) . '</textarea>' );
				sgnl_chat_row( __( 'Hinweis Antwortzeit', 'sgnl-chat' ), '<input type="text" class="large-text" name="' . $n . '[reply_time]" value="' . esc_attr( $o['reply_time'] ) . '">', __( 'Steht im Chat und in der Bestätigungs-Mail, wenn eine Frage ans Team geht.', 'sgnl-chat' ) );
				sgnl_chat_row( __( 'Datenschutzerklärung', 'sgnl-chat' ), '<input type="url" class="regular-text" name="' . $n . '[privacy_url]" value="' . esc_attr( $raw['privacy_url'] ) . '" placeholder="' . esc_attr( (string) get_privacy_policy_url() ) . '">', __( 'Leer = Datenschutzseite von WordPress. Bitte dort einen Abschnitt zum Chat ergänzen (KI-Assistent Claude von Anthropic, Speicherdauer).', 'sgnl-chat' ) );
				?>
			</table>

			<h2><?php esc_html_e( 'KI-Assistent (Claude)', 'sgnl-chat' ); ?></h2>
			<table class="form-table" role="presentation">
				<?php
				sgnl_chat_row( __( 'API-Schlüssel', 'sgnl-chat' ), $secret( 'api_key', 'SGNL_CHAT_ANTHROPIC_KEY' ), __( 'Von <a href="https://console.anthropic.com/settings/keys" target="_blank" rel="noopener">console.anthropic.com</a>. Ohne Schlüssel gehen alle Fragen direkt ans Team. Alternativ in der wp-config.php: <code>define( \'SGNL_CHAT_ANTHROPIC_KEY\', \'…\' );</code>', 'sgnl-chat' ) );
				sgnl_chat_row( __( 'Modell', 'sgnl-chat' ), '<select name="' . $n . '[model]">' . implode( '', array_map( function ( $m ) use ( $o ) {
					return '<option value="' . esc_attr( $m[0] ) . '"' . selected( $o['model'], $m[0], false ) . '>' . esc_html( $m[1] ) . '</option>';
				}, array( array( 'claude-haiku-5-5', 'Claude Haiku 5.5 – schnell und günstig (empfohlen)' ), array( 'claude-sonnet-5-5', 'Claude Sonnet 5.5 – gründlicher, teurer' ) ) ) ) . '</select>' );
				sgnl_chat_row( __( 'Zusatzwissen', 'sgnl-chat' ), '<textarea class="large-text" rows="5" name="' . $n . '[extra]">' . esc_textarea( $o['extra'] ) . '</textarea>', __( 'Wird bei jeder Frage mitgegeben, z. B. Dinge, die nicht auf der Website stehen („Probetraining nur nach Anmeldung über schwimmanfragen@sgnl.de“).', 'sgnl-chat' ) );
				sgnl_chat_row( __( 'Nachrichten pro Stunde', 'sgnl-chat' ), '<input type="number" min="5" max="500" name="' . $n . '[rate_limit]" value="' . esc_attr( $o['rate_limit'] ) . '" class="small-text">', __( 'Höchstzahl je Besucher (schützt vor Missbrauch und Kosten).', 'sgnl-chat' ) );
				?>
			</table>

			<h2><?php esc_html_e( 'E-Mail', 'sgnl-chat' ); ?></h2>
			<?php $central = function_exists( 'sgnl_mail_settings_url' ); ?>
			<?php if ( $central ) : ?>
			<p>
				<?php
				if ( sgnl_chat_mail_central() ) {
					/* translators: %s: Adresse */
					echo esc_html( sprintf( __( 'Der Chat sendet über den zentralen E-Mail-Versand der Website von %s.', 'sgnl-chat' ), sgnl_mail_settings()['absender'] ) );
				} elseif ( sgnl_chat_graph_ready() ) {
					esc_html_e( 'Der Chat nutzt noch seine eigenen Zugangsdaten. Du kannst sie mit einem Klick in den zentralen E-Mail-Versand übernehmen.', 'sgnl-chat' );
				} else {
					esc_html_e( 'Der zentrale E-Mail-Versand ist noch nicht eingerichtet.', 'sgnl-chat' );
				}
				?>
				<a href="<?php echo esc_url( sgnl_mail_settings_url() ); ?>"><?php esc_html_e( 'Einstellungen → E-Mail-Versand', 'sgnl-chat' ); ?></a>
			</p>
			<?php else : ?>
			<p><?php esc_html_e( 'Dieselbe App-Registrierung wie beim Anmeldeportal. Benötigt die Anwendungsberechtigung „Mail.Send“ (Microsoft Graph) mit Administratorzustimmung. Ohne diese Angaben wird über WordPress verschickt.', 'sgnl-chat' ); ?></p>
			<?php endif; ?>
			<table class="form-table" role="presentation">
				<?php
				if ( ! $central ) {
				sgnl_chat_row( __( 'Verzeichnis-ID (Tenant)', 'sgnl-chat' ), '<input type="text" class="regular-text code" name="' . $n . '[graph_tenant]" value="' . esc_attr( $o['graph_tenant'] ) . '">' );
				sgnl_chat_row( __( 'Anwendungs-ID (Client)', 'sgnl-chat' ), '<input type="text" class="regular-text code" name="' . $n . '[graph_client]" value="' . esc_attr( $o['graph_client'] ) . '">' );
				sgnl_chat_row( __( 'Geheimer Clientschlüssel', 'sgnl-chat' ), $secret( 'graph_secret', 'SGNL_CHAT_GRAPH_SECRET' ) );
				sgnl_chat_row( __( 'Absender-Postfach', 'sgnl-chat' ), '<input type="email" class="regular-text" name="' . $n . '[graph_sender]" value="' . esc_attr( $o['graph_sender'] ) . '" placeholder="no-reply@sgnl.de">', __( 'Standard: no-reply@sgnl.de. Antworten der Besucher gehen an die Antwortadresse.', 'sgnl-chat' ) );
				}
				sgnl_chat_row( __( 'Antwortadresse', 'sgnl-chat' ), '<input type="email" class="regular-text" name="' . $n . '[reply_to]" value="' . esc_attr( $o['reply_to'] ) . '">', __( 'Antwortet ein Besucher auf die E-Mail, landet die Antwort hier. Leer = erste Adresse unter „Benachrichtigung an“.', 'sgnl-chat' ) );
				sgnl_chat_row( __( 'Benachrichtigung an', 'sgnl-chat' ), '<input type="text" class="large-text" name="' . $n . '[notify]" value="' . esc_attr( $o['notify'] ) . '" placeholder="' . esc_attr( get_option( 'admin_email' ) ) . '">', __( 'Eine oder mehrere Adressen (mit Komma getrennt), die bei neuen Anfragen ans Team eine E-Mail bekommen.', 'sgnl-chat' ) );
				?>
			</table>

			<h2><?php esc_html_e( 'Datenschutz', 'sgnl-chat' ); ?></h2>
			<table class="form-table" role="presentation">
				<?php sgnl_chat_row( __( 'Gespräche löschen nach', 'sgnl-chat' ), '<input type="number" min="7" max="3650" name="' . $n . '[retention_days]" value="' . esc_attr( $o['retention_days'] ) . '" class="small-text"> ' . esc_html__( 'Tagen ohne neue Nachricht', 'sgnl-chat' ) ); ?>
			</table>
			<?php submit_button(); ?>
		</form>

		<hr>
		<h2><?php esc_html_e( 'Wissen des Assistenten (Index)', 'sgnl-chat' ); ?></h2>
		<p>
			<?php
			if ( $run ) {
				echo esc_html__( 'Wird gerade im Hintergrund aufgebaut …', 'sgnl-chat' ) . ' ';
			}
			if ( $info ) {
				/* translators: 1: Inhalte, 2: Abschnitte, 3: Datum */
				echo esc_html( sprintf( __( '%1$d Inhalte in %2$d Abschnitten, Stand %3$s.', 'sgnl-chat' ), $info['posts'], $info['chunks'], wp_date( 'd.m.Y H:i', $info['time'] ) ) );
			} else {
				esc_html_e( 'Noch nicht aufgebaut.', 'sgnl-chat' );
			}
			?>
			<?php esc_html_e( 'Alle Seiten, Beiträge, Ankündigungen und Termine – so, wie sie auf der Website erscheinen. Änderungen werden sofort übernommen, einmal täglich wird alles neu aufgebaut. Einzelne Seiten lassen sich im Editor unter „Chat-Assistent“ ausschließen.', 'sgnl-chat' ); ?>
		</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-right:8px">
			<?php wp_nonce_field( 'sgnl_chat_tool' ); ?><input type="hidden" name="action" value="sgnl_chat_tool"><input type="hidden" name="tool" value="index">
			<?php submit_button( __( 'Jetzt neu aufbauen', 'sgnl-chat' ), 'secondary', 'submit', false ); ?>
		</form>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block">
			<?php wp_nonce_field( 'sgnl_chat_tool' ); ?><input type="hidden" name="action" value="sgnl_chat_tool"><input type="hidden" name="tool" value="mail">
			<?php submit_button( __( 'Test-E-Mail an mich', 'sgnl-chat' ), 'secondary', 'submit', false ); ?>
		</form>

		<h2><?php esc_html_e( 'Assistent ausprobieren', 'sgnl-chat' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'sgnl_chat_tool' ); ?><input type="hidden" name="action" value="sgnl_chat_tool"><input type="hidden" name="tool" value="ask">
			<p><input type="text" name="q" class="large-text" placeholder="<?php esc_attr_e( 'z. B. Wann trainieren die Bambinis?', 'sgnl-chat' ); ?>" required></p>
			<?php submit_button( __( 'Frage stellen', 'sgnl-chat' ), 'secondary', 'submit', false ); ?>
		</form>
	</div>
	<?php
}

/* Einzelne Seiten vom Index ausschließen (Seitenleiste im Editor, klassische Box) */
add_action( 'add_meta_boxes', function () {
	foreach ( sgnl_chat_index_types() as $t ) {
		add_meta_box( 'sgnl_chat_exclude', __( 'Chat-Assistent', 'sgnl-chat' ), function ( $post ) {
			wp_nonce_field( 'sgnl_chat_ex', 'sgnl_chat_ex_nonce' );
			echo '<label><input type="checkbox" name="sgnl_chat_exclude" value="1" ' . checked( (bool) get_post_meta( $post->ID, '_sgnl_chat_exclude', true ), true, false ) . '> ' . esc_html__( 'Nicht für Antworten des Assistenten verwenden', 'sgnl-chat' ) . '</label>';
		}, $t, 'side', 'low' );
	}
} );
add_action( 'save_post', function ( $id ) {
	if ( ! isset( $_POST['sgnl_chat_ex_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['sgnl_chat_ex_nonce'] ) ), 'sgnl_chat_ex' ) || ! current_user_can( 'edit_post', $id ) ) {
		return;
	}
	if ( ! empty( $_POST['sgnl_chat_exclude'] ) ) {
		update_post_meta( $id, '_sgnl_chat_exclude', 1 );
	} else {
		delete_post_meta( $id, '_sgnl_chat_exclude' );
	}
}, 5 );
