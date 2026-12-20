<?php
/**
 * Inhalts-Index: alle Seiten, Beiträge, Ankündigungen und Termine der Website,
 * fertig dargestellt (also inkl. Trainingszeiten, Tabellen, Personen …), in
 * Abschnitte zerlegt und mit MySQL-Volltextsuche durchsuchbar.
 *
 * - Änderungen an Inhalten werden sofort nachgezogen.
 * - Einmal täglich (und nach der Aktivierung) wird alles im Hintergrund neu aufgebaut.
 *
 * @package sgnl-chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SGNL_CHAT_CHUNK = 1400;

/**
 * Welche Inhaltstypen kommen in den Index?
 *
 * @return string[]
 */
function sgnl_chat_index_types() {
	$types = array( 'page', 'post' );
	if ( post_type_exists( 'sgnl_announce' ) ) {
		$types[] = 'sgnl_announce';
	}
	return apply_filters( 'sgnl_chat_index_types', $types );
}

/**
 * Soll dieser Inhalt in den Index?
 *
 * @param WP_Post $p Inhalt.
 * @return bool
 */
function sgnl_chat_indexable( $p ) {
	if ( ! $p || 'publish' !== $p->post_status || '' !== $p->post_password ) {
		return false;
	}
	if ( 'sgnl_event' === $p->post_type ) {
		return true;
	}
	if ( ! in_array( $p->post_type, sgnl_chat_index_types(), true ) ) {
		return false;
	}
	return ! get_post_meta( $p->ID, '_sgnl_chat_exclude', true );
}

/**
 * HTML → lesbarer Text (Absätze bleiben erhalten).
 *
 * @param string $html HTML.
 * @return string
 */
function sgnl_chat_html_to_text( $html ) {
	$html = preg_replace( '#<(script|style|noscript|svg|template|form|button|select)\b[^>]*>.*?</\1>#is', ' ', (string) $html );
	// Links behalten ihre Adresse, damit der Assistent darauf verweisen kann
	$html = preg_replace_callback( '#<a\b[^>]*href=("|\')([^"\']+)\1[^>]*>(.*?)</a>#is', function ( $m ) {
		$label = trim( wp_strip_all_tags( $m[3] ) );
		$href  = html_entity_decode( $m[2], ENT_QUOTES, 'UTF-8' );
		if ( '' === $label || 0 === strpos( $href, '#' ) || 0 === stripos( $href, 'javascript:' ) ) {
			return $label;
		}
		if ( 0 === strpos( $href, '/' ) && 0 !== strpos( $href, '//' ) ) {
			$href = home_url( $href );
		}
		return $label . ' (' . $href . ')';
	}, $html );
	$html = preg_replace( '#<(br|/p|/div|/li|/h[1-6]|/tr|/table|/section|/article|/figure|/blockquote|/ul|/ol|hr)\b[^>]*>#i', "$0\n", $html );
	$html = preg_replace( '#</t[dh]>#i', ' | ', $html );
	$html = preg_replace( '#<li\b[^>]*>#i', '- ', $html );
	$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$text = preg_replace( "/[ \t\x{00A0}]+/u", ' ', $text );
	$text = preg_replace( "/ *\n */", "\n", $text );
	$text = preg_replace( "/\n{3,}/", "\n\n", $text );
	return trim( $text );
}

/**
 * Text in Abschnitte zerlegen.
 *
 * @param string $text Text.
 * @return string[]
 */
