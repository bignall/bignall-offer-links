<?php
/**
 * JVZoo.
 *
 * JVZoo's API (https://api.jvzoo.com/docs/) is vendor-side only: it lists a vendor's own
 * products and their affiliates, but nothing an affiliate is approved to promote and no
 * affiliate links. So JVZoo links are imported by pasting them:
 *
 *     https://www.jvzoo.com/c/<affiliate id>/<product id>   (also jvz1.com … jvz9.com)
 *
 * Nothing is ever requested from JVZoo: everything here is read from the pasted address. The name
 * is typed by the user, or is "JVZoo product <id>" until they rename the link. Sub-IDs are passed as
 * JVZoo's tracking ID, `?tid=`, so they show up in JVZoo's affiliate stats.
 *
 * @package BignallOL
 */

declare(strict_types=1);

namespace BignallOL\Sources\JVZoo;

use BignallOL\Sources\Offer;
use BignallOL\Sources\Source;

final class JVZooSource implements Source {

	public const SLUG = 'jvzoo';

	private const MAX_TID_LENGTH = 100;

	public function slug(): string {
		return self::SLUG;
	}

	public function label(): string {
		return 'JVZoo';
	}

	public function hasOfferApi(): bool {
		return false;
	}

	public function canListOffers(): bool {
		return false;
	}

	public function listOffers( bool $fresh = false ): array|\WP_Error {
		return new \WP_Error( 'bignall_ol_jvzoo_no_listing', __( "JVZoo's API can't list the products you promote. Paste your JVZoo links instead.", 'bignall-offer-links' ) );
	}

	/**
	 * Parse a JVZoo affiliate link.
	 *
	 * @return array{affiliate: string, product: string}|null
	 */
	public static function parseLink( string $url ): ?array {
		$parts = wp_parse_url( $url );
		$host  = strtolower( (string) ( $parts['host'] ?? '' ) );
		$path  = trim( (string) ( $parts['path'] ?? '' ), '/' );

		if ( ! preg_match( '/^(?:www\.)?(?:jvzoo\.com|jvz[1-9]\.com)$/', $host ) ) {
			return null;
		}
		if ( ! preg_match( '#^c/(\d+)/(\d+)$#', $path, $m ) ) {
			return null;
		}
		return array(
			'affiliate' => $m[1],
			'product'   => $m[2],
		);
	}

	public function offerFromUrl( string $url, string $name = '' ): Offer|\WP_Error|null {
		$link = self::parseLink( $url );
		if ( null === $link ) {
			$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
			if ( preg_match( '/^(?:www\.)?(?:jvzoo\.com|jvz[1-9]\.com)$/', $host ) ) {
				return new \WP_Error( 'bignall_ol_not_affiliate_link', __( 'This is a JVZoo page, not your affiliate link. JVZoo affiliate links look like https://www.jvzoo.com/c/<your affiliate ID>/<product ID>.', 'bignall-offer-links' ) );
			}
			return null;
		}

		return new Offer(
			source: self::SLUG,
			offerId: $link['product'],
			name: '' !== $name ? $name : 'JVZoo product ' . $link['product'],
			affiliateUrl: esc_url_raw( $url ),
		);
	}

	public function applySubId( string $url, string $subid ): string {
		$tid = substr( (string) preg_replace( '/[^A-Za-z0-9_-]/', '', $subid ), 0, self::MAX_TID_LENGTH );
		if ( '' === $tid || null === self::parseLink( $url ) ) {
			return $url;
		}
		return add_query_arg( 'tid', $tid, remove_query_arg( 'tid', $url ) );
	}

	/** Whether a name is the stand-in used when a link was pasted without one. */
	public static function isStandInName( string $name ): bool {
		return 1 === preg_match( '/^JVZoo product \d+$/', $name );
	}
}
