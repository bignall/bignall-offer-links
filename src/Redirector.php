<?php
/**
 * Serves /{prefix}/{slug}[/{subid}]/ by redirecting to the affiliate URL.
 *
 * @package BignallOL
 */

declare(strict_types=1);

namespace BignallOL;

final class Redirector {

	public static function init(): void {
		add_action( 'init', array( self::class, 'addRewriteRules' ) );
		add_filter( 'query_vars', array( self::class, 'queryVars' ) );
		add_action( 'template_redirect', array( self::class, 'handle' ), 0 );
	}

	public static function addRewriteRules(): void {
		$prefix = preg_quote( (string) Settings::get( 'prefix' ), '#' );
		add_rewrite_rule( '^' . $prefix . '/([^/]+)/([^/]+)/?$', 'index.php?bignall_ol=$matches[1]&bignall_ol_subid=$matches[2]', 'top' );
		add_rewrite_rule( '^' . $prefix . '/([^/]+)/?$', 'index.php?bignall_ol=$matches[1]', 'top' );
	}

	/**
	 * @param list<string> $vars Public query vars.
	 * @return list<string>
	 */
	public static function queryVars( array $vars ): array {
		$vars[] = 'bignall_ol';
		$vars[] = 'bignall_ol_subid';
		return $vars;
	}

	public static function handle(): void {
		[ $slug, $subid ] = self::requested();
		if ( '' === $slug ) {
			return;
		}

		$post = Links::findBySlug( $slug );
		$url  = $post ? Links::destination( $post->ID, $subid ) : '';
		if ( '' === $url ) {
			self::notFound();
			return;
		}

		if ( Settings::get( 'pass_query' ) ) {
			$url = self::withVisitorQuery( $url );
		}

		if ( Clicks::shouldCount() ) {
			Clicks::record( $post->ID, $subid );
		}

		do_action( 'bignall_ol_before_redirect', $post->ID, $url, $subid );

		$type = (int) Links::meta( $post->ID, 'redirect_type' );
		if ( ! array_key_exists( $type, Settings::redirectTypes() ) ) {
			$type = (int) Settings::get( 'redirect_type' );
		}

		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow', true );
		// wp_redirect, not wp_safe_redirect: affiliate destinations are external by design.
		wp_redirect( esc_url_raw( $url ), $type, 'Bignall Offer Links' ); // phpcs:ignore WordPress.Security.SafeRedirect
		exit;
	}

	/**
	 * The link and sub-ID this request asks for, or empty strings.
	 *
	 * @return array{string, string}
	 */
	private static function requested(): array {
		$slug = (string) get_query_var( 'bignall_ol' );
		if ( '' !== $slug ) {
			return array( $slug, sanitize_text_field( (string) get_query_var( 'bignall_ol_subid' ) ) );
		}
		// With plain permalinks, links shared before 0.7.0 look like ?alc=name&alc_subid=x.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- A public link.
		if ( isset( $_GET['alc'] ) && is_string( $_GET['alc'] ) && get_option( PrefixMigration::MOVED_OPTION ) ) {
			$subid = isset( $_GET['alc_subid'] ) && is_string( $_GET['alc_subid'] ) ? sanitize_text_field( wp_unslash( $_GET['alc_subid'] ) ) : '';
			return array( sanitize_title( wp_unslash( $_GET['alc'] ) ), $subid );
		}
		// phpcs:enable
		return array( '', '' );
	}

	/** The destination with the visitor's own query-string parameters added, such as utm_source. */
	private static function withVisitorQuery( string $url ): string {
		$extra = array();
		foreach ( array_keys( $_GET ) as $key ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A public link.
			$name = sanitize_text_field( (string) $key );
			if ( '' === $name || in_array( $name, array( 'bignall_ol', 'bignall_ol_subid', 'alc', 'alc_subid' ), true ) || ! isset( $_GET[ $key ] ) || ! is_string( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				continue;
			}
			$extra[ rawurlencode( $name ) ] = rawurlencode( sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		return $extra ? add_query_arg( $extra, $url ) : $url;
	}

	/** Render the theme's 404 for unknown or broken links. */
	private static function notFound(): void {
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
	}
}
