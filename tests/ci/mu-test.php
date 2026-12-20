<?php
/**
 * Nur für die Tests auf GitHub: simuliert den KI-Assistenten und den Mailversand.
 * (Wird von tests/ci/setup.sh als Must-Use-Plugin installiert – nicht Teil der Release-ZIP.)
 *
 * @package sgnl-chat
 */

// E-Mails nicht verschicken, sondern protokollieren
add_filter( 'pre_wp_mail', function ( $null, $atts ) {
	file_put_contents( '/tmp/sgnl-chat-mails.log', wp_json_encode( array( 'to' => $atts['to'], 'subject' => $atts['subject'], 'message' => $atts['message'] ) ) . "\n", FILE_APPEND ); // phpcs:ignore
	return true;
}, 10, 2 );

// Anthropic-API simulieren (nur wenn die Option gesetzt ist)
add_filter( 'pre_http_request', function ( $pre, $args, $url ) {
	$mode = get_option( 'sgnl_chat_mock_ai' );
	if ( ! $mode || false === strpos( $url, 'api.anthropic.com' ) ) {
		return $pre;
	}
	if ( 'fail' === $mode ) {
		return array( 'headers' => array(), 'body' => '{"type":"error","error":{"type":"overloaded_error","message":"Overloaded"}}', 'response' => array( 'code' => 529, 'message' => 'Overloaded' ), 'cookies' => array(), 'filename' => null );
	}
	$req  = json_decode( $args['body'], true );
	$last = end( $req['messages'] );
	$text = (string) $last['content'];
	$q    = trim( (string) substr( $text, (int) strrpos( $text, 'Frage des Besuchers:' ) + 20 ) );
	preg_match( '/titel="([^"]*)" url="([^"]*)"/', $text, $m );
	if ( preg_match( '/mensch|kündig|team/i', $q ) || ! $m ) {
		$input = array( 'antwort' => 'Das kann ich leider nicht sicher aus unserer Website beantworten.', 'uebergabe' => true, 'quellen' => array() );
	} else {
		$input = array( 'antwort' => "Gute Frage! Das steht auf unserer Seite **{$m[1]}**:\n- Montag und Mittwoch\n- jeweils im Hallenbad\n\nMehr dazu: [{$m[1]}]({$m[2]})", 'uebergabe' => false, 'quellen' => array( $m[2], 'https://evil.example/x' ) );
	}
	$body = array(
		'id'      => 'msg_test',
		'type'    => 'message',
		'role'    => 'assistant',
		'model'   => $req['model'],
		'content' => array( array( 'type' => 'tool_use', 'id' => 'toolu_test', 'name' => 'antwort', 'input' => $input ) ),
		'usage'   => array( 'input_tokens' => 100, 'output_tokens' => 50 ),
	);
	return array( 'headers' => array(), 'body' => wp_json_encode( $body ), 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => null );
}, 10, 3 );
