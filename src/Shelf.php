<?php
/**
 * Everything asked of Bignall Recommendation Shelf: whether it's running, which of its items use
 * an offer link, and making an item from a link.
 *
 * @package BignallOL
 */

declare(strict_types=1);

namespace BignallOL;

use BignallRS\Items;
use BignallRS\Stores;
use WP_Error;

final class Shelf {

	private const ITEM_STATUSES = array( 'publish', 'future', 'draft', 'pending', 'private' );

	/** @var array<int, list<int>>|null Link ID => items that use it, for this request. */
	private static ?array $items = null;

	/** Recommendation Shelf is running. Ask from init onwards: it may load after this plugin. */
	public static function active(): bool {
		return defined( 'BIGNALL_RS_FILE' ) && class_exists( Items::class ) && class_exists( Stores::class );
	}

	/** @return list<int> Items that use a link, in any status but trash. */
	public static function itemsFor( int $link_id ): array {
		if ( ! self::active() ) {
			return array();
		}
		if ( null === self::$items ) {
			self::$items = array();
			$posts       = get_posts(
				array(
					'post_type'              => Items::POST_TYPE,
					'post_status'            => self::ITEM_STATUSES,
					'numberposts'            => -1,
					'meta_key'               => Items::META, // phpcs:ignore WordPress.DB.SlowDBQuery
					'orderby'                => 'ID',
					'order'                  => 'ASC',
					'update_post_term_cache' => false,
				)
			);
			foreach ( $posts as $post ) {
				foreach ( Items::links( $post->ID ) as $entry ) {
					if ( $entry['alc'] > 0 && ! in_array( $post->ID, self::$items[ $entry['alc'] ] ?? array(), true ) ) {
						self::$items[ $entry['alc'] ][] = $post->ID;
					}
				}
			}
		}
		return self::$items[ $link_id ] ?? array();
	}

	/**
	 * Make a draft item from a link: its name, short description, categories and the cloaked link.
	 *
	 * @return int|WP_Error Item ID.
	 */
	public static function createItem( int $link_id ): int|WP_Error {
		$link = get_post( $link_id );
		if ( ! self::active() || ! $link || Links::POST_TYPE !== $link->post_type ) {
			return new WP_Error( 'bignall_ol_no_shelf', __( 'That link or Recommendation Shelf isn’t available.', 'bignall-offer-links' ) );
		}
		if ( 'publish' !== $link->post_status ) {
			return new WP_Error( 'bignall_ol_unpublished', __( 'Publish the link first. Recommendation Shelf only shows published links.', 'bignall-offer-links' ) );
		}
		$source = self::sourceFor( $link_id );
		if ( is_wp_error( $source ) ) {
			return $source;
		}

		$item_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => Items::POST_TYPE,
					'post_status'  => 'draft',
					'post_title'   => $link->post_title,
					'post_excerpt' => $link->post_excerpt,
				)
			),
			true
		);
		if ( is_wp_error( $item_id ) ) {
			return $item_id;
		}
		Items::saveLinks( $item_id, array( $source => array( 'url' => '', 'alc' => $link_id ) ) );

		$terms      = get_the_terms( $link_id, Links::TAXONOMY );
		$categories = array();
		$paired     = current_user_can( 'manage_categories' ) ? null : ShelfSync::categoryPairs();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			if ( null !== $paired && ! isset( $paired[ $term->term_id ] ) ) {
				continue; // It would need a new item category, which this user can't add.
			}
			$category = ShelfSync::shelfCategory( $term->term_id );
			if ( ! is_wp_error( $category ) ) {
				$categories[] = $category;
			}
		}
		if ( $categories ) {
			wp_set_object_terms( $item_id, $categories, Items::TAXONOMY );
		}

		// Affiliate Tools marks the items it makes from offers, so importing the same offer there
		// finds this item instead of making a second one.
		if ( class_exists( 'BignallRSAffiliateTools\OfferImport' ) ) {
			update_post_meta( $item_id, \BignallRSAffiliateTools\OfferImport::META_LINK, $link_id );
		}
		self::$items = null;

		/**
		 * After a Recommendation Shelf item is made from an offer link.
		 *
		 * @param int $item_id Item ID.
		 * @param int $link_id Offer link ID.
		 */
		do_action( 'bignall_ol_shelf_item_created', $item_id, $link_id );
		return $item_id;
	}

	/**
	 * The link source an item should list a link under: the one that goes with the link's network,
	 * or else one that has the link's domain. Added from the network when there isn't one.
	 *
	 * @return string|WP_Error Link source ID.
	 */
	private static function sourceFor( int $link_id ): string|WP_Error {
		$url     = Links::meta( $link_id, 'target_url' );
		$network = Networks::of( $link_id );
		$paired  = $network ? ( ShelfSync::networkPairs()[ $network->term_id ] ?? '' ) : '';
		$source  = '' !== $paired ? Stores::find( $paired ) : null;
		if ( $source && Items::hostAllowed( $source, $url ) ) {
			return $paired;
		}
		foreach ( Stores::all() as $store ) {
			if ( Stores::domains( $store ) && Items::hostAllowed( $store, $url ) ) {
				return (string) $store['id'];
			}
		}
		if ( $source ) {
			return $paired; // The item's Links tab says which domain to add.
		}
		if ( ! $network ) {
			return new WP_Error( 'bignall_ol_no_network', __( 'This link has no network, so there’s no link source to list it under. Choose a network for it, then try again.', 'bignall-offer-links' ) );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			/* translators: %s: network name */
			return new WP_Error( 'bignall_ol_no_source', sprintf( __( 'Recommendation Shelf has no link source for %s yet. Ask an administrator to add it.', 'bignall-offer-links' ), ShelfSync::plain( $network->name ) ) );
		}
		return ShelfSync::shelfSource( $network->term_id );
	}
}
