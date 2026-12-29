<?php
/**
 * Test bootstrap: Composer's autoloader plus the few WordPress functions plain-PHP tests reach.
 *
 * @package BignallOL
 */

declare(strict_types=1);

require dirname( __DIR__ ) . '/vendor/autoload.php';

foreach ( array( 'MINUTE_IN_SECONDS' => 60, 'HOUR_IN_SECONDS' => 3600, 'DAY_IN_SECONDS' => 86400, 'WEEK_IN_SECONDS' => 604800, 'KB_IN_BYTES' => 1024 ) as $name => $value ) {
	defined( $name ) || define( $name, $value );
}

if ( ! function_exists( 'wp_parse_url' ) ) {
	/** @return mixed */
	function wp_parse_url( $url, $component = -1 ) {
		return parse_url( $url, $component );
	}

	/** @return mixed */
	function map_deep( $value, $callback ) {
		return is_array( $value ) ? array_map( static fn ( $v ) => map_deep( $v, $callback ), $value ) : $callback( $value );
	}

	function is_serialized( $data ): bool {
		return is_string( $data ) && 1 === preg_match( '/^(?:[aOCE]:\d+:.*\}|s:\d+:".*";|[bid]:[0-9.E+-]+;|N;)$/s', trim( $data ) );
	}

	function esc_url_raw( $url ): string {
		return (string) $url;
	}

	function sanitize_text_field( $text ): string {
		return trim( strip_tags( (string) $text ) );
	}
}
