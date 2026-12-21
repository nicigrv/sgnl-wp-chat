<?php
/**
 * Integrationstests für SG Neptun Chat.
 *
 * Läuft auf GitHub Actions in einer frischen WordPress-Installation (mit Theme und sgnl-core):
 *   wp eval-file wp-content/plugins/sgnl-chat/tests/run.php
 * KI-Antworten und E-Mails werden simuliert (tests/ci/mu-test.php).
 *
 * @package sgnl-chat
 */

require __DIR__ . '/lib.php';

global $wpdb;
wp_set_current_user( 0 );
kses_remove_filters();
@unlink( '/tmp/sgnl-chat-mails.log' ); // phpcs:ignore

/** Protokollierte E-Mails */
function t_mails() {
	if ( ! file_exists( '/tmp/sgnl-chat-mails.log' ) ) {
		return array();
	}
	return array_map( function ( $l ) {
		return json_decode( $l, true );
	}, array_filter( explode( "\n", (string) file_get_contents( '/tmp/sgnl-chat-mails.log' ) ) ) );
}
/** REST-Aufruf */
function t_rest( $method, $route, array $params = array() ) {
	$r = new WP_REST_Request( $method, '/sgnl-chat/v1/' . $route );
	foreach ( $params as $k => $v ) {
		$r->set_param( $k, $v );
	}
	return rest_do_request( $r );
}

/* =========================================================================
 * Grundlagen
 * ====================================================================== */
t_section( 'Grundlagen' );
foreach ( array( 'conv', 'msg', 'index' ) as $t ) {
	t_eq( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', sgnl_chat_table( $t ) ) ), sgnl_chat_table( $t ), "Tabelle {$t} existiert" );
}
t_ok( (bool) $wpdb->get_row( 'SHOW INDEX FROM ' . sgnl_chat_table( 'index' ) . " WHERE Key_name = 'ft' AND Index_type = 'FULLTEXT'" ), 'Volltext-Index vorhanden' );
t_ok( get_role( 'sgnl_chat_team' ) && get_role( 'sgnl_chat_team' )->has_cap( 'sgnl_chat_answer' ), 'Rolle Chat-Team darf antworten' );
t_ok( get_role( 'editor' )->has_cap( 'sgnl_chat_answer' ) && ! get_role( 'editor' )->has_cap( 'sgnl_chat_manage' ), 'Redakteure antworten, ändern aber keine Einstellungen' );
t_ok( (bool) wp_next_scheduled( 'sgnl_chat_daily' ), 'Täglicher Auftrag ist geplant' );

/* =========================================================================
 * Index
 * ====================================================================== */
t_section( 'Index' );
$txt = sgnl_chat_html_to_text( '<h2>Training</h2><p>Montag <strong>17:00</strong> Uhr</p><script>alert(1)</script><ul><li>Bambini</li><li>Jugend</li></ul><p><a href="/kontakt/">Kontakt</a></p><table><tr><td>A</td><td>B</td></tr></table>' );
t_has( $txt, "Training\nMontag 17:00 Uhr", 'HTML wird zu lesbarem Text' );
t_not( $txt, 'alert', 'Skripte werden entfernt' );
t_has( $txt, '- Bambini', 'Listen bleiben erkennbar' );
t_has( $txt, 'Kontakt (' . home_url( '/kontakt/' ) . ')', 'Links behalten ihre Adresse' );
t_has( $txt, 'A | B', 'Tabellen bleiben lesbar' );
$long   = implode( "\n", array_fill( 0, 40, str_repeat( 'Wort ', 30 ) ) );
$chunks = sgnl_chat_chunks( $long );
t_ok( count( $chunks ) >= 4 && max( array_map( 'mb_strlen', $chunks ) ) <= SGNL_CHAT_CHUNK + 260, 'Lange Texte werden in Abschnitte geteilt' );

$p_train = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Bambini-Gruppe', 'post_name' => 'bambini-gruppe', 'post_content' => "<!-- wp:paragraph -->\n<p>Die Bambinis trainieren montags und mittwochs von 17:00 bis 18:00 Uhr im Hallenbad Biedensand.</p>\n<!-- /wp:paragraph -->" ) );
$p_kurs  = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Schwimmkurse', 'post_content' => '<p>Unsere Nichtschwimmerkurse starten zweimal im Jahr. Anmeldung über das Anmeldeportal.</p>' ) );
$p_priv  = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'private', 'post_title' => 'Interna Vorstand', 'post_content' => '<p>Geheimes Protokoll Zaubertrank</p>' ) );
$p_pw    = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Passwortseite', 'post_password' => 'x', 'post_content' => '<p>Zaubertrank Passwort</p>' ) );
$p_ex    = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Ausgeschlossen', 'post_content' => '<p>Zaubertrank ausgeschlossen</p>' ) );
update_post_meta( $p_ex, '_sgnl_chat_exclude', 1 );
$ev = 0;
if ( function_exists( 'sgnl_event_save_fields' ) ) {
	$ev = wp_insert_post( array( 'post_type' => 'sgnl_event', 'post_status' => 'publish', 'post_title' => 'Kreismeisterschaften Lange Strecken' ) );
	sgnl_event_save_fields( $ev, array( 'start' => wp_date( 'Y-m-d', time() + 20 * DAY_IN_SECONDS ), 'ort' => 'Hallenbad Viernheim', 'ausschreibung' => 'https://example.org/ausschreibung.pdf' ) );
	wp_set_object_terms( $ev, 'wettkampf', 'sgnl_event_cat' );
}
list( $n_posts, $n_chunks ) = sgnl_chat_index_all();
t_ok( $n_posts >= 4 && $n_chunks >= 3, "Index aufgebaut ({$n_posts} Inhalte, {$n_chunks} Abschnitte)" );
t_eq( (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . sgnl_chat_table( 'index' ) . " WHERE content LIKE '%Zaubertrank%'" ), 0, 'Private, passwortgeschützte und ausgeschlossene Seiten kommen nicht in den Index' );

