<?php
/**
 * Mini-Testhelfer (ohne PHPUnit/Composer). Läuft per `wp eval-file tests/run.php`.
 *
 * @package sgnl-chat
 */

$GLOBALS['sgnl_t'] = array( 'pass' => 0, 'fail' => array(), 'section' => '' );

function t_section( $name ) {
	$GLOBALS['sgnl_t']['section'] = $name;
	echo "\n== {$name}\n";
}

function t_ok( $cond, $msg ) {
	if ( $cond ) {
		$GLOBALS['sgnl_t']['pass']++;
		echo "  ok   {$msg}\n";
	} else {
		$GLOBALS['sgnl_t']['fail'][] = $GLOBALS['sgnl_t']['section'] . ': ' . $msg;
		echo "  FAIL {$msg}\n";
	}
}

function t_eq( $actual, $expected, $msg ) {
	$ok = $actual === $expected;
	t_ok( $ok, $msg . ( $ok ? '' : ' – erwartet ' . var_export( $expected, true ) . ', erhalten ' . var_export( $actual, true ) ) );
}

function t_has( $haystack, $needle, $msg ) {
	t_ok( false !== strpos( (string) $haystack, (string) $needle ), $msg );
}

function t_not( $haystack, $needle, $msg ) {
	t_ok( false === strpos( (string) $haystack, (string) $needle ), $msg );
}

/** Termin anlegen */
