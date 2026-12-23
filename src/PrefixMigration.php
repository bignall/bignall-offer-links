<?php
/**
 * Moves a site's data from Offer Link Cloaker (and Affiliate Link Cloaker, its name before that),
 * as Bignall Offer Links was called before 0.7.0, to the new names: prefix alc_ → bignall_ol_.
 * wordpress.org asks plugins to use prefixes of at least four letters.
 *
 * While the old plugin is still active, Bignall Offer Links stays out of its way: the old one
 * keeps serving the links, and nothing new is written that the move would run into. Activating
 * Bignall Offer Links turns the old plugin off and moves everything in the same request. A site
 * where the old plugin is off already moves the first time Bignall Offer Links loads there.
 *
 * Each step only moves what's still under the old name, so an interrupted run finishes on the
 * next request. Other plugins can use a prefix as short as alc_ too, so only names this plugin
 * is known to have stored are touched, never everything that starts with alc_.
 *
 *   content    post type alc_link → bignall_ol_link, its categories, networks and meta, and
 *              [alc_link …] in posts, widgets and page builders' data → [bignall_ol_link …]
 *   clicks     table alc_clicks → bignall_ol_clicks
 *   options    settings, version and the last sync; and the scheduled sync, keeping its time
 *
 * On sites with plain permalinks, links already shared as ?alc=name keep working: see
 * Redirector::requested().
 *
 * @package BignallOL
 */

declare(strict_types=1);

namespace BignallOL;

final class PrefixMigration {

	private const LOCK = 'bignall_ol_migrating';

	/** Set once a site's data has moved, so links shared as ?alc=name are still answered. */
	public const MOVED_OPTION = 'bignall_ol_moved';

	/** The first Recommendation Shelf that knows this plugin's new name. */
	private const SHELF_VERSION = '0.16.1';

	private const REPLACED = 'bignall_ol_replaced_old';

	/** The old plugin's main file, under each of its names. Its folder may be called anything. */
	private const OLD_FILES = array( 'offer-link-cloaker.php', 'aff-link-cloaker.php' );

	private const OLD_POST_TYPE = 'alc_link';

	private const TAXONOMIES = array(
		'alc_link_category' => 'bignall_ol_category',
		'alc_network'       => 'bignall_ol_network',
	);

	private const POST_META = array( 'target_url', 'source', 'offer_id', 'request_id', 'request_status', 'offer_status', 'vendor', 'synced_at', 'redirect_type', 'clicks', 'network_name', 'network_manual', 'offer_url', 'image' );

	/** Options that move. The ones needed() looks for go last, so an interrupted run is picked up again. */
	private const OPTIONS = array( 'last_sync', 'networks_seeded', 'deactivation_feedback', 'version', 'settings', 'db_version', 'installed_at' );

	/** Options that are only of use while the old plugin runs. */
	private const DROPPED = array( 'alc_flush_rewrites', 'alc_flush_rewrite_rules', 'alc_upgrade_lock', 'alc_upgrade_error', 'alc_link_category_children' );

	private static string $file = '';

	/* ---- Replacing the old plugin -------------------------------------------------------- */

	/**
	 * Whether Bignall Offer Links should start on this request: not while the old plugin is
	 * active, nor while another request is moving the data, nor while an older Recommendation
	 * Shelf is active that would lose the cloaked links its items use.
	 *
	 * @param string $file Bignall Offer Links' main plugin file.
	 */
	public static function ready( string $file ): bool {
		self::$file = $file;
		// Before the plugin's own activation step, which runs at 10.
		add_action( 'activate_' . plugin_basename( $file ), array( self::class, 'onActivate' ), 5 );
		add_action( 'admin_init', array( self::class, 'onAdmin' ) );
		add_action( 'admin_notices', array( self::class, 'notice' ) );

		return array() === self::activeOld() && ( ! self::needed() || ( ! self::shelfTooOld() && self::maybeRun() ) );
	}