$hits = sgnl_chat_search( 'Wann haben die Bambinis Training?' );
$top  = array_slice( array_map( 'intval', wp_list_pluck( $hits, 'post_id' ) ), 0, 3 );
t_ok( in_array( $p_train, $top, true ), 'Suche findet die Bambini-Gruppe (Wortstamm „Bambinis“)' );
$hit = array_values( array_filter( $hits, function ( $h ) use ( $p_train ) {
	return (int) $h['post_id'] === $p_train;
} ) );
t_eq( $hit[0]['url'] ?? '', get_permalink( $p_train ), 'Treffer hat die Adresse der Seite' );
$hits = sgnl_chat_search( 'Schwimmkurs für mein Kind' );
t_ok( $hits && (int) $hits[0]['post_id'] === $p_kurs, 'Suche findet Schwimmkurse' );
t_eq( sgnl_chat_search( 'und wie ist es bei dir' ), array(), 'Nur Füllwörter → keine Suche' );
if ( $ev ) {
	$hits = sgnl_chat_search( 'Kreismeisterschaften Ausschreibung' );
	t_ok( $hits && (int) $hits[0]['post_id'] === $ev && false !== strpos( $hits[0]['content'], 'https://example.org/ausschreibung.pdf' ), 'Termine sind im Index (mit Ausschreibung)' );
	t_has( $hits[0]['content'] ?? '', 'Hallenbad Viernheim', 'Termin mit Ort' );
}

