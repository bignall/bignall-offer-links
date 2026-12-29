<?php
/**
 * Offer Links → Import Offers: pick offers from a network's API, or paste a list of links.
 *
 * @package BignallOL
 */

declare(strict_types=1);

namespace BignallOL\Admin;

use BignallOL\App;
use BignallOL\Importer;
use BignallOL\Links;
use BignallOL\Sources\Offer;
use BignallOL\Sources\Source;
use BignallOL\Sync;
use BignallOL\Vendor\Bignall\WPFoundation\Admin\Tabs;

final class ImportPage {

	public const SLUG       = 'bignall-ol-import';
	private const PASTE_MAX = 200;

	/** The tabs' ids are this and the network, or "paste", and are also their #anchors. */
	private const TAB = 'bignall-ol-import-';

	public static function init(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'load-' . Links::POST_TYPE . '_page_' . self::SLUG, array( self::class, 'oldAddress' ) );
		add_action( 'admin_post_bignall_ol_import_offers', array( self::class, 'handleOffers' ) );
		add_action( 'admin_post_bignall_ol_import_pasted', array( self::class, 'handlePasted' ) );
		add_action( 'admin_post_bignall_ol_sync_now', array( self::class, 'handleSync' ) );
	}

	public static function menu(): void {
		add_submenu_page(
			'edit.php?post_type=' . Links::POST_TYPE,
			__( 'Import Affiliate Offers', 'bignall-offer-links' ),
			__( 'Import Offers', 'bignall-offer-links' ),
			'edit_posts',
			self::SLUG,
			array( self::class, 'render' )
		);
	}

	/**
	 * @param string                    $tab  Tab to open: a network's slug or "paste". "" for the first.
	 * @param array<string, string|int> $args Query args.
	 */
	public static function url( string $tab = '', array $args = array() ): string {
		return add_query_arg( array_merge( array( 'post_type' => Links::POST_TYPE, 'page' => self::SLUG ), $args ), admin_url( 'edit.php' ) ) . ( '' !== $tab ? '#' . self::TAB . $tab : '' );
	}

	public static function assets( string $hook ): void {
		if ( Links::POST_TYPE . '_page_' . self::SLUG === $hook ) {
			Tabs::enqueue();
		}
	}

	/** Before 0.9.1 a tab's address ended in &tab=paste: send bookmarks of those to the tab. */
	public static function oldAddress(): void {
		$tab = sanitize_key( wp_unslash( $_GET['tab'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks a tab.
		if ( '' !== $tab ) {
			wp_safe_redirect( self::url( $tab ) );
			exit;
		}
	}

	/* -------------------------------------------------------------- */

	public static function render(): void {
		$tabs = new Tabs( 'bignall-ol-import-tabs', __( 'Ways to import', 'bignall-offer-links' ) );
		// Networks with an offers API get a tab; the rest (e.g. JVZoo) are imported by pasting links.
		foreach ( App::instance()->sources->all() as $slug => $source ) {
			if ( $source->hasOfferApi() ) {
				$tabs->tab( self::TAB . $slug, $source->label(), static fn () => self::panel( $source->label(), static fn () => self::renderSource( $source ) ) );
			}
		}
		$paste = __( 'Paste links', 'bignall-offer-links' );
		$tabs->tab( self::TAB . 'paste', $paste, static fn () => self::panel( $paste, array( self::class, 'renderPaste' ) ) );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Import Affiliate Offers', 'bignall-offer-links' ); ?></h1>
			<?php $tabs->render(); ?>
		</div>
		<?php
	}

	/** @param callable(): void $content Prints the rest of the tab. */
	private static function panel( string $title, callable $content ): void {
		echo '<h2 class="bignall-ol-tab-title">' . esc_html( $title ) . '</h2>';
		$content();
	}

	private static function renderSource( Source $source ): void {
		if ( ! $source->canListOffers() ) {
			printf(
				'<div class="notice notice-info inline"><p>%s</p><p><a class="button button-primary" href="%s">%s</a> <a class="button" href="%s">%s</a></p></div>',
				esc_html( sprintf( /* translators: %s: network */ __( 'Add your %s API key to list your approved offers here and create cloaked links for them in one click.', 'bignall-offer-links' ), $source->label() ) ),
				esc_url( admin_url( 'edit.php?post_type=' . Links::POST_TYPE . '&page=' . SettingsPage::SLUG ) ),
				esc_html__( 'Add API key', 'bignall-offer-links' ),
				esc_url( '#' . self::TAB . 'paste' ),
				esc_html__( 'Or paste links instead', 'bignall-offer-links' )
			);
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification -- Read-only view filters.
		$fresh = sanitize_key( wp_unslash( $_GET['refresh'] ?? '' ) ) === $source->slug() && check_admin_referer( 'bignall_ol_refresh_offers' );
		$show  = sanitize_key( wp_unslash( $_GET['show'] ?? 'approved' ) );
		// phpcs:enable

		$offers = $source->listOffers( (bool) $fresh );
		if ( is_wp_error( $offers ) ) {
			printf( '<div class="notice notice-error inline"><p>%s</p></div>', esc_html( $offers->get_error_message() ) );
			return;
		}

		$total    = count( $offers );
		$approved = array_values( array_filter( $offers, static fn ( Offer $o ): bool => $o->isPromotable() ) );
		$list     = 'all' === $show ? $offers : $approved;
		$refresh  = wp_nonce_url( self::url( '', array( 'refresh' => $source->slug(), 'show' => $show ) ), 'bignall_ol_refresh_offers' ) . '#' . self::TAB . $source->slug();
		$cats     = get_terms( array( 'taxonomy' => Links::TAXONOMY, 'hide_empty' => false ) );
		$last     = get_option( Sync::LAST_RUN_OPTION );
		?>
		<ul class="subsubsub">
			<li><a href="<?php echo esc_url( self::url( $source->slug() ) ); ?>" class="<?php echo 'all' !== $show ? 'current' : ''; ?>"><?php esc_html_e( 'Approved only', 'bignall-offer-links' ); ?> <span class="count">(<?php echo (int) count( $approved ); ?>)</span></a> |</li>
			<li><a href="<?php echo esc_url( self::url( $source->slug(), array( 'show' => 'all' ) ) ); ?>" class="<?php echo 'all' === $show ? 'current' : ''; ?>"><?php esc_html_e( 'All', 'bignall-offer-links' ); ?> <span class="count">(<?php echo (int) $total; ?>)</span></a></li>
		</ul>
		<form class="bignall-ol-toolbar" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="bignall_ol_sync_now" />
			<?php wp_nonce_field( 'bignall_ol_sync_now' ); ?>
			<a class="button" href="<?php echo esc_url( $refresh ); ?>"><?php echo esc_html( sprintf( /* translators: %s: network */ __( 'Reload from %s', 'bignall-offer-links' ), $source->label() ) ); ?></a>
			<button type="submit" class="button"><?php esc_html_e( 'Sync existing links now', 'bignall-offer-links' ); ?></button>
			<?php if ( is_array( $last ) && ! empty( $last['time'] ) ) : ?>
				<span class="description"><?php echo esc_html( sprintf( /* translators: %s: time ago */ __( 'Links last synced %s ago.', 'bignall-offer-links' ), human_time_diff( (int) $last['time'] ) ) ); ?></span>
			<?php endif; ?>
		</form>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="bignall_ol_import_offers" />
			<input type="hidden" name="source" value="<?php echo esc_attr( $source->slug() ); ?>" />
			<?php wp_nonce_field( 'bignall_ol_import_offers' ); ?>
			<table class="wp-list-table widefat fixed striped bignall-ol-offers">
				<thead>
					<tr>
						<td class="check-column"><input type="checkbox" class="bignall-ol-check-all" aria-label="<?php esc_attr_e( 'Select all new offers', 'bignall-offer-links' ); ?>" /></td>
						<th class="column-primary"><?php esc_html_e( 'Offer', 'bignall-offer-links' ); ?></th>
						<th><?php esc_html_e( 'Vendor', 'bignall-offer-links' ); ?></th>
						<th><?php esc_html_e( 'Status', 'bignall-offer-links' ); ?></th>
						<th><?php esc_html_e( 'Launch', 'bignall-offer-links' ); ?></th>
						<th class="bignall-ol-col-wide"><?php esc_html_e( 'Cloaked link', 'bignall-offer-links' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php if ( ! $list ) : ?>
					<tr><td colspan="6"><?php 'all' === $show ? esc_html_e( 'You have no affiliate requests on this network yet.', 'bignall-offer-links' ) : esc_html_e( 'No approved offers. Switch to “All” to see pending and paused ones.', 'bignall-offer-links' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $list as $offer ) : ?>
					<?php
					$existing = Links::findExisting( $offer->source, $offer->offerId, $offer->affiliateUrl );
					$can      = ! $existing && $offer->isPromotable();
					?>
					<tr>
						<th scope="row" class="check-column">
							<?php if ( $can ) : ?>
								<input type="checkbox" name="offers[]" value="<?php echo esc_attr( $offer->key() ); ?>" />
							<?php endif; ?>
						</th>
						<td class="column-primary">
							<strong><?php echo esc_html( $offer->name ); ?></strong>
							<?php if ( '' !== $offer->affiliateUrl ) : ?>
								<br><small><a href="<?php echo esc_url( $offer->affiliateUrl ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $offer->affiliateUrl ); ?></a></small>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( $offer->vendor ); ?></td>
						<td>
							<span class="bignall-ol-badge <?php echo $offer->isPromotable() ? 'bignall-ol-badge-ok' : 'bignall-ol-badge-dead'; ?>"><?php echo esc_html( 'inactive' === $offer->offerStatus ? __( 'Offer ended', 'bignall-offer-links' ) : $offer->requestStatus ); ?></span>
						</td>
						<td><?php echo esc_html( $offer->startDate ? mysql2date( get_option( 'date_format' ), $offer->startDate ) : '' ); ?></td>
						<td>
							<?php if ( $existing ) : ?>
								<?php
								$cloaked = 'publish' === get_post_status( $existing ) ? Links::cloakedUrl( $existing ) : '';
								echo $cloaked ? LinkEditor::copyField( $cloaked ) : esc_html__( '(draft)', 'bignall-offer-links' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
								?>
								<a href="<?php echo esc_url( (string) get_edit_post_link( $existing ) ); ?>"><?php esc_html_e( 'Edit', 'bignall-offer-links' ); ?></a>
							<?php else : ?>
								&mdash;
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php self::importOptions( $cats ); ?>
			<?php submit_button( __( 'Create cloaked links for selected offers', 'bignall-offer-links' ), 'primary', 'submit', true, array( 'id' => 'bignall-ol-import-selected' ) ); ?>
		</form>
		<?php
	}

	/** @param mixed $cats Result of get_terms(). */
	private static function importOptions( $cats ): void {
		?>
		<p class="bignall-ol-import-options">
			<?php if ( is_array( $cats ) && $cats ) : ?>
				<label><?php esc_html_e( 'Category', 'bignall-offer-links' ); ?>
					<select name="category">
						<option value="0">&mdash;</option>
						<?php foreach ( $cats as $t ) : ?>
							<option value="<?php echo esc_attr( (string) $t->term_id ); ?>"><?php echo esc_html( $t->name ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
			<?php endif; ?>
			<label><input type="checkbox" name="draft" value="1" /> <?php esc_html_e( 'Create as drafts', 'bignall-offer-links' ); ?></label>
		</p>
		<?php
	}

	private static function renderPaste(): void {
		$cats = get_terms( array( 'taxonomy' => Links::TAXONOMY, 'hide_empty' => false ) );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="bignall_ol_import_pasted" />
			<?php wp_nonce_field( 'bignall_ol_import_pasted' ); ?>
			<p><label for="bignall_ol_pasted"><?php esc_html_e( 'Affiliate links, one per line. Add a name with “Name | URL”; otherwise rename the links afterwards.', 'bignall-offer-links' ); ?></label></p>
			<textarea id="bignall_ol_pasted" name="links" rows="10" class="large-text code" placeholder="Super Traffic Bot | https://warriorplus.com/o2/a/abc123/0&#10;https://www.jvzoo.com/c/12345/67890"></textarea>
			<p class="description">
				<?php
				/* translators: %d: max lines */
				echo esc_html( sprintf( __( 'Up to %d per batch. Links from any network work. WarriorPlus links are matched to your offers on the next sync; JVZoo links without a name are called “JVZoo product” and their number until you rename them. Links you already have are skipped.', 'bignall-offer-links' ), self::PASTE_MAX ) );
				?>
			</p>
			<?php self::importOptions( $cats ); ?>
			<?php submit_button( __( 'Create cloaked links', 'bignall-offer-links' ), 'primary', 'submit', true, array( 'id' => 'bignall-ol-import-pasted' ) ); ?>
		</form>
		<?php
	}

	/* -------------------------------------------------------------- */

	private static function guard( string $nonce ): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'bignall-offer-links' ), 403 );
		}
		check_admin_referer( $nonce );
	}

	/** @return array{status: string, category: int} */
	private static function postedOptions(): array {
		// phpcs:disable WordPress.Security.NonceVerification -- Verified in guard().
		return array(
			'status'   => ! empty( $_POST['draft'] ) || ! current_user_can( 'publish_posts' ) ? 'draft' : 'publish',
			'category' => absint( $_POST['category'] ?? 0 ),
		);
		// phpcs:enable
	}

	public static function handleOffers(): void {
		self::guard( 'bignall_ol_import_offers' );
		// phpcs:disable WordPress.Security.NonceVerification -- Verified in guard().
		$slug     = sanitize_key( wp_unslash( $_POST['source'] ?? '' ) );
		$selected = array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['offers'] ?? array() ) );
		// phpcs:enable

		$source = App::instance()->sources->get( $slug );
		$back   = self::url( $slug );
		if ( ! $source || ! $selected ) {
			Notices::flash( 'warning', __( 'No offers were selected.', 'bignall-offer-links' ) );
			wp_safe_redirect( $back );
			exit;
		}

		// Only trust offers as the network reports them, never URLs from the form.
		$offers = $source->listOffers();
		if ( is_wp_error( $offers ) ) {
			Notices::flash( 'error', $offers->get_error_message() );
			wp_safe_redirect( $back );
			exit;
		}
		$by_key = array();
		foreach ( $offers as $offer ) {
			$by_key[ $offer->key() ] = $offer;
		}

		$results = array();
		foreach ( $selected as $key ) {
			if ( isset( $by_key[ $key ] ) ) {
				$results[] = array( $by_key[ $key ], Importer::save( $by_key[ $key ], self::postedOptions() ) );
			}
		}
		self::flashResults( $results );
		wp_safe_redirect( $back );
		exit;
	}

	public static function handlePasted(): void {
		self::guard( 'bignall_ol_import_pasted' );
		$text = sanitize_textarea_field( wp_unslash( $_POST['links'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$rows = array_slice( Importer::parsePasted( $text ), 0, self::PASTE_MAX );

		$results = array();
		foreach ( Importer::importLinks( $rows, self::postedOptions() ) as $r ) {
			$results[] = array(
				$r['offer'],
				match ( $r['status'] ) {
					'created' => array( 'post_id' => $r['post_id'], 'created' => true ),
					'exists'  => new \WP_Error( 'bignall_ol_exists', __( 'Already has a cloaked link; skipped.', 'bignall-offer-links' ) ),
					'renamed' => array( 'post_id' => $r['post_id'], 'created' => false ),
					default   => $r['error'] ?? new \WP_Error( 'bignall_ol_error', __( 'Could not import.', 'bignall-offer-links' ) ),
				},
			);
		}
		self::flashResults( $results );
		wp_safe_redirect( self::url( 'paste' ) );
		exit;
	}

	public static function handleSync(): void {
		self::guard( 'bignall_ol_sync_now' );
		$r = Sync::run();
		if ( $r['errors'] ) {
			Notices::flash( 'error', __( 'Sync failed:', 'bignall-offer-links' ), $r['errors'] );
		} else {
			/* translators: 1: links checked, 2: links that can't earn */
			Notices::flash( 'success', sprintf( __( 'Sync finished: %1$d links checked, %2$d point to offers you can no longer earn from.', 'bignall-offer-links' ), $r['updated'] + $r['created'], $r['dead'] ) );
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'edit.php?post_type=' . Links::POST_TYPE ) );
		exit;
	}

	/** @param list<array{0: Offer, 1: array{post_id: int, created: bool}|\WP_Error}> $results */
	private static function flashResults( array $results ): void {
		$ok  = array();
		$bad = array();
		foreach ( $results as [ $offer, $r ] ) {
			$label = '' !== $offer->name ? $offer->name : $offer->affiliateUrl;
			if ( is_wp_error( $r ) ) {
				$bad[] = $label . ' – ' . $r->get_error_message();
				continue;
			}
			$cloaked = 'publish' === get_post_status( $r['post_id'] ) ? Links::cloakedUrl( $r['post_id'] ) : __( '(draft)', 'bignall-offer-links' );
			// Link each new cloaked URL to its edit screen (WP Foundation escapes text and URL).
			$ok[] = array(
				'text' => html_entity_decode( get_the_title( $r['post_id'] ), ENT_QUOTES, 'UTF-8' ) . ' → ' . $cloaked . ( empty( $r['created'] ) ? ' ' . __( '(renamed)', 'bignall-offer-links' ) : '' ),
				'url'  => (string) get_edit_post_link( $r['post_id'], 'raw' ),
			);
		}
		if ( $ok ) {
			/* translators: %d: count */
			Notices::flash( 'success', sprintf( _n( '%d cloaked link created:', '%d cloaked links created:', count( $ok ), 'bignall-offer-links' ), count( $ok ) ), $ok );
		}
		if ( $bad ) {
			Notices::flash( 'warning', __( 'Not imported:', 'bignall-offer-links' ), $bad );
		}
		if ( ! $ok && ! $bad ) {
			Notices::flash( 'warning', __( 'Nothing to import.', 'bignall-offer-links' ) );
		}
	}
}