function sgnl_chat_chunks( $text ) {
	$paras  = preg_split( "/\n+/", $text );
	$chunks = array();
	$cur    = '';
	foreach ( $paras as $p ) {
		$p = trim( $p );
		if ( '' === $p ) {
			continue;
		}
		while ( mb_strlen( $p ) > SGNL_CHAT_CHUNK ) { // sehr lange Absätze teilen
			if ( '' !== $cur ) {
				$chunks[] = $cur;
				$cur      = '';
			}
			$cut      = mb_strrpos( mb_substr( $p, 0, SGNL_CHAT_CHUNK ), ' ' );
			$cut      = $cut ? $cut : SGNL_CHAT_CHUNK;
			$chunks[] = mb_substr( $p, 0, $cut );
			$p        = trim( mb_substr( $p, $cut ) );
		}
		if ( '' !== $cur && mb_strlen( $cur ) + mb_strlen( $p ) + 1 > SGNL_CHAT_CHUNK ) {
			$chunks[] = $cur;
			// etwas Überlappung, damit Zusammenhänge nicht verloren gehen
			$tail = mb_substr( $cur, -200 );
			$sp   = mb_strpos( $tail, ' ' );
			$cur  = ( false !== $sp ? mb_substr( $tail, $sp + 1 ) : $tail ) . "\n" . $p;
		} else {
			$cur = '' === $cur ? $p : $cur . "\n" . $p;
		}
	}
	if ( '' !== trim( $cur ) ) {
		$chunks[] = $cur;
	}
	return $chunks;
}

/**
 * Text eines Termins.
 *
 * @param WP_Post $p Termin.
 * @return array [ title, url, text ] oder leer, wenn zu alt.
 */
function sgnl_chat_event_doc( $p ) {
	if ( ! function_exists( 'sgnl_event_get' ) ) {
		return array();
	}
	$e = sgnl_event_get( $p );
	if ( ! $e['start'] || $e['last'] < wp_date( 'Y-m-d', time() - YEAR_IN_SECONDS ) ) {
		return array();
	}
	$fmt  = function ( $d ) {
		return wp_date( 'D, d.m.Y', strtotime( $d . ' 12:00:00' ) );
	};
	$when = $fmt( $e['start'] ) . ( $e['end'] && $e['end'] !== $e['start'] ? ' bis ' . $fmt( $e['end'] ) : '' );
	if ( $e['start_time'] ) {
		$when .= ', ' . $e['start_time'] . ( $e['end_time'] ? '–' . $e['end_time'] : '' ) . ' Uhr';
	}
	$lines = array( 'Termin: ' . $e['title'], 'Datum: ' . $when . ( $e['past'] ? ' (vorbei)' : '' ) );
	if ( $e['cats'] ) {
		$lines[] = 'Art: ' . implode( ', ', wp_list_pluck( $e['cats'], 'name' ) );
	}
	foreach ( array( 'ort' => 'Ort', 'bahn' => 'Bahn', 'team' => 'Mannschaft', 'ausschreibung' => 'Ausschreibung', 'meldeuebersicht' => 'Meldeübersicht', 'meldeergebnis' => 'Meldeergebnis', 'livetiming' => 'Live-Timing', 'ergebnis' => 'Ergebnisse', 'protokoll' => 'Protokoll' ) as $k => $label ) {
		if ( ! empty( $e[ $k ] ) ) {
			$lines[] = $label . ': ' . $e[ $k ];
		}
	}
	$desc = sgnl_chat_html_to_text( $p->post_content );
	if ( '' !== $desc ) {
		$lines[] = $desc;
	}
	$url = function_exists( 'sgnl_events_plan_url' ) ? sgnl_events_plan_url() : home_url( '/terminplan/' );
	return array( 'Termin: ' . $e['title'] . ' (' . $when . ')', $url, implode( "\n", $lines ) );
}

/**
 * Einen Inhalt (neu) indexieren.
 *
 * @param int|WP_Post $post Inhalt.
 * @return int Anzahl Abschnitte.
 */