// Änderungen werden nachgezogen
wp_update_post( array( 'ID' => $p_kurs, 'post_content' => '<p>Kraulkurse für Erwachsene immer freitags.</p>' ) );
sgnl_chat_index_post( $p_kurs );
t_ok( (bool) sgnl_chat_search( 'Kraulkurse Erwachsene' ), 'Geänderte Seite ist sofort durchsuchbar' );
wp_update_post( array( 'ID' => $p_kurs, 'post_status' => 'draft' ) );
sgnl_chat_index_post( $p_kurs );
t_eq( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . sgnl_chat_table( 'index' ) . ' WHERE post_id = %d', $p_kurs ) ), 0, 'Unveröffentlichte Seite verschwindet aus dem Index' );
wp_update_post( array( 'ID' => $p_kurs, 'post_status' => 'publish', 'post_content' => '<p>Unsere Nichtschwimmerkurse starten zweimal im Jahr.</p>' ) );
sgnl_chat_index_post( $p_kurs );

// Hintergrund-Aufbau
sgnl_chat_index_start();
do_action( 'sgnl_chat_index_batch' );
$info = get_option( 'sgnl_chat_index_info' );
t_ok( $info && $info['chunks'] >= 3 && ! get_option( 'sgnl_chat_index_queue' ), 'Aufbau im Hintergrund läuft durch' );

/* =========================================================================
 * KI-Assistent
 * ====================================================================== */
t_section( 'KI-Assistent' );
update_option( 'sgnl_chat', array_merge( sgnl_chat_defaults(), array( 'api_key' => 'test-key', 'notify' => 'team@example.org, vorstand@example.org', 'extra' => 'Probetraining nur nach Anmeldung.' ) ) );
t_ok( sgnl_chat_ai_ready(), 'Mit API-Schlüssel eingerichtet' );
t_eq( sgnl_chat_opt( 'graph_sender' ), 'no-reply@sgnl.de', 'Standard-Absender no-reply@sgnl.de' );
t_eq( sgnl_chat_opt( 'position' ), 'right', 'Chat sitzt standardmäßig unten rechts' );
$sent = null;
add_filter( 'pre_http_request', function ( $pre, $args, $url ) use ( &$sent ) {
	if ( false !== strpos( $url, 'api.anthropic.com' ) ) {
		$sent = array( 'url' => $url, 'args' => $args );
	}
	return $pre;
}, 1, 3 );
update_option( 'sgnl_chat_mock_ai', 1 );
$ans = sgnl_chat_ai_answer( array( array( 'visitor', 'Hallo' ), array( 'bot', 'Hallo, wie kann ich helfen?' ) ), 'Wann trainieren die Bambinis?' );
t_ok( ! is_wp_error( $ans ), 'Antwort kommt zurück' );
$req = json_decode( $sent['args']['body'] ?? '{}', true );
t_eq( $sent['args']['headers']['x-api-key'] ?? '', 'test-key', 'API-Schlüssel wird mitgeschickt' );
t_eq( $req['model'] ?? '', 'claude-haiku-5-5', 'Standard-Modell Claude Haiku' );
t_eq( $req['tool_choice']['name'] ?? '', 'antwort', 'Antwort als strukturiertes Werkzeug' );
t_has( $req['system'] ?? '', 'ausschließlich', 'Anweisung: nur aus den Inhalten antworten' );
t_has( $req['system'] ?? '', 'Probetraining nur nach Anmeldung.', 'Zusatzwissen wird mitgegeben' );
t_eq( $req['messages'][0]['role'] ?? '', 'user', 'Verlauf beginnt mit dem Besucher' );
t_has( end( $req['messages'] )['content'] ?? '', get_permalink( $p_train ), 'Gefundene Seite steht im Kontext' );
t_has( end( $req['messages'] )['content'] ?? '', 'Wann trainieren die Bambinis?', 'Frage steht im Kontext' );
t_ok( ! $ans['handoff'] && false !== strpos( $ans['text'], 'Bambini-Gruppe' ), 'Assistent beantwortet die Frage selbst' );
t_eq( wp_list_pluck( $ans['sources'], 'url' ), array( get_permalink( $p_train ) ), 'Nur echte Quellen der Website (fremde Adresse verworfen)' );
$ans = sgnl_chat_ai_answer( array(), 'Ich möchte kündigen' );
t_ok( ! is_wp_error( $ans ) && $ans['handoff'], 'Persönliches Anliegen → Übergabe vorgeschlagen' );
update_option( 'sgnl_chat_mock_ai', 'fail' );
$ans = sgnl_chat_ai_answer( array(), 'Wann trainieren die Bambinis?' );
t_ok( is_wp_error( $ans ) && get_option( 'sgnl_chat_ai_error' ), 'API-Fehler wird erkannt und gemerkt' );
update_option( 'sgnl_chat_mock_ai', 1 );

