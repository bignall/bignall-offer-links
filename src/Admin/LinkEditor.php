<?php
/**
 * The Offer Link edit screen and list table.
 *
 * @package BignallOL
 */

declare(strict_types=1);

namespace BignallOL\Admin;

use BignallOL\App;
use BignallOL\Clicks;
use BignallOL\Links;
use BignallOL\Settings;
use BignallOL\Networks;
use WP_Post;

final class LinkEditor {

	private const NONCE  = 'bignall_ol_save_link';
	private const FILTER = 'bignall_ol_network_filter';

	private const CATEGORY_FILTER = 'bignall_ol_category_filter';

	public static function init(): void {
		add_action( 'add_meta_boxes_' . Links::POST_TYPE, array( self::class, 'metaBoxes' ) );
		add_filter( 'wp_insert_post_data', array( self::class, 'filterSlug' ), 10, 2 );
		add_action( 'save_post_' . Links::POST_TYPE, array( self::class, 'save' ) );
		add_filter( 'manage_' . Links::POST_TYPE . '_posts_columns', array( self::class, 'columns' ) );
		add_action( 'manage_' . Links::POST_TYPE . '_posts_custom_column', array( self::class, 'column' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'quick_edit_custom_box', array( self::class, 'quickNetwork' ), 10, 2 );
		add_action( 'bulk_edit_custom_box', array( self::class, 'quickNetwork' ), 10, 2 );
		add_action( 'bulk_edit_posts', array( self::class, 'bulkSave' ), 10, 2 );
		add_action( 'restrict_manage_posts', array( self::class, 'networkFilter' ) );
		add_action( 'restrict_manage_posts', array( self::class, 'categoryFilter' ) );
		add_action( 'pre_get_posts', array( self::class, 'applyFilters' ) );
		add_filter( 'views_edit-' . Links::POST_TYPE, array( self::class, 'intro' ) );
	}

	/**
	 * A line under the Offer Links title saying what the links are for, with a link to Import
	 * Offers until there are some. Printed from the views filter, which runs just below the title.
	 *
	 * @param array<string, string> $views Status links above the list.
	 * @return array<string, string>
	 */
	public static function intro( array $views ): array {
		echo '<p class="bignall-ol-intro">' . esc_html__( 'Short, cloaked links to your affiliate offers from WarriorPlus, JVZoo and any other network.', 'bignall-offer-links' );
		$counts = (array) wp_count_posts( Links::POST_TYPE );
		if ( 0 === array_sum( array_map( 'intval', $counts ) ) && current_user_can( 'edit_posts' ) ) {
			printf(
				' <a href="%1$s">%2$s</a>',
				esc_url( add_query_arg( array( 'post_type' => Links::POST_TYPE, 'page' => ImportPage::SLUG ), admin_url( 'edit.php' ) ) ),
				esc_html__( 'Import your affiliate offers', 'bignall-offer-links' )
			);
		}
		echo '</p>';
		return $views;
	}

	public static function assets(): void {
		$screen = get_current_screen();
		if ( ! $screen || Links::POST_TYPE !== $screen->post_type ) {
			return;
		}
		wp_enqueue_script( 'bignall-ol-admin', App::url( 'assets/admin.js' ), array(), App::version(), true );
		wp_localize_script( 'bignall-ol-admin', 'bignallOlAdmin', array( 'copied' => __( 'Copied!', 'bignall-offer-links' ) ) );
		wp_enqueue_style( 'bignall-ol-admin', App::url( 'assets/admin.css' ), array(), App::version() );
	}

	/** The shortcode that renders a link on this site. */
	public static function shortcode( WP_Post $post ): string {
		return sprintf( '[bignall_ol_link slug="%s"]', $post->post_name );
	}

	/** A read-only field with a Copy button, for a URL or a shortcode. */
	public static function copyField( string $url ): string {
		return sprintf(
			'<span class="bignall-ol-copy"><input type="text" readonly value="%1$s" onfocus="this.select()" /> <button type="button" class="button button-small bignall-ol-copy-btn" data-url="%1$s">%2$s</button></span>',
			esc_attr( $url ),
			esc_html__( 'Copy', 'bignall-offer-links' )
		);
	}

	public static function statusBadge( int $post_id ): string {
		$request = Links::meta( $post_id, 'request_status' );
		$offer   = Links::meta( $post_id, 'offer_status' );
		if ( '' === $request && '' === $offer ) {
			return '';
		}
		$dead  = Links::isDead( $post_id );
		$label = 'inactive' === $offer ? __( 'Offer ended', 'bignall-offer-links' ) : ( '' !== $request ? $request : __( 'Active', 'bignall-offer-links' ) );
		return sprintf( '<span class="bignall-ol-badge %s">%s</span>', $dead ? 'bignall-ol-badge-dead' : 'bignall-ol-badge-ok', esc_html( $label ) );
	}

	/* -------------------------------------------------------------- */

	public static function metaBoxes(): void {
		add_meta_box( 'bignall_ol_link_details', __( 'Link Details', 'bignall-offer-links' ), array( self::class, 'renderDetails' ), null, 'normal', 'high' );
		add_meta_box( 'bignall_ol_link_stats', __( 'Clicks', 'bignall-offer-links' ), array( self::class, 'renderStats' ), null, 'side' );

		// The post type supports excerpts so the text has somewhere to live; show it as a
		// short description instead of WordPress's Excerpt box and its help text about themes.
		remove_meta_box( 'postexcerpt', Links::POST_TYPE, 'normal' );
		add_meta_box( 'bignall_ol_description', __( 'Short description', 'bignall-offer-links' ), array( self::class, 'renderDescription' ), null, 'normal', 'default' );
	}

	public static function renderDescription( WP_Post $post ): void {
		// The edit screen's own $post is already escaped, so read the saved text and escape that.
		$text = (string) get_post_field( 'post_excerpt', $post->ID, 'raw' );
		printf(
			'<label class="screen-reader-text" for="excerpt">%s</label><textarea rows="3" cols="40" name="excerpt" id="excerpt" class="large-text">%s</textarea><p class="description">%s</p>',
			esc_html__( 'Short description', 'bignall-offer-links' ),
			esc_textarea( $text ),
			esc_html__( 'A sentence or two about the product, for your own reference. It isn’t shown on the site yet.', 'bignall-offer-links' )
		);
	}

	public static function renderDetails( WP_Post $post ): void {
		wp_nonce_field( self::NONCE, 'bignall_ol_nonce' );
		$cloaked = 'publish' === $post->post_status ? Links::cloakedUrl( $post->ID ) : '';
		$dest    = Links::destination( $post->ID );
		$source  = App::instance()->sources->get( Links::meta( $post->ID, 'source' ) );
		$synced  = (int) Links::meta( $post->ID, 'synced_at' );
		?>
		<table class="form-table bignall-ol-form">
			<tr>
				<th><?php esc_html_e( 'Cloaked link', 'bignall-offer-links' ); ?></th>
				<td>
					<?php
					if ( $cloaked ) {
						echo self::copyField( $cloaked ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in copyField().
					} else {
						echo '<em>' . esc_html__( 'Publish this link to activate its cloaked URL.', 'bignall-offer-links' ) . '</em>';
					}
					?>
				</td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Shortcode', 'bignall-offer-links' ); ?></th>
				<td>
					<?php
					if ( $cloaked ) {
						echo self::copyField( self::shortcode( $post ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in copyField().
						echo '<p class="description">' . esc_html__( 'Paste into a post or page to show this link. Add text between [bignall_ol_link …] and [/bignall_ol_link] to change the link text.', 'bignall-offer-links' ) . '</p>';
					} else {
						echo '<em>' . esc_html__( 'Available once the link is published.', 'bignall-offer-links' ) . '</em>';
					}
					?>
				</td>
			</tr>
			<tr>
				<th><label for="bignall_ol_slug"><?php esc_html_e( 'Slug', 'bignall-offer-links' ); ?></label></th>
				<td>
					<code><?php echo esc_html( trailingslashit( home_url( (string) Settings::get( 'prefix' ) ) ) ); ?></code>
					<input type="text" id="bignall_ol_slug" name="bignall_ol_slug" value="<?php echo esc_attr( $post->post_name ); ?>" class="regular-text" />
				</td>
			</tr>
			<tr>
				<th><label for="bignall_ol_target_url"><?php esc_html_e( 'Affiliate URL', 'bignall-offer-links' ); ?></label></th>
				<td>
					<input type="url" id="bignall_ol_target_url" name="bignall_ol_target_url" value="<?php echo esc_attr( Links::meta( $post->ID, 'target_url' ) ); ?>" class="large-text" placeholder="https://" />
					<?php if ( $source && $source->hasOfferApi() ) : ?>
						<p class="description"><?php echo esc_html( sprintf( /* translators: %s: network name */ __( 'Kept up to date by the %s sync.', 'bignall-offer-links' ), $source->label() ) ); ?></p>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th><label for="bignall_ol_network"><?php esc_html_e( 'Network', 'bignall-offer-links' ); ?></label></th>
				<td>
					<?php
					$network  = Networks::of( $post->ID );
					$manual = $network && Networks::isManual( $post->ID );
					?>
					<select id="bignall_ol_network" name="bignall_ol_network">
						<option value="0">
							<?php
							echo $network && ! $manual
								/* translators: %s: network name */
								? esc_html( sprintf( __( 'Automatic (%s)', 'bignall-offer-links' ), $network->name ) )
								: esc_html__( 'Automatic', 'bignall-offer-links' );
							?>
						</option>
						<?php self::networkOptions( $manual ? $network->term_id : 0 ); ?>
					</select>
					<p class="description">
						<?php
						esc_html_e( 'Automatic sets the network from the affiliate URL when you save.', 'bignall-offer-links' );
						if ( current_user_can( 'manage_categories' ) ) {
							printf( ' <a href="%s">%s</a>', esc_url( NetworksPage::url() ), esc_html__( 'Networks and their domains', 'bignall-offer-links' ) );
						}
						?>
					</p>
				</td>
			</tr>
			<?php if ( $source ) : ?>
			<tr>
				<th><?php esc_html_e( 'Offer', 'bignall-offer-links' ); ?></th>
				<td>
					<?php
					echo esc_html( $source->label() );
					foreach ( array( 'vendor', 'offer_id' ) as $key ) {
						$value = Links::meta( $post->ID, $key );
						if ( '' !== $value ) {
							echo ' · ' . esc_html( $value );
						}
					}
					echo ' ' . self::statusBadge( $post->ID ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in statusBadge().
					if ( $synced ) {
						/* translators: %s: time ago */
						echo '<p class="description">' . esc_html( sprintf( __( 'Last synced %s ago.', 'bignall-offer-links' ), human_time_diff( $synced ) ) ) . '</p>';
					}
					?>
				</td>
			</tr>
			<?php endif; ?>
			<tr>
				<th><?php esc_html_e( 'Clicks go to', 'bignall-offer-links' ); ?></th>
				<td>
					<?php if ( $dest ) : ?>
						<a href="<?php echo esc_url( $dest ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $dest ); ?></a>
					<?php else : ?>
						<span class="bignall-ol-warn"><?php esc_html_e( 'No valid destination: this link shows a 404.', 'bignall-offer-links' ); ?></span>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th><label for="bignall_ol_redirect_type"><?php esc_html_e( 'Redirect type', 'bignall-offer-links' ); ?></label></th>
				<td>
					<select id="bignall_ol_redirect_type" name="bignall_ol_redirect_type">
						<option value=""><?php esc_html_e( 'Site default', 'bignall-offer-links' ); ?></option>
						<?php foreach ( Settings::redirectTypes() as $code => $label ) : ?>
							<option value="<?php echo esc_attr( (string) $code ); ?>" <?php selected( (int) Links::meta( $post->ID, 'redirect_type' ), $code ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
		</table>
		<?php
	}

	private static function networkOptions( int $selected ): void {
		foreach ( Networks::all() as $id => $term ) {
			printf( '<option value="%d" %s>%s</option>', (int) $id, selected( $selected, $id, false ), esc_html( $term->name ) );
		}
	}

	/** The links list, showing one network ("none" for links without a network). */
	private static function listUrl( string $network ): string {
		return add_query_arg( array( 'post_type' => Links::POST_TYPE, self::FILTER => $network ), admin_url( 'edit.php' ) );
	}

	/** The network or category the list is showing: a term ID, "none" or "". */
	private static function currentFilter( string $param, string $taxonomy ): string {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only filters a list.
		if ( isset( $_GET[ $param ] ) ) {
			$value = sanitize_key( wp_unslash( $_GET[ $param ] ) );
			return '0' === $value ? '' : $value;
		}
		// WordPress's own links (the Count and category columns) use a slug, in one of two forms.
		$slug = '';
		if ( isset( $_GET[ $taxonomy ] ) ) {
			$slug = sanitize_title( wp_unslash( $_GET[ $taxonomy ] ) );
		} elseif ( isset( $_GET['taxonomy'], $_GET['term'] ) && sanitize_key( wp_unslash( $_GET['taxonomy'] ) ) === $taxonomy ) {
			$slug = sanitize_title( wp_unslash( $_GET['term'] ) );
		}
		if ( '' !== $slug ) {
			$term = get_term_by( 'slug', $slug, $taxonomy );
			return $term ? (string) $term->term_id : '';
		}
		// phpcs:enable
		return '';
	}

	/** The network filter above the links list. */
	public static function networkFilter( string $post_type ): void {
		if ( Links::POST_TYPE !== $post_type ) {
			return;
		}
		$current = self::currentFilter( self::FILTER, Networks::TAXONOMY );
		printf(
			'<label class="screen-reader-text" for="bignall-ol-network-filter">%s</label><select name="%s" id="bignall-ol-network-filter"><option value="">%s</option>',
			esc_html__( 'Filter by network', 'bignall-offer-links' ),
			esc_attr( self::FILTER ),
			esc_html__( 'All networks', 'bignall-offer-links' )
		);
		foreach ( Networks::all() as $id => $term ) {
			if ( $term->count > 0 || (string) $id === $current ) {
				printf( '<option value="%d" %s>%s</option>', (int) $id, selected( $current, (string) $id, false ), esc_html( $term->name ) );
			}
		}
		printf( '<option value="none" %s>%s</option></select>', selected( $current, 'none', false ), esc_html__( 'No network', 'bignall-offer-links' ) );
	}

	/** The category filter above the links list, once there are categories. */
	public static function categoryFilter( string $post_type ): void {
		if ( Links::POST_TYPE !== $post_type || ! (int) wp_count_terms( array( 'taxonomy' => Links::TAXONOMY, 'hide_empty' => false ) ) ) {
			return;
		}
		echo '<label class="screen-reader-text" for="bignall-ol-category-filter">' . esc_html__( 'Filter by category', 'bignall-offer-links' ) . '</label>';
		wp_dropdown_categories(
			array(
				'taxonomy'          => Links::TAXONOMY,
				'name'              => self::CATEGORY_FILTER,
				'id'                => 'bignall-ol-category-filter',
				'class'             => '',
				'show_option_all'   => __( 'All categories', 'bignall-offer-links' ),
				'show_option_none'  => __( 'No category', 'bignall-offer-links' ),
				'option_none_value' => 'none',
				'selected'          => self::currentFilter( self::CATEGORY_FILTER, Links::TAXONOMY ) ?: '0',
				'hierarchical'      => true,
				'hide_empty'        => false,
				'orderby'           => 'name',
			)
		);
	}

	public static function applyFilters( \WP_Query $query ): void {
		global $pagenow;
		if ( 'edit.php' !== $pagenow || ! $query->is_main_query() || Links::POST_TYPE !== $query->get( 'post_type' ) ) {
			return;
		}
		$tax_query = (array) ( $query->get( 'tax_query' ) ?: array() );
		$filters   = array(
			self::FILTER          => Networks::TAXONOMY,
			self::CATEGORY_FILTER => Links::TAXONOMY,
		);
		foreach ( $filters as $param => $taxonomy ) {
			$value = self::currentFilter( $param, $taxonomy );
			if ( '' !== $value ) {
				// A category includes the links in its subcategories.
				$tax_query[] = 'none' === $value
					? array( 'taxonomy' => $taxonomy, 'operator' => 'NOT EXISTS' )
					: array( 'taxonomy' => $taxonomy, 'terms' => absint( $value ) );
			}
		}
		if ( $tax_query ) {
			$query->set( 'tax_query', $tax_query );
		}
	}

	/** Network choice in Quick Edit and Bulk Edit. Starts on "No change" in both. */
	public static function quickNetwork( string $col, string $post_type ): void {
		if ( 'bignall_ol_network' !== $col || Links::POST_TYPE !== $post_type ) {
			return;
		}
		?>
		<fieldset class="inline-edit-col-right">
			<div class="inline-edit-col">
				<label class="alignleft">
					<span class="title"><?php esc_html_e( 'Network', 'bignall-offer-links' ); ?></span>
					<select name="bignall_ol_quick_network">
						<option value=""><?php esc_html_e( '&mdash; No Change &mdash;', 'bignall-offer-links' ); ?></option>
						<option value="0"><?php esc_html_e( 'Automatic', 'bignall-offer-links' ); ?></option>
						<?php self::networkOptions( 0 ); ?>
					</select>
				</label>
			</div>
		</fieldset>
		<?php
	}

	/** Quick Edit. */
	private static function quickSave( int $post_id ): void {
		if ( ! isset( $_POST['bignall_ol_quick_network'], $_POST['_inline_edit'] )
			|| ! is_numeric( $_POST['bignall_ol_quick_network'] )
			|| ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_inline_edit'] ) ), 'inlineeditnonce' )
			|| ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		Networks::choose( $post_id, absint( $_POST['bignall_ol_quick_network'] ) );
	}

	/**
	 * Bulk Edit. WordPress has checked the nonce and that the user may edit each of these posts.
	 *
	 * @param list<int>            $updated Posts that were updated.
	 * @param array<string, mixed> $data    Submitted form.
	 */
	public static function bulkSave( array $updated, array $data ): void {
		$network = $data['bignall_ol_quick_network'] ?? '';
		if ( ! is_numeric( $network ) ) {
			return;
		}
		foreach ( $updated as $post_id ) {
			if ( Links::POST_TYPE === get_post_type( $post_id ) ) {
				Networks::choose( (int) $post_id, absint( $network ) );
			}
		}
	}

	public static function renderStats( WP_Post $post ): void {
		printf(
			'<p>%s <strong>%s</strong><br>%s <strong>%s</strong><br>%s <strong>%s</strong></p>',
			esc_html__( 'Total:', 'bignall-offer-links' ),
			esc_html( number_format_i18n( Clicks::count( $post->ID ) ) ),
			esc_html__( 'Last 30 days:', 'bignall-offer-links' ),
			esc_html( number_format_i18n( Clicks::count( $post->ID, 30 ) ) ),
			esc_html__( 'Last 7 days:', 'bignall-offer-links' ),
			esc_html( number_format_i18n( Clicks::count( $post->ID, 7 ) ) )
		);
	}

	private static function nonceOk(): bool {
		return isset( $_POST['bignall_ol_nonce'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_POST['bignall_ol_nonce'] ) ), self::NONCE );
	}

	/**
	 * The post type isn't public, so WordPress shows no permalink editor; take the slug field.
	 *
	 * @param array<string, mixed> $data    Post data.
	 * @param array<string, mixed> $postarr Raw post array.
	 * @return array<string, mixed>
	 */
	public static function filterSlug( array $data, array $postarr ): array {
		if ( Links::POST_TYPE !== $data['post_type'] || ! isset( $_POST['bignall_ol_slug'] ) || ! self::nonceOk() ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in nonceOk().
			return $data;
		}
		$slug = sanitize_title( wp_unslash( $_POST['bignall_ol_slug'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in nonceOk().
		if ( '' !== $slug ) {
			$data['post_name'] = wp_unique_post_slug( $slug, (int) ( $postarr['ID'] ?? 0 ), (string) $data['post_status'], Links::POST_TYPE, 0 );
		}
		return $data;
	}

	public static function save( int $post_id ): void {
		self::quickSave( $post_id );
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! self::nonceOk() || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$url = esc_url_raw( wp_unslash( $_POST['bignall_ol_target_url'] ?? '' ), array( 'http', 'https' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in nonceOk().
		Links::setMeta( $post_id, 'target_url', $url );
		Networks::choose( $post_id, absint( $_POST['bignall_ol_network'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in nonceOk().

		$type = absint( $_POST['bignall_ol_redirect_type'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in nonceOk().
		Links::setMeta( $post_id, 'redirect_type', array_key_exists( $type, Settings::redirectTypes() ) ? $type : '' );
	}

	/* -------------------------------------------------------------- */

	/**
	 * @param array<string, string> $cols Columns.
	 * @return array<string, string>
	 */
	public static function columns( array $cols ): array {
		$new = array();
		foreach ( $cols as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'title' === $key ) {
				$new['bignall_ol_url']       = __( 'Cloaked URL', 'bignall-offer-links' );
				$new['bignall_ol_shortcode'] = __( 'Shortcode', 'bignall-offer-links' );
				$new['bignall_ol_network']   = __( 'Network', 'bignall-offer-links' );
				$new['bignall_ol_clicks']    = __( 'Clicks (30d / total)', 'bignall-offer-links' );
			}
		}
		return $new;
	}

	public static function column( string $col, int $post_id ): void {
		switch ( $col ) {
			case 'bignall_ol_url':
				echo 'publish' === get_post_status( $post_id ) ? self::copyField( Links::cloakedUrl( $post_id ) ) : '&mdash;'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				break;
			case 'bignall_ol_shortcode':
				$post = get_post( $post_id );
				echo $post && 'publish' === $post->post_status ? self::copyField( self::shortcode( $post ) ) : '&mdash;'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				break;
			case 'bignall_ol_network':
				$network = Networks::of( $post_id );
				if ( $network ) {
					printf( '<a href="%s">%s</a>', esc_url( self::listUrl( (string) $network->term_id ) ), esc_html( $network->name ) );
				} else {
					echo '&mdash;';
				}
				$vendor = Links::meta( $post_id, 'vendor' );
				if ( '' !== $vendor ) {
					echo '<br><small>' . esc_html( $vendor ) . '</small>';
				}
				echo ' ' . self::statusBadge( $post_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				break;
			case 'bignall_ol_clicks':
				echo (int) Clicks::count( $post_id, 30 ) . ' / ' . (int) Clicks::count( $post_id );
				break;
		}
	}
}
