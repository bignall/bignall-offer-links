<?php
/**
 * Offer Links → Setup Checklist: what's left to set up, with progress in the menu.
 *
 * Steps tick themselves when they're done. Those that can also be done some other way, or that
 * aren't for everyone, can be ticked by hand. Once every step is ticked, or when the owner hides
 * it, the checklist leaves the menu; Help and About still link to it.
 *
 * @package BignallOL
 */

declare(strict_types=1);

namespace BignallOL\Admin;

use BignallOL\App;
use BignallOL\Links;
use BignallOL\Settings;

final class SetupPage {

	public const SLUG = 'bignall-ol-setup';

	/** Steps ticked by hand, whether it's hidden or has been opened, and the last count of steps done. */
	public const OPTION = 'bignall_ol_setup';

	private const ACTION = 'bignall_ol_setup';

	public static function init(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ), 97 );
		add_action( 'admin_head', array( self::class, 'menuProgress' ) );
		add_action( 'adminmenu', array( self::class, 'moveFirst' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
		add_action( 'admin_notices', array( self::class, 'notice' ) );
	}

	public static function url(): string {
		return admin_url( self::parent() . '&page=' . self::SLUG );
	}

	private static function parent(): string {
		return 'edit.php?post_type=' . Links::POST_TYPE;
	}

	/** @return array{done: list<string>, hidden: bool, seen: bool, progress: list<int>} */
	private static function state(): array {
		$state = get_option( self::OPTION, array() );
		$state = is_array( $state ) ? $state : array();
		return array(
			'done'     => array_values( array_map( 'strval', (array) ( $state['done'] ?? array() ) ) ),
			'hidden'   => ! empty( $state['hidden'] ),
			'seen'     => ! empty( $state['seen'] ),
			'progress' => array_values( array_map( 'intval', (array) ( $state['progress'] ?? array() ) ) ),
		);
	}

	/** @param array{done: list<string>, hidden: bool, seen: bool, progress: list<int>} $state */
	private static function save( array $state ): void {
		update_option( self::OPTION, $state, false );
	}

	public static function menu(): void {
		add_submenu_page( self::parent(), __( 'Offer Links Setup Checklist', 'bignall-offer-links' ), __( 'Setup Checklist', 'bignall-offer-links' ), 'manage_options', self::SLUG, array( self::class, 'render' ) );
	}

	private static function isCurrent(): bool {
		$screen = get_current_screen();
		return null !== $screen && Links::POST_TYPE . '_page_' . self::SLUG === $screen->id;
	}

	/**
	 * Just before the menu is printed: add the progress bar, or take the checklist out of the menu
	 * when it's finished or hidden. (Taking it out any earlier would stop the page from opening.)
	 */
	public static function menuProgress(): void {
		global $submenu;
		if ( ! current_user_can( 'manage_options' ) || empty( $submenu[ self::parent() ] ) ) {
			return;
		}
		$state = self::state();
		if ( ! $state['hidden'] ) {
			// Only counted afresh on our own screens, so other screens don't pay for it.
			if ( 2 !== count( $state['progress'] ) || Footer::isOurs() ) {
				$progress = self::progress( self::groups() );
				if ( $progress !== $state['progress'] ) {
					$state['progress'] = $progress;
					self::save( $state );
				}
			}
			list( $done, $total ) = $state['progress'];
			if ( $done < $total || self::isCurrent() ) {
				foreach ( $submenu[ self::parent() ] as $i => $item ) {
					if ( self::SLUG === $item[2] ) {
						$submenu[ self::parent() ][ $i ][0] .= self::bar( $done, $total ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- no other way to update a menu title.
					}
				}
				return;
			}
		}
		remove_submenu_page( self::parent(), self::SLUG );
	}

	/** Steps done as a bar, and in words for screen readers. */
	private static function bar( int $done, int $total ): string {
		return sprintf(
			'<span class="bignall-ol-setup-bar" aria-hidden="true"><span style="width:%1$d%%"></span></span><span class="screen-reader-text"> %2$s</span>',
			$total > 0 ? (int) round( 100 * $done / $total ) : 0,
			esc_html( self::count( $done, $total ) )
		);
	}

	private static function count( int $done, int $total ): string {
		/* translators: 1: number of steps done, 2: number of steps */
		return sprintf( __( '%1$s of %2$s done', 'bignall-offer-links' ), number_format_i18n( $done ), number_format_i18n( $total ) );
	}

	/**
	 * Right after the menu is printed: move the checklist to the top of ours. Registering it first
	 * would also make "Offer Links" itself open the checklist instead of the links.
	 */
	public static function moveFirst(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_print_inline_script_tag(
			'(function(){var a=document.querySelector(\'#adminmenu .wp-submenu a[href$="page=' . self::SLUG . '"]\');if(!a){return;}'
			. 'var li=a.parentNode,ul=li.parentNode,head=ul.querySelector(".wp-submenu-head");ul.insertBefore(li,head?head.nextSibling:ul.firstChild);})();'
		);
	}

	public static function assets( string $hook ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// The menu, on every screen.
		wp_register_style( 'bignall-ol-setup-menu', false, array(), App::version() );
		wp_enqueue_style( 'bignall-ol-setup-menu' );
		wp_add_inline_style(
			'bignall-ol-setup-menu',
			'#adminmenu .bignall-ol-setup-bar{display:block;height:4px;margin:7px 0 3px;border-radius:2px;background:rgba(140,143,148,.4);overflow:hidden}'
			. '#adminmenu .bignall-ol-setup-bar span{display:block;height:100%;border-radius:2px;background:#4ab866}'
		);
		if ( Links::POST_TYPE . '_page_' . self::SLUG === $hook ) {
			// About's styles too, for "Made with ♥" at the bottom.
			wp_enqueue_style( 'bignall-ol-about', App::url( 'assets/about.css' ), array(), App::version() );
			wp_enqueue_style( 'bignall-ol-setup', App::url( 'assets/setup.css' ), array( 'dashicons' ), App::version() );
		}
	}

	/**
	 * The steps, in groups. "manual" is the text of the link that ticks a step by hand, or '' for
	 * steps that can only tick themselves.
	 *
	 * @return array<string, list<array{key: string, title: string, text: string, done: bool, ticked: bool, optional: bool, url: string, button: string, manual: string}>>
	 */
	private static function groups(): array {
		$ticked = self::state()['done'];
		$skip   = __( 'Skip this', 'bignall-offer-links' );
		$s      = Settings::all();
		$first  = self::published();
		$list   = admin_url( 'edit.php?post_type=' . Links::POST_TYPE );
		$import = ImportPage::url();

		$step = static function ( string $key, string $title, string $text, bool $done, string $url, string $button, string $manual = '', bool $optional = false ) use ( $ticked ): array {
			return array(
				'key'      => $key,
				'title'    => $title,
				'text'     => $text,
				'done'     => $done,
				'ticked'   => ! $done && '' !== $manual && in_array( $key, $ticked, true ),
				'optional' => $optional,
				'url'      => $url,
				'button'   => $button,
				'manual'   => $manual,
			);
		};

		return array(
			__( 'Get ready', 'bignall-offer-links' ) => array(
				$step(
					'permalinks',
					__( 'Turn on readable web addresses', 'bignall-offer-links' ),
					__( 'In WordPress’s Permalinks settings, choose anything except “Plain”. Your links then look like /go/offer-name/ instead of ?bignall_ol=offer-name.', 'bignall-offer-links' ),
					'' !== (string) get_option( 'permalink_structure' ),
					admin_url( 'options-permalink.php' ),
					__( 'Open Permalinks', 'bignall-offer-links' )
				),
				$step(
					'prefix',
					__( 'Choose the word in your links', 'bignall-offer-links' ),
					sprintf(
						/* translators: %s: example link */
						__( 'Your links look like %s. Change the middle word now if you want to: changing it later breaks links you’ve already shared.', 'bignall-offer-links' ),
						home_url( '/' . $s['prefix'] . '/offer-name/' )
					),
					$s['prefix'] !== Settings::defaults()['prefix'],
					SettingsPage::url() . '#bignall_ol_prefix',
					__( 'Change it', 'bignall-offer-links' ),
					__( 'It’s fine as it is', 'bignall-offer-links' )
				),
				$step(
					'warriorplus',
					__( 'Connect WarriorPlus', 'bignall-offer-links' ),
					__( 'If you promote WarriorPlus offers, add your API key and they’re listed for you to pick from. For every other network, you paste your links.', 'bignall-offer-links' ),
					'' !== Settings::warriorPlusApiKey(),
					SettingsPage::url() . '#bignall-ol-warriorplus',
					__( 'Add your API key', 'bignall-offer-links' ),
					$skip,
					true
				),
			),
			__( 'Make your first link', 'bignall-offer-links' ) => array(
				$step(
					'link',
					__( 'Create a link', 'bignall-offer-links' ),
					__( 'Tick your WarriorPlus offers, or paste your affiliate links from any network. Each one gets a short link on your site.', 'bignall-offer-links' ),
					$first > 0,
					$import,
					__( 'Import offers', 'bignall-offer-links' )
				),
				$step(
					'try',
					__( 'Try it out', 'bignall-offer-links' ),
					__( 'Copy a link from the list, open it, and check that it goes to the right offer.', 'bignall-offer-links' ),
					self::published( '_bignall_ol_clicks' ) > 0,
					$list,
					__( 'Open your links', 'bignall-offer-links' ),
					__( 'I’ve tried it', 'bignall-offer-links' )
				),
				$step(
					'use',
					__( 'Put a link in a post or page', 'bignall-offer-links' ),
					__( 'Paste its shortcode or its short address where you mention the offer.', 'bignall-offer-links' ),
					self::isUsed(),
					$list,
					__( 'Copy a link', 'bignall-offer-links' ),
					__( 'I use them somewhere else', 'bignall-offer-links' )
				),
			),
			__( 'Look after your readers and your earnings', 'bignall-offer-links' ) => array(
				$step(
					'disclosure',
					__( 'Tell readers you may earn from links', 'bignall-offer-links' ),
					__( 'Say so near your links or on a page of its own. Most affiliate networks ask for it, and so does the law in many countries.', 'bignall-offer-links' ),
					false,
					admin_url( 'post-new.php?post_type=page' ),
					__( 'Write a page', 'bignall-offer-links' ),
					__( 'I’ve done this', 'bignall-offer-links' )
				),
				$step(
					'fallback',
					__( 'Choose a page for ended offers', 'bignall-offer-links' ),
					__( 'When a WarriorPlus offer ends or you’re paused from it, clicks go to this page instead. A page of your current favorites works well.', 'bignall-offer-links' ),
					'' !== (string) $s['inactive_url'],
					SettingsPage::url() . '#bignall_ol_inactive_url',
					__( 'Choose a page', 'bignall-offer-links' ),
					$skip,
					true
				),
			),
		);
	}

	/** The newest published link, or the newest with this post meta. 0 for none. */
	private static function published( string $meta_key = '' ): int {
		$args = array(
			'post_type'        => Links::POST_TYPE,
			'post_status'      => 'publish',
			'posts_per_page'   => 1,
			'fields'           => 'ids',
			'no_found_rows'    => true,
			'suppress_filters' => true, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams -- a setup check, whatever filters the lists.
		);
		if ( '' !== $meta_key ) {
			$args['meta_key']     = $meta_key; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one row, on our own screens.
			$args['meta_compare'] = 'EXISTS';
		}
		$ids = get_posts( $args );
		return (int) ( $ids[0] ?? 0 );
	}

	/** Whether a published post, page, template or reusable block has one of our links in it. */
	private static function isUsed(): bool {
		global $wpdb;
		$types = array_diff( array_merge( get_post_types( array( 'public' => true ) ), array( 'wp_template', 'wp_template_part', 'wp_block' ) ), array( 'attachment' ) );
		$url   = (string) preg_replace( '#^https?:#', '', home_url( '/' . Settings::get( 'prefix' ) . '/' ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders -- a search WordPress has no function for; the types are placeholders.
		return (bool) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ( " . implode( ', ', array_fill( 0, count( $types ), '%s' ) ) . ' )
				AND ( post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s ) LIMIT 1',
				array_merge(
					array_values( $types ),
					array(
						'%' . $wpdb->esc_like( '[bignall_ol_link ' ) . '%',
						'%' . $wpdb->esc_like( $url ) . '%',
						'%' . $wpdb->esc_like( '"/' . Settings::get( 'prefix' ) . '/' ) . '%',
					)
				)
			)
		);
		// phpcs:enable
	}

	/**
	 * @param array<string, list<array<string, mixed>>> $groups
	 * @return array{0: int, 1: int} Steps done or ticked, and all steps.
	 */
	private static function progress( array $groups ): array {
		$steps = array_merge( ...array_values( $groups ) );
		return array( count( array_filter( $steps, array( self::class, 'isDone' ) ) ), count( $steps ) );
	}

	/** @param array<string, mixed> $step */
	private static function isDone( array $step ): bool {
		return $step['done'] || $step['ticked'];
	}

	public static function render(): void {
		$state = self::state();
		if ( ! $state['seen'] ) {
			$state['seen'] = true;
			self::save( $state );
		}
		$groups               = self::groups();
		list( $done, $total ) = self::progress( $groups );
		?>
		<div class="wrap bignall-ol-about bignall-ol-setup">
			<header class="bignall-ol-setup__top">
				<img src="<?php echo esc_url( App::url( 'assets/img/logo.svg' ) ); ?>" alt="" width="64" height="64" />
				<div>
					<h1><?php esc_html_e( 'Offer Links Setup Checklist', 'bignall-offer-links' ); ?></h1>
					<p>
						<?php
						echo esc_html(
							$done < $total
								? __( 'Steps tick themselves as you finish them. Do them in any order.', 'bignall-offer-links' )
								: __( 'You’re all set! This checklist now leaves the menu. You can open it again from Help or About.', 'bignall-offer-links' )
						);
						?>
					</p>
				</div>
			</header>
			<hr class="wp-header-end" />
			<div class="bignall-ol-setup__progress">
				<span class="bignall-ol-setup__track" aria-hidden="true"><span style="width:<?php echo esc_attr( (string) (int) round( 100 * $done / $total ) ); ?>%"></span></span>
				<strong><?php echo esc_html( self::count( $done, $total ) ); ?></strong>
			</div>

			<?php
			foreach ( $groups as $title => $steps ) {
				self::group( $title, $steps );
			}
			self::plugins();
			?>

			<?php if ( $done < $total ) : ?>
				<p class="bignall-ol-setup__hide">
					<?php if ( $state['hidden'] ) : ?>
						<a href="<?php echo esc_url( self::actionUrl( 'show' ) ); ?>"><?php esc_html_e( 'Show this checklist in the menu', 'bignall-offer-links' ); ?></a>
					<?php else : ?>
						<a href="<?php echo esc_url( self::actionUrl( 'hide' ) ); ?>"><?php esc_html_e( 'Hide this checklist from the menu', 'bignall-offer-links' ); ?></a>
					<?php endif; ?>
				</p>
			<?php endif; ?>
			<?php AboutPage::madeBy(); ?>
		</div>
		<?php
	}

	/** @param list<array{key: string, title: string, text: string, done: bool, ticked: bool, optional: bool, url: string, button: string, manual: string}> $steps */
	private static function group( string $title, array $steps ): void {
		$complete = count( $steps ) === count( array_filter( $steps, array( self::class, 'isDone' ) ) );
		?>
		<details class="bignall-ol-setup__card"<?php echo $complete ? '' : ' open'; ?>>
			<summary>
				<h2><?php echo esc_html( $title ); ?></h2>
				<span class="bignall-ol-setup__pill<?php echo $complete ? ' bignall-ol-setup__pill--done' : ''; ?>"><?php echo esc_html( $complete ? __( 'Complete', 'bignall-offer-links' ) : __( 'Incomplete', 'bignall-offer-links' ) ); ?></span>
			</summary>
			<ul class="bignall-ol-setup__steps">
				<?php foreach ( $steps as $step ) : ?>
					<li>
						<span class="bignall-ol-setup__mark<?php echo self::isDone( $step ) ? ' bignall-ol-setup__mark--done dashicons dashicons-yes' : ''; ?>" aria-hidden="true"></span>
						<div class="bignall-ol-setup__text">
							<h3>
								<?php echo esc_html( $step['title'] ); ?>
								<?php if ( $step['optional'] ) : ?>
									<span class="bignall-ol-setup__optional"><?php esc_html_e( '(optional)', 'bignall-offer-links' ); ?></span>
								<?php endif; ?>
								<?php if ( self::isDone( $step ) ) : ?>
									<span class="screen-reader-text"><?php esc_html_e( '(done)', 'bignall-offer-links' ); ?></span>
								<?php endif; ?>
							</h3>
							<p><?php echo esc_html( $step['text'] ); ?></p>
						</div>
						<?php if ( ! $step['done'] ) : ?>
							<div class="bignall-ol-setup__do">
								<?php if ( $step['ticked'] ) : ?>
									<a href="<?php echo esc_url( self::actionUrl( 'untick', $step['key'] ) ); ?>"><?php esc_html_e( 'Untick', 'bignall-offer-links' ); ?><span class="screen-reader-text"> <?php echo esc_html( $step['title'] ); ?></span></a>
								<?php else : ?>
									<a class="button" href="<?php echo esc_url( $step['url'] ); ?>"><?php echo esc_html( $step['button'] ); ?></a>
									<?php if ( '' !== $step['manual'] ) : ?>
										<a href="<?php echo esc_url( self::actionUrl( 'tick', $step['key'] ) ); ?>"><?php echo esc_html( $step['manual'] ); ?><span class="screen-reader-text"> <?php echo esc_html( $step['title'] ); ?></span></a>
									<?php endif; ?>
								<?php endif; ?>
							</div>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		</details>
		<?php
	}

	/** The free plugins that work with this one. They don't count towards being set up. */
	private static function plugins(): void {
		?>
		<details class="bignall-ol-setup__card" open>
			<summary>
				<h2><?php esc_html_e( 'Do more with free plugins', 'bignall-offer-links' ); ?></h2>
				<span class="bignall-ol-setup__note"><?php esc_html_e( 'Only if you want them. They don’t count towards your progress.', 'bignall-offer-links' ); ?></span>
			</summary>
			<ul class="bignall-ol-setup__plugins">
				<?php foreach ( AboutPage::companions() as $card ) : ?>
					<?php $state = AboutPage::pluginState( $card['repo'] . '.php' ); ?>
					<li>
						<h3><?php echo esc_html( $card['name'] ); ?></h3>
						<p><?php echo esc_html( $card['about'] ); ?></p>
						<p class="bignall-ol-setup__links">
							<?php
							if ( 'active' === $state['status'] ) {
								echo '<span class="bignall-ol-about__status--active">' . esc_html__( 'Active', 'bignall-offer-links' ) . '</span> ';
							} elseif ( 'inactive' === $state['status'] ) {
								echo AboutPage::activateButton( $state['file'], $card['name'], '' ) . ' '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in activateButton().
							} else {
								echo AboutPage::getButton( $card ) . ' '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in getButton().
							}
							echo AboutPage::anchor( $card['url'], __( 'Learn more', 'bignall-offer-links' ), '', $card['name'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in anchor().
							?>
						</p>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php AboutPage::howToInstall(); ?>
		</details>
		<?php
	}

	private static function actionUrl( string $change, string $step = '' ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => self::ACTION,
					'change' => $change,
					'step'   => $step,
				),
				admin_url( 'admin-post.php' )
			),
			self::ACTION
		);
	}

	/** Tick or untick a step, or hide or show the checklist. */
	public static function handle(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'bignall-offer-links' ), 403 );
		}
		check_admin_referer( self::ACTION );
		$change = isset( $_GET['change'] ) ? sanitize_key( wp_unslash( $_GET['change'] ) ) : '';
		$step   = isset( $_GET['step'] ) ? sanitize_key( wp_unslash( $_GET['step'] ) ) : '';
		$state  = self::state();
		if ( 'tick' === $change && in_array( $step, array_column( array_merge( ...array_values( self::groups() ) ), 'key' ), true ) ) {
			$state['done'] = array_values( array_unique( array_merge( $state['done'], array( $step ) ) ) );
		} elseif ( 'untick' === $change ) {
			$state['done'] = array_values( array_diff( $state['done'], array( $step ) ) );
		} elseif ( 'hide' === $change || 'show' === $change ) {
			$state['hidden'] = 'hide' === $change;
		}
		self::save( $state );
		wp_safe_redirect( self::url() );
		exit;
	}

	/** On a new site, a notice that leads to the checklist, until it's been opened. */
	public static function notice(): void {
		$screen = get_current_screen();
		if ( null === $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$state = self::state();
		if ( $state['seen'] || $state['hidden'] || self::published() > 0 ) {
			return;
		}
		printf(
			'<div class="notice notice-info"><p><strong>%1$s</strong> %2$s</p><p><a class="button button-primary" href="%3$s">%4$s</a> &nbsp;<a href="%5$s">%6$s</a></p></div>',
			esc_html__( 'Offer Links is ready to set up.', 'bignall-offer-links' ),
			esc_html__( 'A short checklist takes you from here to your first link.', 'bignall-offer-links' ),
			esc_url( self::url() ),
			esc_html__( 'Open the checklist', 'bignall-offer-links' ),
			esc_url( self::actionUrl( 'hide' ) ),
			esc_html__( 'No thanks', 'bignall-offer-links' )
		);
	}
}