/* =========================================================================
 * Chat (REST)
 * ====================================================================== */
t_section( 'Chat' );
$r = t_rest( 'POST', 'start', array( 'name' => 'Erika', 'email' => 'kein-mail', 'consent' => 1 ) );
t_eq( $r->get_status(), 400, 'Ohne gültige E-Mail kein Chat' );
$r = t_rest( 'POST', 'start', array( 'name' => 'Erika', 'email' => 'erika@example.org' ) );
t_eq( $r->get_status(), 400, 'Ohne Einwilligung kein Chat' );
$r = t_rest( 'POST', 'start', array( 'name' => 'Bot', 'email' => 'bot@example.org', 'consent' => 1, 'website' => 'http://spam' ) );
t_eq( $r->get_status(), 400, 'Spam-Falle greift' );
$r = t_rest( 'POST', 'start', array( 'name' => 'Erika Muster', 'email' => 'erika@example.org', 'consent' => 1, 'page' => home_url( '/schwimmkurse/' ) ) );
t_eq( $r->get_status(), 200, 'Chat startet mit E-Mail und Einwilligung' );
$token = $r->get_data()['token'] ?? '';
t_eq( strlen( $token ), 40, 'Geheimer Gesprächsschlüssel' );
t_eq( $r->get_headers()['Cache-Control'] ?? '', 'no-store, private', 'Antworten werden nicht zwischengespeichert' );

$r    = t_rest( 'POST', 'message', array( 'token' => $token, 'text' => 'Wann trainieren die Bambinis?' ) );
$data = $r->get_data();
t_eq( $r->get_status(), 200, 'Nachricht gesendet' );
t_eq( $data['messages'][0]['from'] ?? '', 'bot', 'Assistent antwortet direkt' );
t_eq( $data['messages'][0]['sources'][0]['title'] ?? '', 'Bambini-Gruppe', 'Antwort mit Quelle' );
t_eq( $data['conv']['status'] ?? '', 'bot', 'Gespräch bleibt beim Assistenten' );
t_eq( t_rest( 'POST', 'message', array( 'token' => str_repeat( 'a', 40 ), 'text' => 'x' ) )->get_status(), 404, 'Falscher Schlüssel → kein Zugriff' );

$r    = t_rest( 'POST', 'message', array( 'token' => $token, 'text' => 'Ich will mit einem Menschen sprechen' ) );
$data = $r->get_data();
t_ok( ! empty( $data['messages'][0]['handoff'] ), 'Assistent schlägt Übergabe vor' );
$before = count( t_mails() );
$r      = t_rest( 'POST', 'handoff', array( 'token' => $token ) );
$data   = $r->get_data();
t_eq( $data['conv']['status'] ?? '', 'waiting', 'Übergabe ans Team' );
t_has( wp_json_encode( $data['messages'] ), 'erika@example.org', 'Besucher sieht, dass die Antwort per E-Mail kommt' );
$mails = array_slice( t_mails(), $before );
$to    = array_map( function ( $m ) {
	return implode( ',', (array) $m['to'] );
}, $mails );
t_ok( in_array( 'team@example.org,vorstand@example.org', $to, true ), 'Team wird per E-Mail benachrichtigt' );
t_ok( in_array( 'erika@example.org', $to, true ), 'Besucher bekommt eine Bestätigung' );
$team_mail = $mails[ array_search( 'team@example.org,vorstand@example.org', $to, true ) ] ?? array();
t_has( $team_mail['message'] ?? '', 'admin.php?page=sgnl-chat', 'Benachrichtigung verlinkt ins Dashboard' );
t_has( $team_mail['message'] ?? '', 'Wann trainieren die Bambinis?', 'Benachrichtigung enthält den Verlauf' );

