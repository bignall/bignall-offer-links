<?php
/**
 * Offer Links → Shelf Sync: match categories and networks with Recommendation Shelf's item
 * categories and link sources. Only there while Recommendation Shelf is active.
 *
 * @package BignallOL
 */

declare(strict_types=1);

namespace BignallOL\Admin;

use BignallOL\Links;
use BignallOL\Networks;
use BignallOL\Shelf;
use BignallOL\ShelfSync;
use BignallOL\Vendor\Bignall\WPFoundation\Admin\Tabs;
use BignallRS\Items;
use BignallRS\Stores;

final class ShelfPage {

	public const SLUG = 'bignall-ol-shelf';

	/** The tabs' ids are this and the kind, and are also their #anchors. */
	private const TAB = 'bignall-ol-shelf-';

	private const ACTION = 'bignall_ol_shelf_sync';

	public static function init(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );

		// A way here from the screens it's about, in both plugins.
		add_action( 'bignall_ol_category_pre_add_form', array( self::class, 'categoriesLink' ) );
		add_action( 'bignall_rs_category_pre_add_form', array( self::class, 'categoriesLink' ) );
		add_action( Networks::TAXONOMY . '_pre_add_form', array( self::class, 'networksLink' ), 20 );
		add_action( 'bignall_rs_link_sources_top', array( self::class, 'networksLink' ) );
	}

	/** @param string $kind Tab to open: "categories" or "networks". */
	public static function url( string $kind = 'categories' ): string {
		return add_query_arg( array( 'post_type' => Links::POST_TYPE, 'page' => self::SLUG ), admin_url( 'edit.php' ) ) . '#' . self::TAB . $kind;
	}

	public static function assets( string $hook ): void {
		if ( Links::POST_TYPE . '_page_' . self::SLUG === $hook ) {
			Tabs::enqueue();
		}
	}

	public static function menu(): void {
		if ( Shelf::active() ) {
			add_submenu_page( 'edit.php?post_type=' . Links::POST_TYPE, __( 'Sync with Recommendation Shelf', 'bignall-offer-links' ), __( 'Shelf Sync', 'bignall-offer-links' ), 'manage_options', self::SLUG, array( self::class, 'render' ) );
		}
	}

	public static function categoriesLink(): void {
		self::pointer( 'categories', __( 'Sync categories between Offer Links and Recommendation Shelf', 'bignall-offer-links' ) );
	}

	public static function networksLink(): void {
		self::pointer( 'networks', __( 'Sync Offer Links networks with Recommendation Shelf link sources', 'bignall-offer-links' ) );
	}

	private static function pointer( string $tab, string $text ): void {
		if ( Shelf::active() && current_user_can( 'manage_options' ) ) {
			printf( '<p><a href="%s">%s</a></p>', esc_url( self::url( $tab ) ), esc_html( $text ) );
		}
	}

	/* ------------------------------ The page ------------------------------ */

	public static function render(): void {
		$tabs = new Tabs( 'bignall-ol-shelf-tabs', __( 'What to sync', 'bignall-offer-links' ) );
		foreach ( array(
			'categories' => __( 'Categories', 'bignall-offer-links' ),
			'networks'   => __( 'Networks and link sources', 'bignall-offer-links' ),
		) as $kind => $label ) {
			$tabs->tab( self::TAB . $kind, $label, static fn () => self::panel( $kind, $label ) );
		}
		?>
		<div class="wrap bignall-ol-shelf">
			<h1><?php esc_html_e( 'Sync with Recommendation Shelf', 'bignall-offer-links' ); ?></h1>
			<?php $tabs->render(); ?>
		</div>
		<?php
	}

	/** One tab: its own form, so Sync only does what's on that tab. */
	private static function panel( string $kind, string $title ): void {
		?>
		<h2 class="bignall-ol-shelf__title"><?php echo esc_html( $title ); ?></h2>
		<p class="bignall-ol-intro">
			<?php
			echo esc_html(
				'networks' === $kind
					? __( 'Networks here and link sources in Recommendation Shelf are both places your links go. Tick what to copy, then sync. Nothing is deleted from either plugin.', 'bignall-offer-links' )
					: __( 'Tick the categories to copy, then sync. A category inside another brings the one it’s in with it. Nothing is deleted from either plugin.', 'bignall-offer-links' )
			);
			echo ' ' . esc_html__( 'Ones you haven’t used yet start unticked.', 'bignall-offer-links' );
			?>
		</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>" />
			<input type="hidden" name="kind" value="<?php echo esc_attr( $kind ); ?>" />
			<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( self::ACTION ) ); ?>" />
			<?php if ( 'networks' === $kind ? self::networks() : self::categories() ) : ?>
				<p class="submit"><button type="submit" class="button button-primary"><?php echo 'networks' === $kind ? esc_html__( 'Sync networks and link sources', 'bignall-offer-links' ) : esc_html__( 'Sync categories', 'bignall-offer-links' ); ?></button></p>
			<?php endif; ?>
		</form>
		<?php
	}

	/** @return bool Whether there's anything to sync. */
	private static function categories(): bool {
		$ours   = ShelfSync::terms( Links::TAXONOMY );
		$theirs = ShelfSync::terms( Items::TAXONOMY );
		$pairs  = ShelfSync::categoryPairs();
		$ours_p = ShelfSync::paths( $ours );
		$paths  = ShelfSync::paths( $theirs );

		$add = array();
		foreach ( array_diff_key( $ours, $pairs ) as $id => $term ) {
			$add[ $id ] = array( 'name' => $ours_p[ $id ], 'note' => self::linkCount( $term->count ), 'on' => $term->count > 0 );
		}
		$get = array();
		foreach ( array_diff_key( $theirs, array_flip( $pairs ) ) as $id => $term ) {
			$get[ $id ] = array( 'name' => $paths[ $id ], 'note' => self::itemCount( $term->count ), 'on' => $term->count > 0 );
		}
		$names = array();
		$both  = array();
		foreach ( $pairs as $id => $other ) {
			$both[] = $ours_p[ $id ];
			$a      = ShelfSync::plain( $ours[ $id ]->name );
			$b      = ShelfSync::plain( $theirs[ $other ]->name );
			if ( $a !== $b ) {
				$names[ $id ] = array( $a, $b );
			}
		}

		self::addTable( 'categories', 'to_shelf', __( 'Add to Recommendation Shelf', 'bignall-offer-links' ), __( 'Category', 'bignall-offer-links' ), $add );
		self::addTable( 'categories', 'to_links', __( 'Add to Offer Links', 'bignall-offer-links' ), __( 'Category', 'bignall-offer-links' ), $get );
		self::namesTable( $names );
		self::both( $both, (bool) ( $add || $get || $names ) );
		return $add || $get || $names;
	}

	/** @return bool Whether there's anything to sync. */
	private static function networks(): bool {
		$ours   = Networks::all();
		$stores = array_column( Stores::all(), null, 'id' );
		$pairs  = ShelfSync::networkPairs();
		$used   = self::sourceUse();

		$add = array();
		foreach ( array_diff_key( $ours, $pairs ) as $id => $term ) {
			$add[ $id ] = array( 'name' => ShelfSync::plain( $term->name ), 'note' => self::linkCount( $term->count ), 'on' => $term->count > 0 );
		}
		$get = array();
		foreach ( array_diff_key( $stores, array_flip( $pairs ) ) as $id => $store ) {
			$count = $used[ $id ] ?? 0;
			$note  = self::itemCount( $count );
			if ( empty( $store['affiliate'] ) ) {
				$note .= ' · ' . __( 'not an affiliate source', 'bignall-offer-links' );
			}
			$get[ $id ] = array( 'name' => (string) $store['name'], 'note' => $note, 'on' => $count > 0 && ! empty( $store['affiliate'] ) );
		}
		$names   = array();
		$both    = array();
		$domains = array();
		foreach ( $pairs as $id => $source ) {
			$a      = ShelfSync::plain( $ours[ $id ]->name );
			$b      = (string) $stores[ $source ]['name'];
			$both[] = $a;
			if ( $a !== $b ) {
				$names[ $id ] = array( $a, $b );
			}
			$gaps = ShelfSync::domainGaps( $id, $source );
			if ( $gaps['shelf'] || $gaps['links'] ) {
				$domains[ $id ] = array( 'name' => $a ) + $gaps;
			}
		}

		self::addTable( 'networks', 'to_shelf', __( 'Add to Recommendation Shelf’s link sources', 'bignall-offer-links' ), __( 'Network', 'bignall-offer-links' ), $add );
		self::addTable( 'networks', 'to_links', __( 'Add to Offer Links networks', 'bignall-offer-links' ), __( 'Link source', 'bignall-offer-links' ), $get );
		self::domainsTable( $domains );
		self::namesTable( $names );
		self::both( $both, (bool) ( $add || $get || $names || $domains ) );
		return $add || $get || $names || $domains;
	}

	/** @return array<string, int> Link source ID => how many items have a link from it. */
	private static function sourceUse(): array {
		$out   = array();
		$items = get_posts( array( 'post_type' => Items::POST_TYPE, 'post_status' => array( 'publish', 'future', 'draft', 'pending', 'private' ), 'numberposts' => -1, 'update_post_term_cache' => false ) );
		foreach ( $items as $item ) {
			foreach ( array_keys( Items::links( $item->ID ) ) as $id ) {
				$out[ $id ] = ( $out[ $id ] ?? 0 ) + 1;
			}
		}
		return $out;
	}

	private static function linkCount( int $count ): string {
		/* translators: %s: number of links */
		return sprintf( _n( '%s link', '%s links', $count, 'bignall-offer-links' ), number_format_i18n( $count ) );
	}

	private static function itemCount( int $count ): string {
		/* translators: %s: number of items */
		return sprintf( _n( '%s item', '%s items', $count, 'bignall-offer-links' ), number_format_i18n( $count ) );
	}

	private static function showPath( string $path ): string {
		return str_replace( "\n", ' › ', $path );
	}

	/** The checkbox at the top of a table, for all its rows. */
	private static function checkAll(): void {
		echo '<td class="check-column"><input type="checkbox" class="bignall-ol-check-all" aria-label="' . esc_attr__( 'Select all', 'bignall-offer-links' ) . '" /></td>';
	}

	/** A row's HTML id. Both tabs are on the page, so it includes which one. */
	private static function rowId( string $kind, string $field, string $id ): string {
		return self::TAB . $kind . '-' . $field . '-' . $id;
	}

	private static function checkbox( string $kind, string $field, string $id, string $name, bool $on ): void {
		printf(
			'<th scope="row" class="check-column"><input type="checkbox" name="%1$s[]" value="%2$s" id="%3$s" aria-label="%4$s" %5$s /></th>',
			esc_attr( $field ),
			esc_attr( $id ),
			esc_attr( self::rowId( $kind, $field, $id ) ),
			esc_attr( $name ),
			checked( $on, true, false )
		);
	}

	/** @param array<int|string, array{name: string, note: string, on: bool}> $rows */
	private static function addTable( string $kind, string $field, string $title, string $heading, array $rows ): void {
		if ( ! $rows ) {
			return;
		}
		uasort( $rows, static fn ( array $a, array $b ): int => strnatcasecmp( $a['name'], $b['name'] ) );
		?>
		<h3><?php echo esc_html( $title ); ?></h3>
		<table class="widefat striped bignall-ol-shelf__table">
			<thead><tr><?php self::checkAll(); ?><th><?php echo esc_html( $heading ); ?></th><th><?php esc_html_e( 'In use', 'bignall-offer-links' ); ?></th></tr></thead>
			<tbody>
				<?php foreach ( $rows as $id => $row ) : ?>
					<tr>
						<?php self::checkbox( $kind, $field, (string) $id, self::showPath( $row['name'] ), $row['on'] ); ?>
						<td><label for="<?php echo esc_attr( self::rowId( $kind, $field, (string) $id ) ); ?>"><?php echo esc_html( self::showPath( $row['name'] ) ); ?></label></td>
						<td><?php echo esc_html( $row['note'] ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/** @param array<int, array{name: string, shelf: list<string>, links: list<string>}> $rows */
	private static function domainsTable( array $rows ): void {
		if ( ! $rows ) {
			return;
		}
		$list = static fn ( array $domains ): string => $domains ? implode( ', ', $domains ) : '—';
		?>
		<h3><?php esc_html_e( 'Combine their domains', 'bignall-offer-links' ); ?></h3>
		<p class="description"><?php esc_html_e( 'These are in both plugins, but each side has domains the other doesn’t. Links with a domain you add here move into that network, unless you chose their network yourself.', 'bignall-offer-links' ); ?></p>
		<table class="widefat striped bignall-ol-shelf__table">
			<thead><tr><?php self::checkAll(); ?><th><?php esc_html_e( 'Network', 'bignall-offer-links' ); ?></th><th><?php esc_html_e( 'Adds to Recommendation Shelf', 'bignall-offer-links' ); ?></th><th><?php esc_html_e( 'Adds to Offer Links', 'bignall-offer-links' ); ?></th></tr></thead>
			<tbody>
				<?php foreach ( $rows as $id => $row ) : ?>
					<tr>
						<?php self::checkbox( 'networks', 'domains', (string) $id, $row['name'], true ); ?>
						<td><label for="<?php echo esc_attr( self::rowId( 'networks', 'domains', (string) $id ) ); ?>"><?php echo esc_html( $row['name'] ); ?></label></td>
						<td><?php echo esc_html( $list( $row['shelf'] ) ); ?></td>
						<td><?php echo esc_html( $list( $row['links'] ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/** @param array<int, array{0: string, 1: string}> $rows Our ID => name here, name in Recommendation Shelf. */
	private static function namesTable( array $rows ): void {
		if ( ! $rows ) {
			return;
		}
		?>
		<h3><?php esc_html_e( 'Different names', 'bignall-offer-links' ); ?></h3>
		<p class="description"><?php esc_html_e( 'These go together but are named differently. Renaming one doesn’t change its web address.', 'bignall-offer-links' ); ?></p>
		<table class="widefat striped bignall-ol-shelf__table bignall-ol-shelf__names">
			<thead><tr><th><?php esc_html_e( 'In Offer Links', 'bignall-offer-links' ); ?></th><th><?php esc_html_e( 'In Recommendation Shelf', 'bignall-offer-links' ); ?></th><th><?php esc_html_e( 'What to do', 'bignall-offer-links' ); ?></th></tr></thead>
			<tbody>
				<?php foreach ( $rows as $id => $row ) : ?>
					<tr>
						<td><?php echo esc_html( $row[0] ); ?></td>
						<td><?php echo esc_html( $row[1] ); ?></td>
						<td>
							<select name="names[<?php echo esc_attr( (string) $id ); ?>]" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: name */ __( 'What to do with the names of %s', 'bignall-offer-links' ), $row[0] ) ); ?>">
								<option value=""><?php esc_html_e( 'Leave them as they are', 'bignall-offer-links' ); ?></option>
								<option value="links"><?php echo esc_html( sprintf( /* translators: %s: name */ __( 'Use “%s” for both', 'bignall-offer-links' ), $row[0] ) ); ?></option>
								<option value="shelf"><?php echo esc_html( sprintf( /* translators: %s: name */ __( 'Use “%s” for both', 'bignall-offer-links' ), $row[1] ) ); ?></option>
							</select>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/** @param list<string> $names Paths of what's in both. */
	private static function both( array $names, bool $todo ): void {
		if ( ! $todo ) {
			echo '<p><strong>' . esc_html__( 'Everything matches. There’s nothing to sync.', 'bignall-offer-links' ) . '</strong></p>';
		}
		if ( ! $names ) {
			return;
		}
		$names = array_map( array( self::class, 'showPath' ), $names );
		natcasesort( $names );
		printf(
			'<details class="bignall-ol-shelf__both"><summary>%s</summary><p>%s</p></details>',
			/* translators: %s: number of categories or networks */
			esc_html( sprintf( _n( '%s is in both already', '%s are in both already', count( $names ), 'bignall-offer-links' ), number_format_i18n( count( $names ) ) ) ),
			esc_html( implode( ', ', $names ) )
		);
	}

	/* ------------------------------ Syncing ------------------------------ */

	public static function handle(): void {
		if ( ! current_user_can( 'manage_options' ) || ! Shelf::active() ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'bignall-offer-links' ), 403 );
		}
		check_admin_referer( self::ACTION );
		$networks = 'networks' === sanitize_key( wp_unslash( $_POST['kind'] ?? '' ) );
		$ticked   = static fn ( string $field ): array => isset( $_POST[ $field ] ) && is_array( $_POST[ $field ] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST[ $field ] ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.

		ShelfSync::remember( $networks ? 'networks' : 'categories' );
		$errors = array();
		$count  = static function ( array $results ) use ( &$errors ): int {
			$bad    = array_filter( $results, 'is_wp_error' );
			$errors = array_merge( $errors, array_map( static fn ( \WP_Error $e ): string => $e->get_error_message(), array_values( $bad ) ) );
			return count( $results ) - count( $bad );
		};

		if ( $networks ) {
			$shelf   = $count( array_map( static fn ( string $id ) => ShelfSync::shelfSource( absint( $id ) ), $ticked( 'to_shelf' ) ) );
			$links   = $count( array_map( static fn ( string $id ) => ShelfSync::network( $id ), $ticked( 'to_links' ) ) );
			$domains = count( array_filter( array_map( static fn ( string $id ): bool => ShelfSync::combineDomains( absint( $id ) ), $ticked( 'domains' ) ) ) );
			if ( $links || $domains ) {
				Networks::assignAll();
			}
		} else {
			$shelf   = $count( array_map( static fn ( string $id ) => ShelfSync::shelfCategory( absint( $id ) ), $ticked( 'to_shelf' ) ) );
			$links   = $count( array_map( static fn ( string $id ) => ShelfSync::linkCategory( absint( $id ) ), $ticked( 'to_links' ) ) );
			$domains = 0;
		}
		$renamed = 0;
		foreach ( $ticked( 'names' ) as $id => $use ) {
			if ( ! in_array( $use, array( 'links', 'shelf' ), true ) ) {
				continue;
			}
			if ( $networks ? ShelfSync::renameNetwork( absint( $id ), 'shelf' === $use ) : ShelfSync::renameCategory( absint( $id ), 'shelf' === $use ) ) {
				++$renamed;
			} else {
				$errors[] = __( 'A name couldn’t be changed. There may already be another one with that name.', 'bignall-offer-links' );
			}
		}

		$done = array_filter(
			array(
				/* translators: %d: number added */
				$shelf ? sprintf( __( '%d added to Recommendation Shelf.', 'bignall-offer-links' ), $shelf ) : '',
				/* translators: %d: number added */
				$links ? sprintf( __( '%d added to Offer Links.', 'bignall-offer-links' ), $links ) : '',
				/* translators: %d: number of networks */
				$domains ? sprintf( __( 'Domains combined for %d.', 'bignall-offer-links' ), $domains ) : '',
				/* translators: %d: number renamed */
				$renamed ? sprintf( __( '%d renamed.', 'bignall-offer-links' ), $renamed ) : '',
			)
		);
		if ( $done ) {
			Notices::flash( 'success', implode( ' ', $done ) );
		} elseif ( ! $errors ) {
			Notices::flash( 'info', __( 'Nothing was ticked, so nothing changed.', 'bignall-offer-links' ) );
		}
		if ( $errors ) {
			Notices::flash( 'error', __( 'Some couldn’t be synced:', 'bignall-offer-links' ), array_values( array_unique( $errors ) ) );
		}
		wp_safe_redirect( self::url( $networks ? 'networks' : 'categories' ) );
		exit;
	}
}
