<?php
/**
 * Data migrations, run by WP Foundation on upgrade.
 *
 * @package BignallOL
 */

declare(strict_types=1);

namespace BignallOL;

use BignallOL\Vendor\Bignall\WPFoundation\Plugin;

final class Migrations {

	/**
	 * 0.7.1: until then, each save on the edit screen escaped the short description once more, so
	 * "don't" became "don&#039;t", then "don&amp;#039;t". Put the characters back.
	 */
	public static function repairDescriptions(): void {
		global $wpdb;

		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_excerpt FROM {$wpdb->posts} WHERE post_type = %s AND post_excerpt LIKE %s", Links::POST_TYPE, '%' . $wpdb->esc_like( '&' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( $rows as $row ) {
			$fixed = self::unescape( (string) $row->post_excerpt );
			if ( $fixed === $row->post_excerpt ) {
				continue;
			}
			// Anything that's a tag again goes through the same check as a saved description. When that
			// only escapes a & or <, and removes nothing, keep the text as it was typed.
			$safe  = wp_kses_post( $fixed );
			$fixed = htmlspecialchars_decode( $safe, ENT_QUOTES ) === $fixed ? $fixed : $safe;
			$wpdb->update( $wpdb->posts, array( 'post_excerpt' => $fixed ), array( 'ID' => (int) $row->ID ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			clean_post_cache( (int) $row->ID );
		}
	}

	/**
	 * Undo repeated escaping. Only text with something nobody types, such as &#039; or &amp;amp;, is
	 * changed: a single &amp; or &lt; may be meant.
	 */
	public static function unescape( string $text ): string {
		if ( ! preg_match( '/&(amp;)*(#0*39|quot);|&(amp;)+(amp|lt|gt);/', $text ) ) {
			return $text;
		}
		for ( $i = 0; $i < 50; $i++ ) {
			$next = htmlspecialchars_decode( $text, ENT_QUOTES );
			if ( $next === $text ) {
				break;
			}
			$text = $next;
		}
		return $text;
	}

	/**
	 * 0.2.0: destinations are no longer built from a stored affiliate ID at click time; every
	 * link stores its real affiliate URL (as WarriorPlus's API returns it). Bake the URLs
	 * 0.1.0 would have built into each link, then drop the old setting and options.
	 */
	public static function storeBuiltDestinations( Plugin $plugin ): void {
		$settings = get_option( Settings::OPTION );
		$aff_id   = is_array( $settings ) ? (string) ( $settings['wp_affiliate_id'] ?? '' ) : '';

		if ( '' !== $aff_id ) {
			$ids = get_posts(
				array(
					'post_type'   => Links::POST_TYPE,
					'post_status' => 'any',
					'numberposts' => -1,
					'fields'      => 'ids',
					'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery
						array( 'key' => Links::META['source'], 'value' => 'warriorplus' ),
					),
				)
			);
			foreach ( $ids as $id ) {
				$code = Links::meta( (int) $id, 'offer_id' );
				if ( preg_match( '/^[a-z0-9]+$/i', $code ) ) {
					update_post_meta( (int) $id, Links::META['target_url'], 'https://warriorplus.com/o2/a/' . $code . '/' . rawurlencode( $aff_id ) );
				}
			}
		}

		if ( is_array( $settings ) ) {
			unset( $settings['wp_affiliate_id'] );
			update_option( Settings::OPTION, $settings );
		}
		delete_option( 'bignall_ol_db_version' );
		delete_option( 'bignall_ol_flush_rewrites' );
	}
}