$conv = sgnl_chat_conv_by_token( $token );
$r    = t_rest( 'POST', 'message', array( 'token' => $token, 'text' => 'Danke, ich warte.' ) );
t_eq( $r->get_data()['messages'] ?? null, array(), 'Beim Team: kein Assistent mehr dazwischen' );
t_eq( (int) sgnl_chat_conv_get( $conv['id'] )['team_unread'], 1, 'Neue Nachricht ist fürs Team ungelesen' );

/* ---------- Team ---------- */
t_section( 'Team' );
t_ok( in_array( t_rest( 'GET', 'admin/list' )->get_status(), array( 401, 403 ), true ), 'Liste nur für das Team' );
$helfer = wp_insert_user( array( 'user_login' => 'helfer', 'user_pass' => wp_generate_password(), 'user_email' => 'helfer@example.org', 'first_name' => 'Henry', 'role' => 'sgnl_chat_team' ) );
wp_set_current_user( $helfer );
$list = t_rest( 'GET', 'admin/list' )->get_data();
t_eq( $list['items'][0]['email'] ?? '', 'erika@example.org', 'Wartendes Gespräch steht oben' );
t_eq( $list['counts']['waiting']['n'] ?? 0, 1, 'Zähler „Wartet“' );
$before = count( t_mails() );
$r      = t_rest( 'POST', 'admin/conv/' . $conv['id'] . '/reply', array( 'text' => "Hallo Erika,\n**gerne** – schreib uns einfach.", 'mail' => 1 ) );
t_eq( $r->get_status(), 200, 'Team antwortet' );
t_eq( $r->get_data()['conv']['status'] ?? '', 'open', 'Status jetzt „Offen“' );
$mails = array_slice( t_mails(), $before );
t_eq( count( $mails ), 1, 'Antwort geht per E-Mail raus' );
t_eq( (array) ( $mails[0]['to'] ?? array() ), array( 'erika@example.org' ), '… an den Besucher' );
t_has( $mails[0]['message'] ?? '', '<strong>gerne</strong>', 'Formatierung in der E-Mail' );
t_has( $mails[0]['message'] ?? '', 'sgnl-chat=' . $token, 'E-Mail verlinkt zurück in den Chat' );
t_has( $mails[0]['message'] ?? '', 'Henry aus dem Team', 'E-Mail nennt den Vornamen' );
t_rest( 'POST', 'admin/conv/' . $conv['id'] . '/note', array( 'text' => 'Intern: Mitgliedsnummer prüfen' ) );
wp_set_current_user( 0 );
$poll = t_rest( 'GET', 'poll', array( 'token' => $token, 'after' => 0 ) )->get_data();
$from = wp_list_pluck( $poll['messages'], 'from' );
t_ok( in_array( 'agent', $from, true ), 'Besucher sieht die Antwort im Chat' );
t_ok( ! in_array( 'note', $from, true ), 'Interne Notizen sieht der Besucher nicht' );
t_eq( end( $poll['messages'] )['name'] ?? '', 'Henry', 'Antwort mit Vornamen' );
wp_set_current_user( $helfer );
t_rest( 'POST', 'admin/conv/' . $conv['id'] . '/status', array( 'status' => 'closed' ) );
t_eq( sgnl_chat_conv_get( $conv['id'] )['status'], 'closed', 'Gespräch erledigt' );
t_ok( in_array( t_rest( 'DELETE', 'admin/conv/' . $conv['id'] )->get_status(), array( 401, 403 ), true ), 'Chat-Team darf nicht löschen' );
wp_set_current_user( 0 );
$r = t_rest( 'POST', 'message', array( 'token' => $token, 'text' => 'Noch eine Frage zu den Bambinis Trainingszeiten' ) );
t_eq( $r->get_data()['messages'][0]['from'] ?? '', 'bot', 'Nach „Erledigt“ antwortet wieder der Assistent' );