	/**
	 * Before Bignall Offer Links installs itself: turn the old plugin off and move its data.
	 *
	 * @param bool $network_wide Whether it's being activated for the whole network.
	 */
	public static function onActivate( bool $network_wide = false ): void {
		if ( ( self::activeOld() || self::needed() ) && self::shelfTooOld() ) {
			wp_die( esc_html( self::shelfMessage() ), '', array( 'back_link' => true ) );
		}
		$waiting = array() !== self::activeOld();
		if ( $network_wide && is_multisite() ) {
			$sites = get_sites(
				array(
					'fields'     => 'ids',
					'number'     => 0,
					'network_id' => get_current_network_id(),
				)
			);
			foreach ( $sites as $site ) {
				switch_to_blog( (int) $site );
				self::turnOffOld( true );
				self::maybeRun();
				restore_current_blog();
			}
		} else {
			self::turnOffOld( false );
			self::maybeRun();
		}
		if ( $waiting && array() === self::activeOld() ) {
			// It hadn't started, as the old plugin was active. Starting it now adds its own
			// activation step, which runs right after this one.
			Bootstrap::start( self::$file );
		}
	}

	/** The old plugin was turned on again next to this one: turn it off. */
	public static function onAdmin(): void {
		if ( current_user_can( 'activate_plugins' ) && ! self::shelfTooOld() ) {
			self::turnOffOld( current_user_can( 'manage_network_plugins' ) && is_plugin_active_for_network( plugin_basename( self::$file ) ) );
		}
	}

	/** @return list<string> Active plugins on this site, the network's included. */
	private static function active(): array {
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		return array_values( array_map( 'strval', $active ) );
	}

	/** @return list<string> The old plugin's entries among the active plugins. */
	private static function activeOld(): array {
		return array_values( array_filter( self::active(), array( self::class, 'isOld' ) ) );
	}

	/**
	 * Whether a Recommendation Shelf is active that only knows this plugin by its old name (or
	 * Where to Buy, its own old name). It would hide every button that uses a cloaked link.
	 */
	private static function shelfTooOld(): bool {
		foreach ( self::active() as $plugin ) {
			$path = WP_PLUGIN_DIR . '/' . $plugin;
			if ( ! in_array( basename( $plugin ), array( 'bignall-recommendation-shelf.php', 'where-to-buy.php' ), true ) || ! file_exists( $path ) ) {
				continue;
			}
			$version = (string) get_file_data( $path, array( 'Version' => 'Version' ) )['Version'];
			if ( version_compare( $version, self::SHELF_VERSION, '<' ) ) {
				return true;
			}
		}
		return false;
	}

	private static function shelfMessage(): string {
		/* translators: %s: version number */
		return sprintf( __( 'Bignall Offer Links can’t take over from Offer Link Cloaker yet. First update Bignall Recommendation Shelf (or Where to Buy, its old name) to version %s or newer. Older versions would hide the buttons that use your cloaked links.', 'bignall-offer-links' ), self::SHELF_VERSION );
	}

	/** Whether a plugin file is the old plugin, and still there. */
	private static function isOld( string $plugin ): bool {
		return in_array( basename( $plugin ), self::OLD_FILES, true ) && file_exists( WP_PLUGIN_DIR . '/' . $plugin );
	}

	/**
	 * Silently, so its links and schedule stay in place for the move.
	 *
	 * @param bool $network Also turn it off for the whole network, if that's where it's active.
	 */
	private static function turnOffOld( bool $network ): void {
		$old = array_filter( self::activeOld(), static fn ( string $plugin ): bool => $network || ! is_plugin_active_for_network( $plugin ) );
		if ( $old ) {
			deactivate_plugins( $old, true );
			set_transient( self::REPLACED, 1, HOUR_IN_SECONDS );
		}
	}

