<?php
/**
 * Offer Links → Networks: the affiliate domains field on WordPress's own term screens.
 *
 * @package BignallOL
 */

declare(strict_types=1);

namespace BignallOL\Admin;

use BignallOL\Links;
use BignallOL\Networks;

final class NetworksPage {

	private const NONCE = 'bignall_ol_save_network';

	public static function init(): void {
		$tax = Networks::TAXONOMY;
		add_action( $tax . '_pre_add_form', array( self::class, 'intro' ) );
		add_action( $tax . '_add_form_fields', array( self::class, 'addField' ) );
		add_action( $tax . '_edit_form_fields', array( self::class, 'editField' ) );
		add_action( 'created_' . $tax, array( self::class, 'save' ) );
		add_action( 'edited_' . $tax, array( self::class, 'save' ) );
		add_filter( 'manage_edit-' . $tax . '_columns', array( self::class, 'columns' ) );
		add_filter( 'manage_' . $tax . '_custom_column', array( self::class, 'column' ), 10, 3 );
	}

	public static function url(): string {
		return admin_url( 'edit-tags.php?taxonomy=' . Networks::TAXONOMY . '&post_type=' . Links::POST_TYPE );
	}

	public static function intro(): void {
		echo '<p>' . esc_html__( 'A link gets its network from its affiliate URL. You can also choose the network yourself when you edit a link.', 'bignall-offer-links' ) . '</p>';
	}

	private static function help(): string {
		return __( 'Links to these domains, and their subdomains, are put in this network. Separate them with spaces, commas or new lines. Links you put in a network yourself stay where they are.', 'bignall-offer-links' );
	}

	private static function textarea( string $value ): void {
		wp_nonce_field( self::NONCE, 'bignall_ol_network_nonce', false );
		printf(
			'<textarea name="bignall_ol_domains" id="bignall_ol_domains" rows="5" cols="40" class="large-text code" placeholder="example.com">%s</textarea><p class="description">%s</p>',
			esc_textarea( $value ),
			esc_html( self::help() )
		);
	}

	public static function addField(): void {
		echo '<div class="form-field"><label for="bignall_ol_domains">' . esc_html__( 'Affiliate domains', 'bignall-offer-links' ) . '</label>';
		self::textarea( '' );
		echo '</div>';
	}

	public static function editField( \WP_Term $term ): void {
		echo '<tr class="form-field"><th scope="row"><label for="bignall_ol_domains">' . esc_html__( 'Affiliate domains', 'bignall-offer-links' ) . '</label></th><td>';
		self::textarea( implode( "\n", Networks::domains( $term->term_id ) ) );
		echo '</td></tr>';
	}

	public static function save( int $term_id ): void {
		// Quick Edit and other code don't send the field: leave the domains alone.
		if ( ! isset( $_POST['bignall_ol_domains'], $_POST['bignall_ol_network_nonce'] )
			|| ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['bignall_ol_network_nonce'] ) ), self::NONCE )
			|| ! current_user_can( 'edit_term', $term_id ) ) {
			return;
		}
		$domains = Networks::parseDomains( sanitize_textarea_field( wp_unslash( $_POST['bignall_ol_domains'] ) ) );
		update_term_meta( $term_id, Networks::DOMAINS_META, implode( ' ', $domains ) );
		Networks::assignAll();
	}

	/**
	 * @param array<string, string> $cols Columns.
	 * @return array<string, string>
	 */
	public static function columns( array $cols ): array {
		unset( $cols['description'], $cols['slug'] );
		$new = array();
		foreach ( $cols as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'name' === $key ) {
				$new['bignall_ol_domains'] = __( 'Affiliate domains', 'bignall-offer-links' );
			}
		}
		return $new;
	}

	public static function column( string $html, string $col, int $term_id ): string {
		if ( 'bignall_ol_domains' !== $col ) {
			return $html;
		}
		$domains = Networks::domains( $term_id );
		if ( ! $domains ) {
			return '&mdash;';
		}
		$more = count( $domains ) - 4;
		$text = implode( ', ', array_slice( $domains, 0, 4 ) );
		if ( $more > 0 ) {
			/* translators: 1: list of domains, 2: how many more there are */
			$text = sprintf( __( '%1$s and %2$d more', 'bignall-offer-links' ), $text, $more );
		}
		return esc_html( $text );
	}
}
