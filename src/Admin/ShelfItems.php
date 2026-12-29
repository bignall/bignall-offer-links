<?php
/**
 * Recommendation Shelf items on the Offer Links list and edit screen: which items use a link, and
 * "Create Recommendation Shelf item". Only while Recommendation Shelf is active.
 *
 * @package BignallOL
 */

declare(strict_types=1);

namespace BignallOL\Admin;

use BignallOL\Links;
use BignallOL\Shelf;
use WP_Post;

final class ShelfItems {

	private const ACTION = 'bignall_ol_create_shelf_item';
	private const COLUMN = 'bignall_ol_shelf';

	public static function init(): void {
		add_filter( 'manage_' . Links::POST_TYPE . '_posts_columns', array( self::class, 'columns' ), 20 );
		add_action( 'manage_' . Links::POST_TYPE . '_posts_custom_column', array( self::class, 'column' ), 10, 2 );
		add_action( 'add_meta_boxes_' . Links::POST_TYPE, array( self::class, 'metaBox' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * @param array<string, string> $cols Columns.
	 * @return array<string, string>
	 */
	public static function columns( array $cols ): array {
		if ( ! Shelf::active() ) {
			return $cols;
		}
		$new = array();
		foreach ( $cols as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'bignall_ol_network' === $key ) {
				$new[ self::COLUMN ] = __( 'Recommendation Shelf item', 'bignall-offer-links' );
			}
		}
		return $new;
	}

	public static function column( string $col, int $post_id ): void {
		if ( self::COLUMN !== $col || ! Shelf::active() ) {
			return;
		}
		$items = Shelf::itemsFor( $post_id );
		if ( $items ) {
			echo implode( '<br>', array_map( array( self::class, 'itemLink' ), $items ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in itemLink().
		} elseif ( self::canCreate( $post_id ) ) {
			printf(
				'<a href="%s">%s<span class="screen-reader-text"> %s</span></a>',
				esc_url( self::createUrl( $post_id ) ),
				esc_html__( 'Create item', 'bignall-offer-links' ),
				/* translators: %s: link name */
				esc_html( sprintf( __( 'from %s', 'bignall-offer-links' ), self::title( $post_id ) ) )
			);
		} else {
			echo '&mdash;';
		}
	}

	public static function metaBox(): void {
		if ( Shelf::active() ) {
			add_meta_box( 'bignall_ol_shelf', __( 'Recommendation Shelf', 'bignall-offer-links' ), array( self::class, 'renderBox' ), null, 'side' );
		}
	}

	public static function renderBox( WP_Post $post ): void {
		$items = Shelf::itemsFor( $post->ID );
		if ( $items ) {
			echo '<p>' . esc_html( _n( 'This link is used by:', 'This link is used by these items:', count( $items ), 'bignall-offer-links' ) ) . '</p><p>'
				. implode( '<br>', array_map( array( self::class, 'itemLink' ), $items ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in itemLink().
		} elseif ( self::canCreate( $post->ID ) ) {
			printf(
				'<p><a class="button" href="%s">%s</a></p><p class="description">%s</p>',
				esc_url( self::createUrl( $post->ID ) ),
				esc_html__( 'Create Recommendation Shelf item', 'bignall-offer-links' ),
				esc_html__( 'Makes a draft with this link and its saved name, short description and categories, and opens it. If you’ve changed anything here, update the link first.', 'bignall-offer-links' )
			);
		} else {
			echo '<p>' . esc_html__( 'Once this link is published, you can make a Recommendation Shelf item from it here.', 'bignall-offer-links' ) . '</p>';
		}
	}

	private static function canCreate( int $post_id ): bool {
		return 'publish' === get_post_status( $post_id ) && current_user_can( 'edit_post', $post_id );
	}

	private static function createUrl( int $post_id ): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . self::ACTION . '&link=' . $post_id ), self::ACTION . $post_id );
	}

	private static function title( int $post_id ): string {
		$title = (string) get_post_field( 'post_title', $post_id, 'raw' );
		return '' !== $title ? $title : __( '(no title)', 'bignall-offer-links' );
	}

	/** An item's name, linked to its editor, with its status unless it's published. Escaped. */
	private static function itemLink( int $item_id ): string {
		$url    = (string) get_edit_post_link( $item_id, 'raw' );
		$title  = esc_html( self::title( $item_id ) );
		$status = (string) get_post_status( $item_id );
		$label  = get_post_status_object( $status )->label ?? $status;
		return ( '' !== $url ? '<a href="' . esc_url( $url ) . '">' . $title . '</a>' : $title )
			. ( 'publish' !== $status ? ' <small>(' . esc_html( $label ) . ')</small>' : '' );
	}

	public static function handle(): void {
		$link_id = absint( $_GET['link'] ?? 0 );
		check_admin_referer( self::ACTION . $link_id );
		if ( ! Shelf::active() || Links::POST_TYPE !== get_post_type( $link_id ) || ! current_user_can( 'edit_post', $link_id ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'bignall-offer-links' ), 403 );
		}

		// Clicked twice, or made in another tab: open the one there is.
		$items = Shelf::itemsFor( $link_id );
		if ( $items ) {
			Notices::flash( 'info', __( 'This link already has an item, so here it is.', 'bignall-offer-links' ) );
			$item_id = $items[0];
		} else {
			$item_id = Shelf::createItem( $link_id );
			if ( is_wp_error( $item_id ) ) {
				Notices::flash( 'error', $item_id->get_error_message() );
				wp_safe_redirect( (string) get_edit_post_link( $link_id, 'raw' ) );
				exit;
			}
			/* translators: %s: link name */
			Notices::flash( 'success', sprintf( __( 'Draft item made from “%s”. Add a photo and anything else you like, then publish it.', 'bignall-offer-links' ), self::title( $link_id ) ) );
		}
		wp_safe_redirect( (string) get_edit_post_link( $item_id, 'raw' ) ?: admin_url( 'edit.php?post_type=' . Links::POST_TYPE ) );
		exit;
	}
}
