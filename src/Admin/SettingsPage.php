<?php
/**
 * Offer Links → Settings.
 *
 * @package BignallOL
 */

declare(strict_types=1);

namespace BignallOL\Admin;

use BignallOL\App;
use BignallOL\Links;
use BignallOL\Settings;
use BignallOL\Sources\WarriorPlus\ApiClient;
use BignallOL\Vendor\Bignall\WPFoundation\Admin\Tabs;
use BignallOL\Vendor\Bignall\WPFoundation\Plugin;

final class SettingsPage {

	public const SLUG = 'bignall-ol-settings';

	private const TEST_FORM = 'bignall-ol-test-api';

	private static Plugin $plugin;

	public static function init( Plugin $plugin ): void {
		self::$plugin = $plugin;
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'admin_post_bignall_ol_test_api', array( self::class, 'handleTest' ) );
		add_filter( 'plugin_action_links_' . $plugin->basename(), array( self::class, 'pluginLinks' ) );
		add_filter( 'plugin_row_meta', array( self::class, 'rowMeta' ), 10, 2 );
	}

	public static function url(): string {
		return admin_url( 'edit.php?post_type=' . Links::POST_TYPE . '&page=' . self::SLUG );
	}

	public static function assets( string $hook ): void {
		if ( Links::POST_TYPE . '_page_' . self::SLUG === $hook ) {
			wp_enqueue_script( 'bignall-ol-settings', App::url( 'assets/settings.js' ), array( Tabs::enqueue() ), App::version(), true );
		}
	}

	public static function menu(): void {
		add_submenu_page( 'edit.php?post_type=' . Links::POST_TYPE, __( 'Offer Links Settings', 'bignall-offer-links' ), __( 'Settings', 'bignall-offer-links' ), 'manage_options', self::SLUG, array( self::class, 'render' ) );
	}

	/**
	 * @param array<string, string> $links Action links.
	 * @return array<string, string>
	 */
	public static function pluginLinks( array $links ): array {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'bignall-offer-links' ) . '</a>' );
		return $links;
	}

	/**
	 * A "Recommendation Shelf Affiliate Tools" link under the description on the Plugins screen, until Affiliate Tools is active.
	 *
	 * @param array<int|string, string> $meta Row meta links.
	 * @param string                    $file Plugin file of the row.
	 * @return array<int|string, string>
	 */
	public static function rowMeta( array $meta, string $file ): array {
		if ( $file === self::$plugin->basename() && ! self::proActive() ) {
			$meta[] = self::external( self::PRO_URL, __( 'Recommendation Shelf Affiliate Tools', 'bignall-offer-links' ) );
		}
		return $meta;
	}

	private const WTB_URL = 'https://rbcreativesolutions.net/bignall-recommendation-shelf/';
	private const PRO_URL = 'https://rbcreativesolutions.net/bignall-recommendation-shelf-affiliate-tools/';

	/** Pro is loaded. Checked by class, so it doesn't depend on Pro's folder name. */
	private static function proActive(): bool {
		return class_exists( 'BignallRSAffiliateTools\App', false ) || class_exists( 'WhereToBuyPro\App', false );
	}

	private static function external( string $url, string $text ): string {
		return sprintf(
			'<a href="%1$s" target="_blank" rel="noopener">%2$s<span class="screen-reader-text"> %3$s</span></a>',
			esc_url( $url ),
			esc_html( $text ),
			esc_html__( '(opens in a new tab)', 'bignall-offer-links' )
		);
	}

	/** A short note at the bottom of Settings about Recommendation Shelf and its Affiliate Tools add-on. Hidden once Affiliate Tools is active. */
	private static function companions(): void {
		if ( self::proActive() ) {
			return;
		}
		$wtb = is_plugin_active( 'bignall-recommendation-shelf/bignall-recommendation-shelf.php' ) || is_plugin_active( 'where-to-buy/where-to-buy.php' );
		?>
		<p class="bignall-ol-companions">
			<?php
			if ( ! $wtb ) {
				printf(
					/* translators: %s: link to Recommendation Shelf. */
					esc_html__( 'Recommending products? %s (free) shows a photo, a short description and a button for each store, and can use these cloaked links.', 'bignall-offer-links' ),
					self::external( self::WTB_URL, __( 'Recommendation Shelf', 'bignall-offer-links' ) ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in external().
				);
				echo ' ';
			}
			printf(
				/* translators: %s: link to Recommendation Shelf Affiliate Tools. */
				esc_html__( '%s turns your WarriorPlus and JVZoo offers into Recommendation Shelf items in one step and counts clicks for each item.', 'bignall-offer-links' ),
				self::external( self::PRO_URL, __( 'Recommendation Shelf Affiliate Tools', 'bignall-offer-links' ) ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in external().
			);
			?>
		</p>
		<?php
	}

	public static function handleTest(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'bignall-offer-links' ), 403 );
		}
		check_admin_referer( 'bignall_ol_test_api' );

		$r = ( new ApiClient( Settings::warriorPlusApiKey() ) )->get( '/affiliate_requests', array( 'as' => 'affiliate', 'limit' => 1 ) );
		if ( is_wp_error( $r ) ) {
			Notices::flash( 'error', $r->get_error_message() );
		} else {
			Notices::flash( 'success', __( 'Connected to WarriorPlus. Your API key works.', 'bignall-offer-links' ) );
		}
		wp_safe_redirect( self::url() );
		exit;
	}

	public static function render(): void {
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Offer Links Settings', 'bignall-offer-links' ); ?></h1>
			<?php settings_errors(); ?>
			<form method="post" action="options.php" id="bignall-ol-settings-form">
				<?php
				settings_fields( Settings::GROUP );
				( new Tabs( 'bignall-ol-settings-tabs', __( 'Settings sections', 'bignall-offer-links' ) ) )
					->tab( 'bignall-ol-settings-general', __( 'General', 'bignall-offer-links' ), array( self::class, 'renderGeneral' ) )
					->tab( 'bignall-ol-settings-uninstall', __( 'Uninstall', 'bignall-offer-links' ), array( self::class, 'renderUninstall' ), attention: (bool) Settings::get( 'remove_data' ) )
					->footer( static fn () => submit_button() )
					->warnOnLeave()
					->render();
				?>
			</form>

			<?php // The button for this is beside the API key: a form can't be inside another form. ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="<?php echo esc_attr( self::TEST_FORM ); ?>">
				<input type="hidden" name="action" value="bignall_ol_test_api" />
				<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'bignall_ol_test_api' ) ); ?>" />
			</form>

			<?php self::uninstallWarning(); ?>
			<?php self::companions(); ?>
		</div>
		<?php
	}

	/** Asked by settings.js before saving with the uninstall box ticked. */
	private static function uninstallWarning(): void {
		$count = array_sum( array_map( 'intval', array_diff_key( (array) wp_count_posts( Links::POST_TYPE ), array( 'auto-draft' => 0 ) ) ) );
		?>
		<dialog id="bignall-ol-uninstall-warning" class="bignall-ol-warning" aria-labelledby="bignall-ol-uninstall-warning-title" data-mark="<?php esc_attr_e( 'Deleting the plugin will delete your data', 'bignall-offer-links' ); ?>">
			<h2 id="bignall-ol-uninstall-warning-title"><?php esc_html_e( 'Are you sure you want your links deleted?', 'bignall-offer-links' ); ?></h2>
			<p><?php esc_html_e( 'You ticked “Delete all links, click history and settings”. If you save this and later delete Bignall Offer Links from this site, you’ll lose:', 'bignall-offer-links' ); ?></p>
			<ul>
				<?php if ( $count ) : ?>
					<li>
						<?php
						/* translators: %s: number of links */
						echo esc_html( sprintf( _n( '%s offer link, with its categories and networks', 'All %s offer links, with their categories and networks', $count, 'bignall-offer-links' ), number_format_i18n( $count ) ) );
						?>
					</li>
				<?php endif; ?>
				<li><?php esc_html_e( 'Your whole click history', 'bignall-offer-links' ); ?></li>
				<li><?php esc_html_e( 'Your settings, including your saved API key', 'bignall-offer-links' ); ?></li>
			</ul>
			<p><strong><?php esc_html_e( 'Links you’ve already shared will stop working, and this can’t be undone.', 'bignall-offer-links' ); ?></strong></p>
			<p><?php esc_html_e( 'Nothing is deleted today, and turning the plugin off never deletes anything.', 'bignall-offer-links' ); ?></p>
			<p class="bignall-ol-warning__buttons">
				<button type="button" class="button button-primary" data-answer="keep" autofocus><?php esc_html_e( 'Keep my data', 'bignall-offer-links' ); ?></button>
				<button type="button" class="button bignall-ol-warning__delete" data-answer="delete"><?php esc_html_e( 'Yes, delete it all with the plugin', 'bignall-offer-links' ); ?></button>
				<button type="button" class="button-link" data-answer="back"><?php esc_html_e( 'Go back', 'bignall-offer-links' ); ?></button>
			</p>
			<p class="description"><?php esc_html_e( '“Keep my data” unticks the box and saves your other changes. “Go back” saves nothing.', 'bignall-offer-links' ); ?></p>
		</dialog>
		<?php
	}

	/** A checkbox for an on/off setting. */
	private static function flag( string $key, string $label ): void {
		printf(
			'<label><input type="checkbox" name="%s[%s]" value="1" %s /> %s</label><br>',
			esc_attr( Settings::OPTION ),
			esc_attr( $key ),
			checked( (int) Settings::get( $key ), 1, false ),
			esc_html( $label )
		);
	}

	public static function renderGeneral(): void {
		$s         = Settings::all();
		$name      = Settings::OPTION;
		$key_const = defined( Settings::API_KEY_CONSTANT ) || defined( 'ALC_WARRIORPLUS_API_KEY' );
		$has_key   = '' !== Settings::warriorPlusApiKey();
		?>
				<h2 class="bignall-ol-tab-title"><?php esc_html_e( 'General settings', 'bignall-offer-links' ); ?></h2>
				<h3 id="bignall-ol-warriorplus">WarriorPlus</h3>
				<table class="form-table">
					<tr>
						<th><label for="bignall_ol_wp_api_key"><?php esc_html_e( 'API key', 'bignall-offer-links' ); ?></label></th>
						<td>
							<?php if ( $key_const ) : ?>
								<p><?php echo wp_kses_post( sprintf( /* translators: %s: constant name */ __( 'Set in <code>wp-config.php</code> with <code>%s</code>.', 'bignall-offer-links' ), defined( Settings::API_KEY_CONSTANT ) ? Settings::API_KEY_CONSTANT : 'ALC_WARRIORPLUS_API_KEY' ) ); ?></p>
							<?php else : ?>
								<input type="password" id="bignall_ol_wp_api_key" name="<?php echo esc_attr( $name ); ?>[wp_api_key]" value="" class="regular-text" autocomplete="new-password" placeholder="<?php echo $has_key ? esc_attr__( 'Saved – leave blank to keep', 'bignall-offer-links' ) : ''; ?>" />
								<?php if ( $has_key ) : ?>
									<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[wp_api_key_clear]" value="1" /> <?php esc_html_e( 'Remove saved key', 'bignall-offer-links' ); ?></label>
								<?php endif; ?>
								<p class="description">
									<?php
									echo wp_kses_post(
										sprintf(
											/* translators: 1: URL, 2: constant name */
											__( 'Get it from <a href="%1$s" target="_blank" rel="noopener">WarriorPlus → My Account → API Key</a>. To keep it out of the database, define <code>%2$s</code> in wp-config.php instead.', 'bignall-offer-links' ),
											'https://warriorplus.com/account/api',
											Settings::API_KEY_CONSTANT
										)
									);
									?>
								</p>
							<?php endif; ?>
							<?php if ( $has_key ) : ?>
								<p><button type="submit" class="button" form="<?php echo esc_attr( self::TEST_FORM ); ?>"><?php esc_html_e( 'Test WarriorPlus connection', 'bignall-offer-links' ); ?></button></p>
								<?php if ( ! $key_const ) : ?>
									<p class="description"><?php esc_html_e( 'This tests the saved key, so save a new one first.', 'bignall-offer-links' ); ?></p>
								<?php endif; ?>
							<?php endif; ?>
						</td>
					</tr>
					<tr id="bignall-ol-sync">
						<th><?php esc_html_e( 'Sync', 'bignall-offer-links' ); ?></th>
						<td>
							<?php
							self::flag( 'auto_sync', __( 'Check my offers twice a day and update links (new affiliate URLs, renamed offers, paused or ended offers)', 'bignall-offer-links' ) );
							self::flag( 'auto_create', __( 'Also create links automatically for newly approved offers', 'bignall-offer-links' ) );
							?>
						</td>
					</tr>
				</table>

				<h3><?php esc_html_e( 'Links', 'bignall-offer-links' ); ?></h3>
				<table class="form-table">
					<tr>
						<th><label for="bignall_ol_prefix"><?php esc_html_e( 'Link prefix', 'bignall-offer-links' ); ?></label></th>
						<td>
							<code><?php echo esc_html( trailingslashit( home_url() ) ); ?></code><input type="text" id="bignall_ol_prefix" name="<?php echo esc_attr( $name ); ?>[prefix]" value="<?php echo esc_attr( (string) $s['prefix'] ); ?>" class="small-text" /><code>/your-slug/</code>
							<p class="description"><?php esc_html_e( 'Changing this breaks links you have already shared elsewhere.', 'bignall-offer-links' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><label for="bignall_ol_inactive_url"><?php esc_html_e( 'Fallback URL', 'bignall-offer-links' ); ?></label></th>
						<td>
							<input type="url" id="bignall_ol_inactive_url" name="<?php echo esc_attr( $name ); ?>[inactive_url]" value="<?php echo esc_attr( (string) $s['inactive_url'] ); ?>" class="large-text" placeholder="https://" />
							<p class="description"><?php esc_html_e( 'Where to send clicks on links to offers you can no longer earn from (you were paused or banned, or the offer ended). Leave blank to keep sending them to the offer.', 'bignall-offer-links' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><label for="bignall_ol_redirect"><?php esc_html_e( 'Default redirect', 'bignall-offer-links' ); ?></label></th>
						<td>
							<select id="bignall_ol_redirect" name="<?php echo esc_attr( $name ); ?>[redirect_type]">
								<?php foreach ( Settings::redirectTypes() as $code => $label ) : ?>
									<option value="<?php echo esc_attr( (string) $code ); ?>" <?php selected( (int) $s['redirect_type'], $code ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr id="bignall-ol-shortcode">
						<th><?php esc_html_e( 'Shortcode links', 'bignall-offer-links' ); ?></th>
						<td>
							<?php
							self::flag( 'nofollow', __( 'Add rel="nofollow"', 'bignall-offer-links' ) );
							self::flag( 'sponsored', __( 'Add rel="sponsored" (Google’s recommendation for affiliate links)', 'bignall-offer-links' ) );
							self::flag( 'new_tab', __( 'Open in a new tab', 'bignall-offer-links' ) );
							?>
						</td>
					</tr>
					<tr id="bignall-ol-tracking">
						<th><?php esc_html_e( 'Tracking', 'bignall-offer-links' ); ?></th>
						<td>
							<?php
							self::flag( 'track_clicks', __( 'Count clicks', 'bignall-offer-links' ) );
							self::flag( 'ignore_bots', __( 'Ignore bots and link previews', 'bignall-offer-links' ) );
							self::flag( 'pass_query', __( 'Pass query-string parameters through to the destination', 'bignall-offer-links' ) );
							?>
						</td>
					</tr>
				</table>
		<?php
	}

	public static function renderUninstall(): void {
		?>
		<h2 class="bignall-ol-tab-title"><?php esc_html_e( 'Uninstall settings', 'bignall-offer-links' ); ?></h2>
		<p><?php esc_html_e( 'Turning the plugin off always keeps everything. Deleting it does too, unless you tick this box.', 'bignall-offer-links' ); ?></p>
		<p id="bignall-ol-uninstall"><?php self::flag( 'remove_data', __( 'Delete all links, click history and settings when the plugin is deleted', 'bignall-offer-links' ) ); ?></p>
		<?php
	}
}
