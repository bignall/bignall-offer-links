<?php
/**
 * Offer Links → About: a welcome, registration and support, what the plugin can do, the free plugins
 * that work with it, and what else RB Creative Solutions makes.
 *
 * @package BignallOL
 */

declare(strict_types=1);

namespace BignallOL\Admin;

use BignallOL\App;
use BignallOL\Bootstrap;
use BignallOL\Links;

final class AboutPage {

	public const SLUG = 'bignall-ol-about';

	public const SITE = 'https://rbcreativesolutions.net/';

	private const GITHUB = 'https://github.com/bignall/';

	public const GUIDE = 'https://bignall.github.io/bignall-offer-links/guide.html';

	public static function init(): void {
		// After the other pages, so it's the last in the menu.
		add_action( 'admin_menu', array( self::class, 'menu' ), 100 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
	}

	public static function url(): string {
		return admin_url( 'edit.php?post_type=' . Links::POST_TYPE . '&page=' . self::SLUG );
	}

	public static function menu(): void {
		add_submenu_page( 'edit.php?post_type=' . Links::POST_TYPE, __( 'About Offer Links', 'bignall-offer-links' ), __( 'About', 'bignall-offer-links' ), 'manage_options', self::SLUG, array( self::class, 'render' ) );
	}

	public static function assets( string $hook ): void {
		if ( Links::POST_TYPE . '_page_' . self::SLUG === $hook ) {
			wp_enqueue_style( 'bignall-ol-about', App::url( 'assets/about.css' ), array(), App::version() );
		}
	}

	public static function render(): void {
		?>
		<div class="wrap bignall-ol-about">
			<header class="bignall-ol-about__top">
				<div>
					<h1>
						<?php
						/* translators: %s: version number */
						echo esc_html( sprintf( __( 'Bignall Offer Links %s', 'bignall-offer-links' ), App::version() ) );
						?>
					</h1>
					<p class="bignall-ol-about__lead"><?php esc_html_e( 'Thank you for choosing Offer Links! I hope it keeps all your affiliate links tidy, up to date and easy to share.', 'bignall-offer-links' ); ?></p>
					<p class="bignall-ol-about__actions">
						<a class="button button-primary" href="<?php echo esc_url( ImportPage::url() ); ?>"><?php esc_html_e( 'Import offers', 'bignall-offer-links' ); ?></a>
						<a class="button" href="<?php echo esc_url( SettingsPage::url() ); ?>"><?php esc_html_e( 'Open settings', 'bignall-offer-links' ); ?></a>
						<a class="button" href="<?php echo esc_url( SetupPage::url() ); ?>"><?php esc_html_e( 'Setup checklist', 'bignall-offer-links' ); ?></a>
						<?php self::link( self::GUIDE, __( 'Read the guide', 'bignall-offer-links' ), 'button' ); ?>
					</p>
				</div>
				<a class="bignall-ol-about__logo" href="<?php echo esc_url( self::SITE . 'bignall-offer-links/' ); ?>" target="_blank" rel="noopener"><img src="<?php echo esc_url( App::url( 'assets/img/logo.svg' ) ); ?>" alt="<?php esc_attr_e( 'Offer Links website (opens in a new tab)', 'bignall-offer-links' ); ?>" width="120" height="120" /></a>
			</header>
			<hr class="wp-header-end" />

			<?php
			// Always here, even for someone who hid the box on the other screens.
			echo Bootstrap::support()->render( App::instance()->plugin ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in render().

			self::features();
			self::cards( __( 'Works well with', 'bignall-offer-links' ), self::companions(), __( 'More plugins', 'bignall-offer-links' ) );
			self::howToInstall();
			self::cards( __( 'More from RB Creative Solutions', 'bignall-offer-links' ), self::more(), __( 'More projects', 'bignall-offer-links' ) );
			self::madeBy();
			?>
		</div>
		<?php
	}

	/** The big panel: parts of the plugin that are easy to miss, each with its guide. */
	private static function features(): void {
		$features = array(
			array( __( 'Know which post or email works', 'bignall-offer-links' ), __( 'Add a word to the end of a link, as in /go/offer/facebook/, and it’s saved with each click. JVZoo gets it as its tracking ID too.', 'bignall-offer-links' ), 'subids' ),
			array( __( 'A page for ended offers', 'bignall-offer-links' ), __( 'Choose a fallback page, and clicks on offers that have ended or been paused go there instead of somewhere that won’t pay you.', 'bignall-offer-links' ), 'sync' ),
			array( __( 'Links that make themselves', 'bignall-offer-links' ), __( 'Turn it on in Settings, and each WarriorPlus offer you’re newly approved for gets its own link, twice a day.', 'bignall-offer-links' ), 'sync' ),
			array( __( 'Sorted by network', 'bignall-offer-links' ), __( 'Each link’s network is worked out from its address. Filter your links by network, by category or both, and add networks of your own.', 'bignall-offer-links' ), 'networks' ),
			array( __( 'Shortcodes with your own words', 'bignall-offer-links' ), __( 'Put a link in a post and choose what it says. The tags search engines ask for on paid links are added for you.', 'bignall-offer-links' ), 'using' ),
			array( __( 'A whole list at once', 'bignall-offer-links' ), __( 'Paste up to 200 links from any network, one per line, and get a short link for each. Ones you already have are skipped.', 'bignall-offer-links' ), 'paste' ),
		);
		?>
		<section class="bignall-ol-about__panel" aria-labelledby="bignall-ol-about-features">
			<p class="bignall-ol-about__tag"><?php esc_html_e( 'All included, all free', 'bignall-offer-links' ); ?></p>
			<h2 id="bignall-ol-about-features"><?php esc_html_e( 'Get more from your links', 'bignall-offer-links' ); ?></h2>
			<p class="bignall-ol-about__intro"><?php esc_html_e( 'Making a short link is only the start. These are easy to miss, and worth a look once you have a few.', 'bignall-offer-links' ); ?></p>
			<p>
				<a class="bignall-ol-about__button" href="<?php echo esc_url( SettingsPage::url() ); ?>"><?php esc_html_e( 'Choose what to turn on', 'bignall-offer-links' ); ?></a>
				<?php self::link( self::GUIDE, __( 'Read the guide', 'bignall-offer-links' ), 'bignall-ol-about__plain' ); ?>
			</p>
			<ul class="bignall-ol-about__features">
				<?php foreach ( $features as $feature ) : ?>
					<?php list( $title, $text, $section ) = $feature; ?>
					<li>
						<h3><?php echo esc_html( $title ); ?></h3>
						<p><?php echo esc_html( $text ); ?></p>
						<p class="bignall-ol-about__more"><?php self::link( self::GUIDE . '#' . $section, __( 'How it works', 'bignall-offer-links' ), '', $title ); ?></p>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
		<?php
	}

	/** @return list<array{name: string, about: string, url: string, repo: string, wporg?: bool}> Plugins that link up with this one. */
	public static function companions(): array {
		return array(
			array(
				'name'  => __( 'Recommendation Shelf', 'bignall-offer-links' ),
				'about' => __( 'A home for the things you recommend, each with a photo, a short description and a button for every store. Any button can use one of your offer links.', 'bignall-offer-links' ),
				'url'   => self::SITE . 'bignall-recommendation-shelf/',
				'repo'  => 'bignall-recommendation-shelf',
				'wporg' => true,
			),
			array(
				'name'  => __( 'Affiliate Tools for Recommendation Shelf', 'bignall-offer-links' ),
				'about' => __( 'Turns your offers into Recommendation Shelf items, a batch at a time, counts clicks for each item, and emails you when a link stops working. Needs Recommendation Shelf.', 'bignall-offer-links' ),
				'url'   => self::SITE . 'bignall-recommendation-shelf-affiliate-tools/',
				'repo'  => 'bignall-recommendation-shelf-affiliate-tools',
			),
			array(
				'name'  => __( 'Ad Network', 'bignall-offer-links' ),
				'about' => __( 'Runs your own ads on your site. An ad can use one of your offer links, so its clicks are counted with the rest.', 'bignall-offer-links' ),
				'url'   => self::SITE . 'projects/ad-network/',
				'repo'  => 'ad-network',
			),
		);
	}

	/** @return list<array{name: string, about: string, url: string, kind?: string, button?: string, repo?: string, wporg?: bool}> Things that don't need this plugin. */
	private static function more(): array {
		$course = __( 'Free email course', 'bignall-offer-links' );
		return array(
			array(
				'name'   => __( 'The Honest Affiliate', 'bignall-offer-links' ),
				'about'  => __( 'Ten days on affiliate marketing built on trust: choosing programs that fit your readers, disclosing clearly and writing honest reviews.', 'bignall-offer-links' ),
				'url'    => self::SITE . 'honest-affiliate/',
				'kind'   => $course,
				'button' => __( 'Start the course', 'bignall-offer-links' ),
			),
			array(
				'name'   => __( 'The Welcome List', 'bignall-offer-links' ),
				'about'  => __( 'Ten days to an email list people are glad to be on, from your first form to a welcome sequence and selling without being pushy.', 'bignall-offer-links' ),
				'url'    => self::SITE . 'welcome-list/',
				'kind'   => $course,
				'button' => __( 'Start the course', 'bignall-offer-links' ),
			),
			array(
				'name'   => __( 'Find Your Power Niche', 'bignall-offer-links' ),
				'about'  => __( 'Seven days to narrow a big market down to a corner you can own, and test it in two weeks.', 'bignall-offer-links' ),
				'url'    => self::SITE . 'power-niches/',
				'kind'   => $course,
				'button' => __( 'Start the course', 'bignall-offer-links' ),
			),
			array(
				'name'   => __( '$5 A Day', 'bignall-offer-links' ),
				'about'  => __( 'Seven days on building one small online project that earns a little each day, then repeating what works.', 'bignall-offer-links' ),
				'url'    => self::SITE . 'five-dollars-a-day/',
				'kind'   => $course,
				'button' => __( 'Start the course', 'bignall-offer-links' ),
			),
			array(
				'name'  => __( 'Pulse Question', 'bignall-offer-links' ),
				'about' => __( 'A question of the day for your site. Members answer, vote and reply, and each new question goes out by email and to social media.', 'bignall-offer-links' ),
				'url'   => self::SITE . 'pulse-question/',
				'repo'  => 'pulse-question',
			),
			array(
				'name'   => __( 'Websites and custom software', 'bignall-offer-links' ),
				'about'  => __( 'Need more than a plugin? I design and build simple, fast websites and custom tools for small businesses.', 'bignall-offer-links' ),
				'url'    => self::SITE,
				'kind'   => __( 'Services', 'bignall-offer-links' ),
				'button' => __( 'See services', 'bignall-offer-links' ),
			),
		);
	}

	/**
	 * Where a plugin stands on this site.
	 *
	 * @param string $main Its main file's name, such as "ad-network.php", whatever its folder is called.
	 * @return array{status: string, file: string} "active", "inactive" or "missing", and its plugin file.
	 */
	public static function pluginState( string $main ): array {
		foreach ( array_keys( get_plugins() ) as $file ) {
			if ( basename( $file ) === $main ) {
				return array(
					'status' => is_plugin_active( $file ) ? 'active' : 'inactive',
					'file'   => $file,
				);
			}
		}
		return array(
			'status' => 'missing',
			'file'   => '',
		);
	}

	/**
	 * A link to get a plugin: "Install" in WordPress for one that's on WordPress.org, or its download on GitHub.
	 *
	 * @param array{name: string, repo?: string, wporg?: bool} $card
	 */
	public static function getButton( array $card, string $css_class = '' ): string {
		$repo = $card['repo'] ?? '';
		if ( ! empty( $card['wporg'] ) ) {
			return current_user_can( 'install_plugins' )
				? sprintf(
					'<a%1$s href="%2$s">%3$s<span class="screen-reader-text"> %4$s</span></a>',
					'' !== $css_class ? ' class="' . esc_attr( $css_class ) . '"' : '',
					esc_url( self_admin_url( 'plugin-install.php?tab=search&type=term&s=' . $repo ) ),
					esc_html__( 'Install', 'bignall-offer-links' ),
					esc_html( $card['name'] )
				)
				: self::anchor( 'https://wordpress.org/plugins/' . $repo . '/', __( 'See it on WordPress.org', 'bignall-offer-links' ), $css_class, $card['name'] );
		}
		return self::anchor( self::GITHUB . $repo . '/releases/latest', __( 'Download', 'bignall-offer-links' ), $css_class, $card['name'] );
	}

	/** How to install a downloaded plugin. WordPress can't fetch these itself: they're on GitHub. */
	public static function howToInstall(): void {
		if ( ! current_user_can( 'upload_plugins' ) ) {
			return;
		}
		printf(
			'<p class="bignall-ol-about__how">%s</p>',
			sprintf(
				/* translators: %s: link to the Upload Plugin screen */
				esc_html__( 'To install a plugin you’ve downloaded, choose its zip file under %s.', 'bignall-offer-links' ),
				'<a href="' . esc_url( admin_url( 'plugin-install.php?tab=upload' ) ) . '">' . esc_html__( 'Plugins → Add Plugin → Upload Plugin', 'bignall-offer-links' ) . '</a>'
			)
		);
	}

	/** "Activate" for an installed plugin, or "" when this user can't. */
	public static function activateButton( string $file, string $name, string $css_class ): string {
		if ( ! current_user_can( 'activate_plugin', $file ) ) {
			return '';
		}
		return sprintf(
			'<a class="%1$s" href="%2$s">%3$s<span class="screen-reader-text"> %4$s</span></a>',
			esc_attr( $css_class ),
			esc_url( wp_nonce_url( admin_url( 'plugins.php?action=activate&plugin=' . rawurlencode( $file ) ), 'activate-plugin_' . $file ) ),
			esc_html__( 'Activate', 'bignall-offer-links' ),
			esc_html( $name )
		);
	}

	/**
	 * @param list<array{name: string, about: string, url: string, kind?: string, button?: string, repo?: string, wporg?: bool}> $cards Cards. A plugin's has its GitHub repo; others have what they are and the button's text.
	 * @param string $more Text of the link to all projects, after the cards.
	 */
	private static function cards( string $title, array $cards, string $more ): void {
		$labels = array(
			'active'   => __( 'Active', 'bignall-offer-links' ),
			'inactive' => __( 'Installed, not active', 'bignall-offer-links' ),
			'missing'  => __( 'Not installed', 'bignall-offer-links' ),
		);
		?>
		<section class="bignall-ol-about__section">
			<h2><?php echo esc_html( $title ); ?></h2>
			<ul class="bignall-ol-about__cards">
				<?php
				foreach ( $cards as $card ) :
					$state = isset( $card['repo'] ) ? self::pluginState( $card['repo'] . '.php' ) : null;
					?>
					<li>
						<div class="bignall-ol-about__body">
							<h3><?php echo esc_html( $card['name'] ); ?></h3>
							<p><?php echo esc_html( $card['about'] ); ?></p>
							<?php if ( null !== $state ) : ?>
								<p><?php self::link( $card['url'], __( 'Learn more', 'bignall-offer-links' ), '', $card['name'] ); ?></p>
							<?php endif; ?>
						</div>
						<div class="bignall-ol-about__foot">
							<?php if ( null === $state ) : ?>
								<span><?php echo esc_html( $card['kind'] ?? '' ); ?></span>
								<?php self::link( $card['url'], $card['button'] ?? '', 'button button-primary', $card['name'] ); ?>
							<?php else : ?>
								<span><strong><?php esc_html_e( 'Status:', 'bignall-offer-links' ); ?></strong> <span class="bignall-ol-about__status bignall-ol-about__status--<?php echo esc_attr( $state['status'] ); ?>"><?php echo esc_html( $labels[ $state['status'] ] ); ?></span></span>
								<?php
								if ( 'missing' === $state['status'] ) {
									echo self::getButton( $card, 'button button-primary' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in getButton().
								} elseif ( 'inactive' === $state['status'] ) {
									echo self::activateButton( $state['file'], $card['name'], 'button button-primary' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in activateButton().
								}
								?>
							<?php endif; ?>
						</div>
					</li>
				<?php endforeach; ?>
			</ul>
			<p class="bignall-ol-about__all"><?php self::link( self::SITE . 'projects/', $more ); ?></p>
		</section>
		<?php
	}

	/** "Made with ♥", and the support, guide and plugins links. */
	public static function madeBy(): void {
		?>
		<footer class="bignall-ol-about__made">
			<p class="bignall-ol-about__love">
				<?php
				printf(
					/* translators: 1: a heart, 2: RB Creative Solutions */
					esc_html__( 'Made with %1$s by %2$s', 'bignall-offer-links' ),
					'<span class="bignall-ol-about__heart" aria-hidden="true">♥</span><span class="screen-reader-text">' . esc_html__( 'love', 'bignall-offer-links' ) . '</span>',
					self::anchor( self::SITE, 'RB Creative Solutions' ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in anchor().
				);
				?>
			</p>
			<ul>
				<li><a href="<?php echo esc_url( HelpPage::url() ); ?>"><?php esc_html_e( 'Help', 'bignall-offer-links' ); ?></a></li>
				<li><?php self::link( Bootstrap::SUPPORT_URL, __( 'Support development', 'bignall-offer-links' ) ); ?></li>
				<li><?php self::link( self::GUIDE, __( 'Guide', 'bignall-offer-links' ) ); ?></li>
				<li><?php self::link( self::SITE . 'projects/', __( 'Free plugins', 'bignall-offer-links' ) ); ?></li>
			</ul>
		</footer>
		<?php
	}

	/** Print a link that opens in a new tab. $about says what it's about, for screen readers. */
	private static function link( string $url, string $text, string $css_class = '', string $about = '' ): void {
		echo self::anchor( $url, $text, $css_class, $about ) . ' '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in anchor().
	}

	/** A link that opens in a new tab. */
	public static function anchor( string $url, string $text, string $css_class = '', string $about = '' ): string {
		return sprintf(
			'<a href="%1$s"%2$s target="_blank" rel="noopener">%3$s<span class="screen-reader-text"> %4$s</span></a>',
			esc_url( $url ),
			'' !== $css_class ? ' class="' . esc_attr( $css_class ) . '"' : '',
			esc_html( $text ),
			esc_html( trim( $about . ' ' . __( '(opens in a new tab)', 'bignall-offer-links' ) ) )
		);
	}
}