// KI fällt aus → direkt ans Team
update_option( 'sgnl_chat_mock_ai', 'fail' );
$c2 = t_rest( 'POST', 'start', array( 'email' => 'max@example.org', 'consent' => 1 ) )->get_data()['token'];
$r  = t_rest( 'POST', 'message', array( 'token' => $c2, 'text' => 'Wann trainieren die Bambinis?' ) );
t_eq( $r->get_data()['conv']['status'] ?? '', 'waiting', 'Assistent nicht erreichbar → Frage geht direkt ans Team' );
t_has( wp_json_encode( $r->get_data()['messages'] ), 'nicht erreichbar', 'Besucher wird informiert' );
update_option( 'sgnl_chat_mock_ai', 1 );

// Begrenzung
$o = sgnl_chat_opt();
update_option( 'sgnl_chat', array_merge( $o, array( 'rate_limit' => 5 ) ) );
$codes = array();
for ( $i = 0; $i < 7; $i++ ) {
	$codes[] = t_rest( 'POST', 'message', array( 'token' => $c2, 'text' => 'Test ' . $i ) )->get_status();
}
t_ok( in_array( 429, $codes, true ), 'Zu viele Nachrichten werden gebremst' );
update_option( 'sgnl_chat', $o );

// Besucher löscht seinen Chat
t_rest( 'POST', 'forget', array( 'token' => $c2 ) );
t_eq( sgnl_chat_conv_by_token( $c2 ), null, 'Besucher kann seinen Chat löschen' );

// Sicherheit
t_not( sgnl_chat_md_html( '<script>alert(1)</script> [x](javascript:alert(1)) **ok**' ), '<script>', 'Markdown wird sicher umgewandelt' );
t_not( sgnl_chat_md_html( '[x](javascript:alert(1))' ), 'href', 'Keine javascript:-Links' );

/* =========================================================================
 * E-Mail über Microsoft 365
 * ====================================================================== */