function sgnl_chat_index_post( $post ) {
	global $wpdb;
	$p = get_post( $post );
	if ( ! $p ) {
		return 0;
	}
	$wpdb->delete( sgnl_chat_table( 'index' ), array( 'post_id' => $p->ID ) );
	if ( ! sgnl_chat_indexable( $p ) ) {
		return 0;
	}
	if ( 'sgnl_event' === $p->post_type ) {
		$doc = sgnl_chat_event_doc( $p );
		if ( ! $doc ) {
			return 0;
		}
		list( $title, $url, $text ) = $doc;
		$kind = 'termin';
	} else {
		$title = html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' );
		$url   = get_permalink( $p );
		$kind  = 'page' === $p->post_type ? 'seite' : ( 'post' === $p->post_type ? 'beitrag' : $p->post_type );
		// Fertig dargestellt – Blöcke wie Trainingszeiten, Tabellen oder Personen liefern ihren Inhalt mit
		$GLOBALS['post'] = $p; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		setup_postdata( $p );
		$html = do_shortcode( do_blocks( $p->post_content ) );
		wp_reset_postdata();
		$text = sgnl_chat_html_to_text( $html );
		if ( 'post' === $p->post_type ) {
			$text = 'Veröffentlicht am ' . get_the_date( 'd.m.Y', $p ) . "\n" . $text;
		}
	}
	if ( mb_strlen( trim( $text ) ) < 20 ) {
		return 0;
	}
	$n = 0;
	foreach ( sgnl_chat_chunks( $text ) as $i => $chunk ) {
		$wpdb->insert( sgnl_chat_table( 'index' ), array(
			'post_id'  => $p->ID,
			'chunk'    => $i,
			'kind'     => $kind,
			'title'    => mb_substr( $title, 0, 500 ),
			'url'      => mb_substr( (string) $url, 0, 500 ),
			'content'  => $chunk,
			'modified' => current_time( 'mysql', true ),
		) );
		$n++;
	}
	return $n;
}

/**
 * IDs aller Inhalte für den Index.
 *
 * @return int[]
 */
function sgnl_chat_index_ids() {
	$types = sgnl_chat_index_types();
	if ( post_type_exists( 'sgnl_event' ) ) {
		$types[] = 'sgnl_event';
	}
	return array_map( 'intval', get_posts( array(
		'post_type'        => $types,
		'post_status'      => 'publish',
		'posts_per_page'   => -1,
		'fields'           => 'ids',
		'orderby'          => 'ID',
		'order'            => 'ASC',
		'has_password'     => false,
		'suppress_filters' => true,
	) ) );
}

/**
 * Alles neu indexieren (direkt).
 *
 * @return array [ posts, chunks ]
 */
function sgnl_chat_index_all() {
	global $wpdb;
	$ids = sgnl_chat_index_ids();
	$wpdb->query( 'TRUNCATE TABLE ' . sgnl_chat_table( 'index' ) ); // phpcs:ignore
	$chunks = 0;
	foreach ( $ids as $id ) {
		$chunks += sgnl_chat_index_post( $id );
	}
	update_option( 'sgnl_chat_index_info', array( 'time' => time(), 'posts' => count( $ids ), 'chunks' => $chunks ), false );
	delete_option( 'sgnl_chat_index_pending' );
	return array( count( $ids ), $chunks );
}

/** Im Hintergrund neu indexieren (in Paketen über WP-Cron). */
function sgnl_chat_index_start() {
	update_option( 'sgnl_chat_index_queue', sgnl_chat_index_ids(), false );
	update_option( 'sgnl_chat_index_run', array( 'started' => time(), 'chunks' => 0 ), false );
	delete_option( 'sgnl_chat_index_pending' );
	if ( ! wp_next_scheduled( 'sgnl_chat_index_batch' ) ) {
		wp_schedule_single_event( time() + 5, 'sgnl_chat_index_batch' );
	}
}

