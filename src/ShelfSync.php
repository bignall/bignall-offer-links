<?php
/**
 * Matches link categories with Recommendation Shelf's item categories, and networks with its link
 * sources, and copies what's missing from one to the other. Nothing is ever deleted.
 *
 * Once two are matched, the match is kept on this plugin's term, so renaming one doesn't make the
 * next sync add it again.
 *
 * @package BignallOL
 */

declare(strict_types=1);

namespace BignallOL;

use BignallRS\Items;
use BignallRS\Stores;
use WP_Error;
use WP_Term;

final class ShelfSync {

	/** Term meta on a link category: the item category it goes with. */
	private const CATEGORY_META = '_bignall_ol_shelf_category';

	/** Term meta on a network: the link source it goes with. */
	private const SOURCE_META = '_bignall_ol_shelf_source';

	/* ------------------------------ Matching ------------------------------ */

	/** A name as people see it. WordPress stores term names with & as &amp;. */
	public static function plain( string $name ): string {
		return trim( html_entity_decode( $name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/** A name for comparing: "Toys &amp; Games" is "toys and games", "Warrior Plus" is "WarriorPlus". */
	public static function key( string $name ): string {
		$name = mb_strtolower( self::plain( $name ) );
		$key  = (string) preg_replace( '/[^\p{L}\p{M}\p{N}+#]+/u', '', str_replace( '&', 'and', $name ) );
		return '' !== $key ? $key : $name;
	}

	/**
	 * Match two lists one to one: by an earlier match, then by the whole path ("Pets > Toys"),
	 * then by name where only one on each side has it.
	 *
	 * @param array<int|string, string> $ours   ID => path, its names joined by "\n".
	 * @param array<int|string, string> $theirs The same.
	 * @param array<int|string, string> $stored Earlier matches: our ID => their ID.
	 * @return array<int|string, string> Our ID => their ID.
	 */
	public static function pair( array $ours, array $theirs, array $stored = array() ): array {
		$pairs = array();
		foreach ( $stored as $id => $other ) {
			if ( isset( $ours[ $id ], $theirs[ $other ] ) && ! in_array( (string) $other, $pairs, true ) ) {
				$pairs[ $id ] = (string) $other;
			}
		}
		$whole = static fn ( string $path ): string => implode( "\n", array_map( array( self::class, 'key' ), explode( "\n", $path ) ) );
		$last  = static fn ( string $path ): string => self::key( (string) substr( (string) strrchr( "\n" . $path, "\n" ), 1 ) );
		foreach ( array( $whole, $last ) as $by ) {
			$left  = self::byKey( array_diff_key( $ours, $pairs ), $by );
			$right = self::byKey( array_diff_key( $theirs, array_flip( $pairs ) ), $by );
			foreach ( $left as $key => $ids ) {
				if ( 1 === count( $ids ) && 1 === count( $right[ $key ] ?? array() ) ) {
					$pairs[ $ids[0] ] = (string) $right[ $key ][0];
				}
			}
		}
		return $pairs;
	}

	/**
	 * @param array<int|string, string> $paths ID => path.
	 * @param callable(string): string  $by    Path to key.
	 * @return array<string, list<int|string>> Key => IDs.
	 */
	private static function byKey( array $paths, callable $by ): array {
		$out = array();
		foreach ( $paths as $id => $path ) {
			$out[ 'k' . $by( $path ) ][] = $id;
		}
		return $out;
	}

	/**
	 * Domains in $theirs that $ours doesn't cover, itself or through a parent domain.
	 *
	 * @param list<string> $ours   Domains.
	 * @param list<string> $theirs Domains.
	 * @return list<string>
	 */
	public static function missingDomains( array $ours, array $theirs ): array {
		return array_values(
			array_filter(
				$theirs,
				static function ( string $domain ) use ( $ours ): bool {
					foreach ( $ours as $own ) {
						if ( $domain === $own || str_ends_with( $domain, '.' . $own ) ) {
							return false;
						}
					}
					return true;
				}
			)
		);
	}

	/** @return array<int, WP_Term> Every term of a taxonomy by ID. */
	public static function terms( string $taxonomy ): array {
		$terms = get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => false ) );
		return is_array( $terms ) ? array_column( $terms, null, 'term_id' ) : array();
	}

	/**
	 * @param array<int, WP_Term> $terms Terms by ID.
	 * @return array<int, string> ID => path, its names joined by "\n".
	 */
	public static function paths( array $terms ): array {
		$out = array();
		foreach ( $terms as $id => $term ) {
			$names = array();
			$seen  = array();
			while ( $term && ! isset( $seen[ $term->term_id ] ) ) {
				$seen[ $term->term_id ] = true;
				array_unshift( $names, self::plain( $term->name ) );
				$term = $terms[ $term->parent ] ?? null;
			}
			$out[ $id ] = implode( "\n", $names );
		}
		return $out;
	}

	/**
	 * @param array<int, WP_Term> $terms Terms by ID.
	 * @return array<int, string>
	 */
	private static function stored( array $terms, string $meta ): array {
		return array_filter( array_map( static fn ( WP_Term $t ): string => (string) get_term_meta( $t->term_id, $meta, true ), $terms ) );
	}

	/** @return array<int, int> Link category ID => item category ID. */
	public static function categoryPairs(): array {
		$ours = self::terms( Links::TAXONOMY );
		return array_map( 'intval', self::pair( self::paths( $ours ), self::paths( self::terms( Items::TAXONOMY ) ), self::stored( $ours, self::CATEGORY_META ) ) );
	}

	/** @return array<int, string> Network ID => link source ID. By name, then by a domain they share. */
	public static function networkPairs(): array {
		$ours   = Networks::all();
		$stores = array_column( Stores::all(), null, 'id' );
		$pairs  = self::pair( self::paths( $ours ), array_map( static fn ( array $s ): string => (string) $s['name'], $stores ), self::stored( $ours, self::SOURCE_META ) );
		foreach ( array_diff_key( $stores, array_flip( $pairs ) ) as $id => $store ) {
			foreach ( array_diff_key( $ours, $pairs ) as $network => $term ) {
				if ( array_intersect( Networks::domains( $network ), Stores::domains( $store ) ) ) {
					$pairs[ $network ] = (string) $id;
					break;
				}
			}
		}
		return $pairs;
	}

	/** Remember every match there is now, so renaming one side later doesn't lose it. */
	public static function remember( string $kind ): void {
		$meta = 'networks' === $kind ? self::SOURCE_META : self::CATEGORY_META;
		foreach ( 'networks' === $kind ? self::networkPairs() : self::categoryPairs() as $id => $other ) {
			update_term_meta( $id, $meta, wp_slash( (string) $other ) );
		}
	}

	/* ------------------------------ Categories ------------------------------ */

	/** The item category that goes with a link category, added (with its parents) if there isn't one. */
	public static function shelfCategory( int $id ): int|WP_Error {
		$pairs = self::categoryPairs();
		$other = $pairs[ $id ] ?? 0;
		if ( ! $other ) {
			$other = self::copyTerm( $id, Links::TAXONOMY, Items::TAXONOMY, array( self::class, 'shelfCategory' ) );
			if ( is_wp_error( $other ) ) {
				return $other;
			}
		}
		update_term_meta( $id, self::CATEGORY_META, (string) $other );
		return $other;
	}

	/** The link category that goes with an item category, added (with its parents) if there isn't one. */
	public static function linkCategory( int $other ): int|WP_Error {
		$id = (int) array_search( $other, self::categoryPairs(), true );
		if ( ! $id ) {
			$id = self::copyTerm( $other, Items::TAXONOMY, Links::TAXONOMY, array( self::class, 'linkCategory' ) );
			if ( is_wp_error( $id ) ) {
				return $id;
			}
		}
		update_term_meta( $id, self::CATEGORY_META, (string) $other );
		return $id;
	}

	/** @param callable(int): (int|WP_Error) $parent Finds or adds the parent on the other side. */
	private static function copyTerm( int $id, string $from, string $to, callable $parent ): int|WP_Error {
		$term = get_term( $id, $from );
		if ( ! $term instanceof WP_Term ) {
			return new WP_Error( 'bignall_ol_no_term', __( 'That category doesn’t exist any more.', 'bignall-offer-links' ) );
		}
		$under = $term->parent ? $parent( $term->parent ) : 0;
		if ( is_wp_error( $under ) ) {
			return $under;
		}
		$added = wp_insert_term(
			wp_slash( self::plain( $term->name ) ),
			$to,
			array(
				'parent'      => $under,
				'description' => wp_slash( $term->description ),
			)
		);
		return is_wp_error( $added ) ? $added : (int) $added['term_id'];
	}

	/** Give both categories of a match the same name. Their addresses stay as they are. */
	public static function renameCategory( int $id, bool $use_shelf ): bool {
		$other = get_term( self::categoryPairs()[ $id ] ?? 0, Items::TAXONOMY );
		$own   = get_term( $id, Links::TAXONOMY );
		if ( ! $other instanceof WP_Term || ! $own instanceof WP_Term ) {
			return false;
		}
		$done = $use_shelf
			? wp_update_term( $id, Links::TAXONOMY, array( 'name' => wp_slash( self::plain( $other->name ) ) ) )
			: wp_update_term( $other->term_id, Items::TAXONOMY, array( 'name' => wp_slash( self::plain( $own->name ) ) ) );
		return ! is_wp_error( $done );
	}

	/* ------------------------------ Networks ------------------------------ */

	/** The link source that goes with a network, added if there isn't one. */
	public static function shelfSource( int $id ): string|WP_Error {
		$source = self::networkPairs()[ $id ] ?? '';
		if ( '' === $source ) {
			$term = get_term( $id, Networks::TAXONOMY );
			if ( ! $term instanceof WP_Term ) {
				return new WP_Error( 'bignall_ol_no_term', __( 'That network doesn’t exist any more.', 'bignall-offer-links' ) );
			}
			$name   = self::plain( $term->name );
			$stores = Stores::all();
			$used   = array_column( $stores, 'id' );
			$base   = sanitize_title( $name ) ?: 'store';
			$source = $base;
			for ( $n = 2; in_array( $source, $used, true ); $n++ ) {
				$source = $base . '-' . $n;
			}
			// Ones Recommendation Shelf knows come with their extras, such as Amazon's disclosure.
			$known    = current( array_filter( Stores::catalog(), static fn ( array $s ): bool => self::key( (string) $s['name'] ) === self::key( $name ) ) ) ?: array();
			$domains  = Networks::domains( $id );
			$stores[] = array_merge(
				Stores::blank(),
				array_diff_key( $known, array( 'logo' => '' ) ),
				array(
					'id'      => $source,
					'name'    => $name,
					'domains' => implode( ', ', array_merge( $domains, $domains && $known ? self::missingDomains( $domains, Stores::domains( $known ) ) : array() ) ),
				)
			);
			update_option( Stores::OPTION, $stores );
			if ( null === Stores::find( $source ) ) {
				return new WP_Error( 'bignall_ol_source_failed', __( 'The link source couldn’t be added.', 'bignall-offer-links' ) );
			}
		}
		update_term_meta( $id, self::SOURCE_META, wp_slash( $source ) );
		return $source;
	}

	/** The network that goes with a link source, added if there isn't one. Call Networks::assignAll() afterwards. */
	public static function network( string $source ): int|WP_Error {
		$id = (int) array_search( $source, self::networkPairs(), true );
		if ( ! $id ) {
			$store = Stores::find( $source );
			if ( null === $store ) {
				return new WP_Error( 'bignall_ol_no_source', __( 'That link source doesn’t exist any more.', 'bignall-offer-links' ) );
			}
			$added = wp_insert_term( wp_slash( (string) $store['name'] ), Networks::TAXONOMY );
			if ( is_wp_error( $added ) ) {
				return $added;
			}
			$id = (int) $added['term_id'];
			update_term_meta( $id, Networks::DOMAINS_META, implode( ' ', self::freeDomains( $id, Stores::domains( $store ) ) ) );
		}
		update_term_meta( $id, self::SOURCE_META, wp_slash( $source ) );
		return $id;
	}

	/**
	 * Leaves out domains another network has, which would move that network's links.
	 *
	 * @param list<string> $domains Domains.
	 * @return list<string>
	 */
	private static function freeDomains( int $id, array $domains ): array {
		$domains = Networks::parseDomains( implode( ' ', $domains ) );
		foreach ( Networks::all() as $other => $term ) {
			if ( $other !== $id ) {
				$domains = self::missingDomains( Networks::domains( $other ), $domains );
			}
		}
		return $domains;
	}

	/**
	 * What each side of a match is missing. A link source without domains accepts any site, so
	 * giving it some could hide links: it's left alone.
	 *
	 * @return array{shelf: list<string>, links: list<string>}
	 */
	public static function domainGaps( int $id, string $source ): array {
		$ours   = Networks::domains( $id );
		$store  = Stores::find( $source );
		$theirs = $store ? Stores::domains( $store ) : array();
		return array(
			'shelf' => $theirs ? self::missingDomains( $theirs, $ours ) : array(),
			'links' => self::freeDomains( $id, self::missingDomains( $ours, $theirs ) ),
		);
	}

	/** Give both sides of a match all their domains. Call Networks::assignAll() afterwards. */
	public static function combineDomains( int $id ): bool {
		$source = self::networkPairs()[ $id ] ?? '';
		if ( '' === $source ) {
			return false;
		}
		$gaps = self::domainGaps( $id, $source );
		if ( $gaps['links'] ) {
			update_term_meta( $id, Networks::DOMAINS_META, implode( ' ', array_merge( Networks::domains( $id ), $gaps['links'] ) ) );
		}
		if ( $gaps['shelf'] ) {
			self::changeStore( $source, static fn ( array $s ): array => array_merge( $s, array( 'domains' => implode( ', ', array_merge( Stores::domains( $s ), $gaps['shelf'] ) ) ) ) );
		}
		return true;
	}

	/** Give both sides of a match the same name. */
	public static function renameNetwork( int $id, bool $use_shelf ): bool {
		$source = self::networkPairs()[ $id ] ?? '';
		$store  = Stores::find( $source );
		$term   = get_term( $id, Networks::TAXONOMY );
		if ( null === $store || ! $term instanceof WP_Term ) {
			return false;
		}
		if ( $use_shelf ) {
			return ! is_wp_error( wp_update_term( $id, Networks::TAXONOMY, array( 'name' => wp_slash( (string) $store['name'] ) ) ) );
		}
		self::changeStore( $source, static fn ( array $s ): array => array_merge( $s, array( 'name' => self::plain( $term->name ) ) ) );
		return true;
	}

	/** @param callable(array<string, string|int>): array<string, string|int> $change */
	private static function changeStore( string $source, callable $change ): void {
		update_option( Stores::OPTION, array_map( static fn ( array $s ): array => $s['id'] === $source ? $change( $s ) : $s, Stores::all() ) );
	}
}