	/** On the Plugins screen only: what happened to the old plugin. */
	public static function notice(): void {
		$screen = get_current_screen();
		if ( ! $screen || 'plugins' !== $screen->id || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		if ( get_transient( self::REPLACED ) ) {
			delete_transient( self::REPLACED );
			$text = __( 'Offer Link Cloaker is now Bignall Offer Links. Your links, clicks and settings have moved over, and the old plugin has been deactivated. You can delete it.', 'bignall-offer-links' );
		} elseif ( ( self::activeOld() || self::needed() ) && self::shelfTooOld() ) {
			$text = self::shelfMessage();
		} elseif ( self::activeOld() ) {
			$text = __( 'Bignall Offer Links is waiting: Offer Link Cloaker, its old name, is active for the whole network. Network activate Bignall Offer Links to replace it.', 'bignall-offer-links' );
		} else {
			return;
		}
		echo '<div class="notice notice-info is-dismissible"><p>' . esc_html( $text ) . '</p></div>';
	}

	/* ---- Moving the data ------------------------------------------------------------------ */

	/** Whether this site still has the old plugin's data. */
	private static function needed(): bool {
		$settings = get_option( 'alc_settings' );
		return ( is_array( $settings ) && isset( $settings['prefix'], $settings['redirect_type'] ) )
			|| false !== get_option( 'alc_db_version' )
			|| false !== get_option( 'alc_installed_at' );
	}

	/** Move this site's data if it needs it. False when another request is doing that right now. */
	private static function maybeRun(): bool {
		if ( ! self::needed() ) {
			return true;
		}
		if ( ! add_option( self::LOCK, time(), '', false ) ) {
			// A lock older than five minutes is from a run that died.
			if ( (int) get_option( self::LOCK ) > time() - 5 * MINUTE_IN_SECONDS ) {
				return false;
			}
			update_option( self::LOCK, time(), false );
		}
		try {
			self::run();
		} finally {
			delete_option( self::LOCK );
		}
		return true;
	}

	private static function run(): void {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery -- a one-time rename of the plugin's own data.

		$wpdb->update( $wpdb->posts, array( 'post_type' => 'bignall_ol_link' ), array( 'post_type' => self::OLD_POST_TYPE ) );
		foreach ( self::POST_META as $key ) {
			$wpdb->update( $wpdb->postmeta, array( 'meta_key' => '_bignall_ol_' . $key ), array( 'meta_key' => '_alc_' . $key ) );
		}
		foreach ( self::TAXONOMIES as $old => $new ) {
			self::moveTerms( $old, $new );
		}
		$wpdb->update( $wpdb->termmeta, array( 'meta_key' => '_bignall_ol_domains' ), array( 'meta_key' => '_alc_domains' ) );

		self::moveClicks();
		self::updateContent();
		self::moveCron();

		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name IN ( '_transient_alc_wplus_offers', '_transient_timeout_alc_wplus_offers' ) OR option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_alc_jvz_name_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_alc_jvz_name_' ) . '%'
			)
		);
		foreach ( self::DROPPED as $option ) {
			delete_option( $option );
		}
		update_option( self::MOVED_OPTION, 1, false );
		delete_option( 'rewrite_rules' ); // They name the old query variable. WordPress rebuilds them.
		foreach ( self::OPTIONS as $name ) {
			self::moveOption( 'alc_' . $name, 'bignall_ol_' . $name );
		}
		// phpcs:enable
		wp_cache_flush();
	}

	/**
	 * Give terms their new taxonomy. If the old plugin was turned on again after the move, it
	 * made its starter networks a second time: those join the ones already here.
	 */
	private static function moveTerms( string $old, string $new ): void {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$twins = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT o.term_id, o.term_taxonomy_id AS old_id, MIN( n.term_taxonomy_id ) AS new_id
				FROM {$wpdb->term_taxonomy} o
				JOIN {$wpdb->terms} ot ON ot.term_id = o.term_id
				JOIN {$wpdb->terms} nt ON nt.name = ot.name
				JOIN {$wpdb->term_taxonomy} n ON n.term_id = nt.term_id AND n.taxonomy = %s AND n.parent = o.parent
				WHERE o.taxonomy = %s
				GROUP BY o.term_id, o.term_taxonomy_id",
				$new,
				$old
			)
		);
		foreach ( $twins as $twin ) {
			$wpdb->query( $wpdb->prepare( "UPDATE IGNORE {$wpdb->term_relationships} SET term_taxonomy_id = %d WHERE term_taxonomy_id = %d", $twin->new_id, $twin->old_id ) );
			$wpdb->delete( $wpdb->term_relationships, array( 'term_taxonomy_id' => $twin->old_id ) );
			$wpdb->delete( $wpdb->term_taxonomy, array( 'term_taxonomy_id' => $twin->old_id ) );
			$wpdb->delete( $wpdb->termmeta, array( 'term_id' => $twin->term_id ) );
			$wpdb->delete( $wpdb->terms, array( 'term_id' => $twin->term_id ) );
			$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->term_taxonomy} SET count = ( SELECT COUNT(*) FROM {$wpdb->term_relationships} WHERE term_taxonomy_id = %d ) WHERE term_taxonomy_id = %d", $twin->new_id, $twin->new_id ) );
		}
		$wpdb->update( $wpdb->term_taxonomy, array( 'taxonomy' => $new ), array( 'taxonomy' => $old ) );
		// phpcs:enable
	}

	private static function moveClicks(): void {
		global $wpdb;
		$table = new ClicksTable();
		$old   = $wpdb->prefix . 'alc_clicks';
		$new   = $table->tableName();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		if ( $old !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $old ) ) ) ) {
			return;
		}
		if ( ! $table->exists() ) {
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i RENAME TO %i', $old, $new ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange
			if ( $table->exists() ) {
				return;
			}
			// Some databases, such as WordPress Playground's, can't rename a table: copy it instead.
			$table->install();
		}
		$copied = $wpdb->query( $wpdb->prepare( 'INSERT INTO %i ( link_id, clicked_at, subid, referrer, ip_hash, user_agent ) SELECT link_id, clicked_at, subid, referrer, ip_hash, user_agent FROM %i', $new, $old ) );
		if ( false !== $copied ) {
			$wpdb->query( $wpdb->prepare( 'DROP TABLE %i', $old ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange
		}
		// phpcs:enable
	}

	/** The shortcode's new name, in posts and templates, in page builders' data and in widgets. */
	private static function updateContent(): void {
		global $wpdb;
		$opening = '%' . $wpdb->esc_like( '[alc_link' ) . '%';
		$closing = '%' . $wpdb->esc_like( '[/alc_link' ) . '%';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery
		$posts = (array) $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_content FROM {$wpdb->posts} WHERE post_content LIKE %s OR post_content LIKE %s", $opening, $closing ) );
		foreach ( $posts as $post ) {
			$wpdb->update( $wpdb->posts, array( 'post_content' => self::newNames( (string) $post->post_content ) ), array( 'ID' => (int) $post->ID ) );
		}
		$metas = (array) $wpdb->get_results( $wpdb->prepare( "SELECT meta_id, meta_value FROM {$wpdb->postmeta} WHERE meta_value LIKE %s OR meta_value LIKE %s", $opening, $closing ) );
		foreach ( $metas as $meta ) {
			$wpdb->update( $wpdb->postmeta, array( 'meta_value' => self::newNamesInMeta( (string) $meta->meta_value ) ), array( 'meta_id' => (int) $meta->meta_id ) );
		}
		// phpcs:enable

		foreach ( array( 'widget_block', 'widget_text', 'widget_custom_html' ) as $option ) {
			$widgets = get_option( $option );
			if ( is_array( $widgets ) ) {
				$updated = self::newNamesIn( $widgets );
				if ( $updated !== $widgets ) {
					update_option( $option, $updated );
				}
			}
		}
	}

	/** Content with the old shortcode under its new name. */
	public static function newNames( string $content ): string {
		return (string) preg_replace( '#\[(/?)alc_link(?=[\s\]/])#', '[$1bignall_ol_link', $content );
	}

	/** The same for a stored meta value. Serialized objects are left alone. */
	public static function newNamesInMeta( string $value ): string {
		if ( ! is_serialized( $value ) ) {
			return self::newNames( $value );
		}
		if ( preg_match( '/(^|[;{])[OCE]:\d+:/', $value ) ) {
			return $value;
		}
		$data = unserialize( $value, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- WordPress's own meta format; no objects.
		return false === $data ? $value : serialize( self::newNamesIn( $data ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
	}

	/**
	 * @param mixed $data Strings, or arrays of them.
	 * @return mixed
	 */
	private static function newNamesIn( $data ) {
		return map_deep( $data, static fn ( $value ) => is_string( $value ) ? self::newNames( $value ) : $value );
	}

	/** The twice-daily sync keeps its time. */
	private static function moveCron(): void {
		$next = wp_next_scheduled( 'alc_sync_offers' );
		if ( ! $next ) {
			return;
		}
		wp_unschedule_hook( 'alc_sync_offers' );
		if ( ! wp_next_scheduled( Bootstrap::SYNC_HOOK ) ) {
			wp_schedule_event( $next, 'twicedaily', Bootstrap::SYNC_HOOK );
		}
	}

	private static function moveOption( string $old, string $new ): void {
		$value = get_option( $old );
		if ( false === $value ) {
			return;
		}
		// One already there is this plugin's own, from before the old plugin was turned on again.
		if ( false === get_option( $new ) ) {
			add_option( $new, $value, '', false );
		}
		delete_option( $old );
	}
}