add_action( 'sgnl_chat_index_batch', function () {
	global $wpdb;
	$queue = (array) get_option( 'sgnl_chat_index_queue', array() );
	$run   = (array) get_option( 'sgnl_chat_index_run', array( 'started' => time(), 'chunks' => 0 ) );
	$until = microtime( true ) + 20;
	while ( $queue && microtime( true ) < $until ) {
		$run['chunks'] = (int) $run['chunks'] + sgnl_chat_index_post( (int) array_shift( $queue ) );
	}
	if ( $queue ) {
		update_option( 'sgnl_chat_index_queue', $queue, false );
		update_option( 'sgnl_chat_index_run', $run, false );
		wp_schedule_single_event( time() + 5, 'sgnl_chat_index_batch' );
		return;
	}
	// Reste von gelöschten Inhalten entfernen
	$ids = sgnl_chat_index_ids();
	if ( $ids ) {
		$wpdb->query( 'DELETE FROM ' . sgnl_chat_table( 'index' ) . ' WHERE post_id NOT IN (' . implode( ',', array_map( 'intval', $ids ) ) . ')' ); // phpcs:ignore
	}
	delete_option( 'sgnl_chat_index_queue' );
	delete_option( 'sgnl_chat_index_run' );
	update_option( 'sgnl_chat_index_info', array(
		'time'   => time(),
		'posts'  => count( $ids ),
		'chunks' => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . sgnl_chat_table( 'index' ) ), // phpcs:ignore
	), false );
} );

// Nach der Aktivierung: beim ersten Aufruf starten
add_action( 'init', function () {
	if ( get_option( 'sgnl_chat_index_pending' ) ) {
		sgnl_chat_index_start();
	}
}, 99 );

// Änderungen sofort nachziehen
add_action( 'save_post', function ( $id, $post ) {
	if ( wp_is_post_revision( $id ) || wp_is_post_autosave( $id ) || ( defined( 'WP_IMPORTING' ) && WP_IMPORTING ) ) {
		return;
	}
	if ( 'sgnl_event' === $post->post_type || in_array( $post->post_type, sgnl_chat_index_types(), true ) ) {
		// Erst nach allen anderen Speicher-Aktionen (Termin-Felder werden in save_post gespeichert)
		add_action( 'shutdown', function () use ( $id ) {
			sgnl_chat_index_post( $id );
		} );
	}
}, 99, 2 );
add_action( 'deleted_post', function ( $id ) {
	global $wpdb;
	$wpdb->delete( sgnl_chat_table( 'index' ), array( 'post_id' => (int) $id ) );
} );

/* =========================================================================
 * Suche
 * ====================================================================== */

/**
 * Suchbegriffe aus einer Frage.
 *
 * @param string $q Frage.
 * @return string[]
 */
function sgnl_chat_terms( $q ) {
	static $stop = null;
	if ( null === $stop ) {
		$stop = array_flip( explode( ' ', 'aber alle allem allen aller alles als also am an ander andere anderem anderen anderer anderes auch auf aus bei bin bis bist bitte da damit dann das dass dein deine dem den denn der des dich die dies diese diesem diesen dieser dieses dir doch dort du durch ein eine einem einen einer eines einmal er es etwas euch euer eure für gibt gab hab habe haben hat hatte hätte hallo hier hin ich ihr ihre im in ist ja jemand kann kannst kein keine können könnte man mal mehr mein meine mich mir mit muss möchte nach nicht noch nun nur ob oder ohne sehr sein seine sich sie sind so soll sollte über um und uns unser unsere unter viel vom von vor war waren was weil welche welcher welches wenn wer werde werden wie wieder will wir wird wo woher wohin wann warum wurde würde zu zum zur sgnl neptun lampertheim verein vereins danke gerne guten tag morgen abend' ) );
	}
	$q     = mb_strtolower( wp_strip_all_tags( (string) $q ) );
	$words = preg_split( '/[^\p{L}\p{N}]+/u', $q, -1, PREG_SPLIT_NO_EMPTY );
	$out   = array();
	foreach ( $words as $w ) {
		if ( mb_strlen( $w ) < 3 && ! ctype_digit( $w ) ) {
			continue;
		}
		if ( isset( $stop[ $w ] ) ) {
			continue;
		}
		$out[ $w ] = true;
	}
	return array_slice( array_keys( $out ), 0, 12 );
}