t_section( 'Microsoft 365' );
update_option( 'sgnl_chat', array_merge( sgnl_chat_opt(), array( 'graph_tenant' => 'tenant-id', 'graph_client' => 'client-id', 'graph_secret' => 'geheim', 'graph_sender' => 'info@example.org' ) ) );
$calls = array();
$graph = function ( $pre, $args, $url ) use ( &$calls ) {
	if ( false !== strpos( $url, 'login.microsoftonline.com' ) ) {
		$calls[] = array( 'token', $url, $args['body'] );
		return array( 'headers' => array(), 'body' => '{"access_token":"tok123","expires_in":3600}', 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => null );
	}
	if ( false !== strpos( $url, 'graph.microsoft.com' ) ) {
		$calls[] = array( 'send', $url, $args['body'], $args['headers'] );
		return array( 'headers' => array(), 'body' => '', 'response' => array( 'code' => 202, 'message' => 'Accepted' ), 'cookies' => array(), 'filename' => null );
	}
	return $pre;
};
add_filter( 'pre_http_request', $graph, 5, 3 );
$before = count( t_mails() );
$res    = sgnl_chat_mail( 'erika@example.org', 'Betreff', '<p>Hallo</p>', 'team@example.org' );
t_ok( true === $res, 'Versand über Graph erfolgreich' );
t_eq( $calls[0][0] ?? '', 'token', 'Anmeldung mit Client-Secret' );
t_has( $calls[0][1] ?? '', '/tenant-id/oauth2/v2.0/token', 'Richtiger Mandant' );
t_has( $calls[1][1] ?? '', '/users/info%40example.org/sendMail', 'Absender-Postfach' );
$gm = json_decode( $calls[1][2] ?? '{}', true );
t_eq( $gm['message']['toRecipients'][0]['emailAddress']['address'] ?? '', 'erika@example.org', 'Empfänger' );
t_eq( $gm['message']['replyTo'][0]['emailAddress']['address'] ?? '', 'team@example.org', 'Antwortadresse' );
t_eq( $calls[1][3]['Authorization'] ?? '', 'Bearer tok123', 'Mit Zugriffstoken' );
t_eq( count( t_mails() ), $before, 'Kein Versand über wp_mail' );
sgnl_chat_mail( 'erika@example.org', 'Zweite', '<p>x</p>' );
t_eq( count( array_filter( $calls, function ( $c ) {
	return 'token' === $c[0];
} ) ), 1, 'Zugriffstoken wird wiederverwendet' );
// Zentraler Versand (sgnl-core ab 1.21.0)
if ( function_exists( 'sgnl_mail_import_chat' ) ) {
	wp_set_current_user( 1 );
	t_ok( sgnl_mail_import_chat(), 'Zugangsdaten lassen sich in den zentralen Versand übernehmen' );
	t_eq( sgnl_mail_settings()['absender'], 'info@example.org', '… mit Absenderadresse' );
	t_ok( '' === sgnl_chat_opt( 'graph_secret' ) && 'geheim' === sgnl_mail_secret(), '… der Schlüssel liegt danach nur noch zentral' );
	t_ok( sgnl_chat_mail_central(), 'Chat nutzt den zentralen Versand' );
	$before = count( t_mails() );
	t_ok( true === sgnl_chat_mail( 'erika@example.org', 'Zentral', '<p>x</p>', 'team@example.org' ), '… und verschickt darüber' );
	t_eq( count( t_mails() ), $before + 1, '… per wp_mail' );
	delete_option( 'sgnl_mail' );
	delete_option( 'sgnl_mail_status' );
}
remove_filter( 'pre_http_request', $graph, 5 );
update_option( 'sgnl_chat', array_merge( sgnl_chat_opt(), array( 'graph_tenant' => '', 'graph_client' => '', 'graph_secret' => '', 'graph_sender' => '' ) ) );

/* =========================================================================
 * Datenschutz & Website
 * ====================================================================== */
t_section( 'Datenschutz & Website' );
$old = sgnl_chat_conv_create( 'Alt', 'alt@example.org' );
sgnl_chat_msg_add( $old['id'], 'visitor', 'alte Frage' );
$wpdb->update( sgnl_chat_table( 'conv' ), array( 'updated' => gmdate( 'Y-m-d H:i:s', time() - 400 * DAY_IN_SECONDS ) ), array( 'id' => $old['id'] ) );
do_action( 'sgnl_chat_daily' );
t_eq( sgnl_chat_conv_get( $old['id'] ), null, 'Alte Gespräche werden automatisch gelöscht' );
t_eq( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . sgnl_chat_table( 'msg' ) . ' WHERE conv_id = %d', $old['id'] ) ), 0, '… samt Nachrichten' );
do_action( 'sgnl_chat_index_batch' ); // vom täglichen Auftrag angestoßen

// Testdaten für die Browser-Tests
update_option( 'sgnl_chat', array_merge( sgnl_chat_opt(), array( 'api_key' => 'test-key', 'notify' => 'team@example.org' ) ) );
update_option( 'sgnl_chat_mock_ai', 1 );
update_user_meta( 1, 'first_name', 'Nicolas' );
file_put_contents( __DIR__ . '/ci/urls.txt', implode( "\n", array( '/', '/bambini-gruppe/' ) ) . "\n" );

$t = $GLOBALS['sgnl_t'];
echo "\n" . $t['pass'] . ' Prüfungen bestanden, ' . count( $t['fail'] ) . " fehlgeschlagen.\n";
if ( $t['fail'] ) {
	echo "\nFehlgeschlagen:\n - " . implode( "\n - ", $t['fail'] ) . "\n";
	exit( 1 );
}