/**
 * Wortstamm (sehr einfach: häufige deutsche Endungen abschneiden).
 *
 * @param string $w Wort.
 * @return string
 */
function sgnl_chat_stem( $w ) {
	if ( mb_strlen( $w ) > 6 ) {
		$w = preg_replace( '/(ungen|innen|en|er|es|ern|em|n|e|s)$/u', '', $w );
	}
	return $w;
}

/**
 * Passende Abschnitte zu einer Frage.
 *
 * @param string $q     Frage (ggf. mit vorheriger Frage zusammen).
 * @param int    $limit Anzahl.
 * @return array[] { title, url, content, kind, score }
 */
function sgnl_chat_search( $q, $limit = 6 ) {
	global $wpdb;
	$terms = sgnl_chat_terms( $q );
	if ( ! $terms ) {
		return array();
	}
	$t     = sgnl_chat_table( 'index' );
	$parts = array();
	foreach ( $terms as $w ) {
		$s = sgnl_chat_stem( $w );
		$s = preg_replace( '/[+\-<>()~*"@]+/', '', $s );
		if ( mb_strlen( $s ) >= 3 ) {
			$parts[] = $s . '*';
		}
	}
	$rows = array();
	if ( $parts ) {
		$bool = implode( ' ', $parts );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, post_id, title, url, content, kind, MATCH(title,content) AGAINST (%s IN BOOLEAN MODE) AS score FROM $t WHERE MATCH(title,content) AGAINST (%s IN BOOLEAN MODE) ORDER BY score DESC LIMIT %d", $bool, $bool, $limit * 4 ), ARRAY_A ); // phpcs:ignore
	}
	if ( ! $rows ) { // Ersatz: LIKE (z. B. wenn die Volltextsuche nichts findet)
		$where = array();
		$args  = array();
		foreach ( array_slice( $terms, 0, 4 ) as $w ) {
			$where[] = '(title LIKE %s OR content LIKE %s)';
			$like    = '%' . $wpdb->esc_like( sgnl_chat_stem( $w ) ) . '%';
			$args[]  = $like;
			$args[]  = $like;
		}
		$args[] = $limit * 4;
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT id, post_id, title, url, content, kind, 1 AS score FROM $t WHERE " . implode( ' OR ', $where ) . ' LIMIT %d', $args ), ARRAY_A ); // phpcs:ignore
	}
	// Nachbewerten: Treffer im Titel und Anzahl getroffener Begriffe zählen mehr; vergangene Termine weniger
	foreach ( $rows as &$r ) {
		$hay   = mb_strtolower( $r['title'] . ' ' . $r['content'] );
		$title = mb_strtolower( $r['title'] );
		$hits  = 0;
		$th    = 0;
		foreach ( $terms as $w ) {
			$s = sgnl_chat_stem( $w );
			if ( false !== mb_strpos( $hay, $s ) ) {
				$hits++;
			}
			if ( false !== mb_strpos( $title, $s ) ) {
				$th++;
			}
		}
		$r['score'] = (float) $r['score'] + $hits * 2 + $th * 3;
		if ( 'termin' === $r['kind'] && false !== strpos( $r['content'], '(vorbei)' ) ) {
			$r['score'] *= 0.6;
		}
	}
	unset( $r );
	usort( $rows, function ( $a, $b ) {
		return $b['score'] <=> $a['score'];
	} );
	// höchstens zwei Abschnitte je Seite
	$out = array();
	$per = array();
	foreach ( $rows as $r ) {
		$pid = (int) $r['post_id'];
		if ( ( $per[ $pid ] ?? 0 ) >= 2 ) {
			continue;
		}
		$per[ $pid ] = ( $per[ $pid ] ?? 0 ) + 1;
		$out[]       = $r;
		if ( count( $out ) >= $limit ) {
			break;
		}
	}
	return $out;
}
