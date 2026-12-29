<?php
/**
 * Offer Links → Help: answers to common questions, with links to the settings that fix them, and
 * what to include when asking for help.
 *
 * @package BignallOL
 */

declare(strict_types=1);

namespace BignallOL\Admin;

use BignallOL\App;
use BignallOL\Links;
use BignallOL\Settings;
use BignallOL\Shelf;
use BignallOL\Sync;

final class HelpPage {

	public const SLUG = 'bignall-ol-help';

	private const ISSUES = 'https://github.com/bignall/bignall-offer-links/issues';

	/** What an answer may contain. */
	private const HTML = array(
		'a'      => array(
			'href'   => true,
			'target' => true,
			'rel'    => true,
		),
		'span'   => array( 'class' => true ),
		'strong' => array(),
		'code'   => array(),
	);

	public static function init(): void {
		// Just before About, which is the last in the menu.
		add_action( 'admin_menu', array( self::class, 'menu' ), 99 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
	}

	public static function url(): string {
		return admin_url( 'edit.php?post_type=' . Links::POST_TYPE . '&page=' . self::SLUG );
	}

	public static function menu(): void {
		add_submenu_page( 'edit.php?post_type=' . Links::POST_TYPE, __( 'Offer Links Help', 'bignall-offer-links' ), __( 'Help', 'bignall-offer-links' ), 'manage_options', self::SLUG, array( self::class, 'render' ) );
	}

	public static function assets( string $hook ): void {
		if ( Links::POST_TYPE . '_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style( 'bignall-ol-help', App::url( 'assets/help.css' ), array(), App::version() );
		wp_enqueue_script( 'bignall-ol-help', App::url( 'assets/help.js' ), array(), App::version(), true );
		wp_localize_script(
			'bignall-ol-help',
			'bignallOlHelp',
			array(
				'copied' => __( 'Copied.', 'bignall-offer-links' ),
				'manual' => __( 'Selected. Press Ctrl+C (or ⌘C on a Mac) to copy.', 'bignall-offer-links' ),
			)
		);
	}

	public static function render(): void {
		?>
		<div class="wrap bignall-ol-help">
			<h1><?php esc_html_e( 'Offer Links Help', 'bignall-offer-links' ); ?></h1>
			<hr class="wp-header-end" />
			<p class="bignall-ol-help__lead">
				<?php
				echo wp_kses(
					sprintf(
						/* translators: 1: link to the guide, 2: link to the "Still stuck?" section */
						__( 'Click a question to see the answer. For step-by-step instructions, %1$s. If your question isn’t here, see %2$s', 'bignall-offer-links' ),
						AboutPage::anchor( AboutPage::GUIDE, __( 'read the guide', 'bignall-offer-links' ) ),
						'<a href="#bignall-ol-help-stuck">' . esc_html__( 'Still stuck?', 'bignall-offer-links' ) . '</a>'
					),
					self::HTML
				);
				?>
			</p>
			<div class="bignall-ol-help__groups">
				<?php foreach ( self::groups() as $title => $questions ) : ?>
					<section class="bignall-ol-help__group">
						<h2><?php echo esc_html( $title ); ?></h2>
						<?php foreach ( $questions as $question => $paragraphs ) : ?>
							<details>
								<summary><?php echo esc_html( $question ); ?></summary>
								<div class="bignall-ol-help__answer">
									<?php foreach ( $paragraphs as $paragraph ) : ?>
										<p><?php echo wp_kses( $paragraph, self::HTML ); ?></p>
									<?php endforeach; ?>
								</div>
							</details>
						<?php endforeach; ?>
					</section>
				<?php endforeach; ?>
			</div>
			<?php self::stuck(); ?>
		</div>
		<?php
	}

	/** @return array<string, array<string, list<string>>> Section title => question => the answer's paragraphs, as HTML. */
	private static function groups(): array {
		return array(
			__( 'Adding links', 'bignall-offer-links' ) => array(
				__( 'What should I do first?', 'bignall-offer-links' ) => array(
					/* translators: %s: link to "Setup Checklist" */
					sprintf( __( 'Follow the %s. It ticks off each step as you finish it.', 'bignall-offer-links' ), self::to( SetupPage::url(), __( 'Setup Checklist', 'bignall-offer-links' ) ) ),
				),
				__( 'How do I add links from a network other than WarriorPlus?', 'bignall-offer-links' ) => array(
					/* translators: 1: link to "Import Offers → Paste links", 2: link to "See an example" */
					sprintf( __( 'Paste them under %1$s, one per line. Put a name first if you like, as in <code>Name | URL</code>. %2$s.', 'bignall-offer-links' ), self::to( ImportPage::url( array( 'tab' => 'paste' ) ), __( 'Import Offers → Paste links', 'bignall-offer-links' ) ), self::guide( 'paste', __( 'See an example', 'bignall-offer-links' ) ) ),
				),
				__( 'Why isn’t a WarriorPlus offer in the list?', 'bignall-offer-links' ) => array(
					__( 'The list shows only offers you’re approved for. Click <strong>All</strong> above it to see the ones that are waiting or paused.', 'bignall-offer-links' ),
					/* translators: %s: link to "Import Offers" */
					sprintf( __( 'If you were approved in the last few minutes, click <strong>Reload from WarriorPlus</strong> on %s.', 'bignall-offer-links' ), self::to( ImportPage::url(), __( 'Import Offers', 'bignall-offer-links' ) ) ),
				),
				__( 'Why can’t it list my JVZoo offers?', 'bignall-offer-links' ) => array(
					__( 'JVZoo only gives that list to vendors, not affiliates. Paste your JVZoo links instead, with a name for each: a link without one is called “JVZoo product” and its number until you rename it.', 'bignall-offer-links' ),
				),
				__( 'It says my link is a page, not my affiliate link. What’s wrong?', 'bignall-offer-links' ) => array(
					__( 'You’ve pasted the address of the offer’s page, which wouldn’t earn you anything. Copy your own link from the network instead. On WarriorPlus, that’s the <strong>Get Link</strong> button on your affiliate offers page.', 'bignall-offer-links' ),
				),
			),
			__( 'Using links', 'bignall-offer-links' ) => array(
				__( 'How do I put a link in a post?', 'bignall-offer-links' ) => array(
					/* translators: %s: link to "All Offer Links" */
					sprintf( __( 'Copy its shortcode from %s and paste it into the post. To choose what the link says, put your words between the two halves: <code>[bignall_ol_link slug="my-offer"]Get it now[/bignall_ol_link]</code>.', 'bignall-offer-links' ), self::to( admin_url( 'edit.php?post_type=' . Links::POST_TYPE ), __( 'All Offer Links', 'bignall-offer-links' ) ) ),
					__( 'Or copy its cloaked URL and use it like any other link, in posts, emails or on social media.', 'bignall-offer-links' ),
				),
				__( 'Why does my link show “page not found”?', 'bignall-offer-links' ) => array(
					/* translators: %s: link to "Permalinks settings" */
					sprintf( __( 'Check that the link is published, and that it has an affiliate URL. If all your links do it, open WordPress’s own %s and click <strong>Save Changes</strong>, which sets up the addresses again.', 'bignall-offer-links' ), self::to( admin_url( 'options-permalink.php' ), __( 'Permalinks settings', 'bignall-offer-links' ) ) ),
					/* translators: %s: link to "Settings → Link prefix" */
					sprintf( __( 'Changing a link’s slug, or the word in the middle under %s, also breaks addresses you’ve already shared.', 'bignall-offer-links' ), self::settings( 'bignall_ol_prefix', __( 'Settings → Link prefix', 'bignall-offer-links' ) ) ),
				),
				__( 'I changed where a link goes, but I still end up at the old page. Why?', 'bignall-offer-links' ) => array(
					/* translators: %s: link to "Settings → Default redirect" */
					sprintf( __( 'With a 301 redirect, browsers remember the old page. Use 307 under %s. Anyone who already clicked may keep going to the old page until their browser forgets it.', 'bignall-offer-links' ), self::settings( 'bignall_ol_redirect', __( 'Settings → Default redirect', 'bignall-offer-links' ) ) ),
				),
				__( 'Can I use these links for Amazon?', 'bignall-offer-links' ) => array(
					__( 'Check Amazon’s rules first. They require that people can tell a link goes to Amazon, which a short link on your own site can hide.', 'bignall-offer-links' ),
				),
				__( 'Do I need to tell people these are affiliate links?', 'bignall-offer-links' ) => array(
					__( 'Yes. Most networks ask for it, and so does the law in many countries. Say so near the links, in plain words. The shortcode adds the tags search engines ask for, but readers can’t see those.', 'bignall-offer-links' ),
				),
			),
			__( 'Recommendation Shelf', 'bignall-offer-links' ) => array(
				__( 'How do I turn a link into a Recommendation Shelf item?', 'bignall-offer-links' ) => array(
					/* translators: %s: link to "All Offer Links" */
					sprintf( __( 'With Recommendation Shelf active, click <strong>Create item</strong> beside the link in %s, or <strong>Create Recommendation Shelf item</strong> when you edit it. You get a draft with the link’s name, short description and categories, ready for a photo.', 'bignall-offer-links' ), self::to( admin_url( 'edit.php?post_type=' . Links::POST_TYPE ), __( 'All Offer Links', 'bignall-offer-links' ) ) ),
				),
				__( 'How do I keep categories and networks the same in both plugins?', 'bignall-offer-links' ) => array(
					/* translators: %s: "Shelf Sync", a link when that page is available */
					sprintf( __( 'Open %s, tick what to copy and click Sync. It’s in the Offer Links menu while Recommendation Shelf is active. Run it again whenever you add more: it doesn’t happen by itself, and nothing is deleted.', 'bignall-offer-links' ), Shelf::active() ? self::to( ShelfPage::url(), __( 'Shelf Sync', 'bignall-offer-links' ) ) : __( 'Shelf Sync', 'bignall-offer-links' ) ),
				),
			),
			__( 'Clicks', 'bignall-offer-links' ) => array(
				__( 'Why is my click count lower than the network’s?', 'bignall-offer-links' ) => array(
					/* translators: %s: link to "Settings → Tracking" */
					sprintf( __( 'Bots and link previews aren’t counted here, and not every network leaves them out. You can count them too under %s.', 'bignall-offer-links' ), self::settings( 'bignall-ol-tracking', __( 'Settings → Tracking', 'bignall-offer-links' ) ) ),
					__( 'Clicks on the affiliate link itself, instead of your short link, aren’t counted here either.', 'bignall-offer-links' ),
				),
				__( 'How do I find out where clicks come from?', 'bignall-offer-links' ) => array(
					/* translators: %s: link to "More about sub-IDs" */
					sprintf( __( 'Add a word to the end of the link when you share it, such as <code>/facebook/</code>. It’s saved with each click, and JVZoo also shows it in your stats there as the tracking ID. %s.', 'bignall-offer-links' ), self::guide( 'subids', __( 'More about sub-IDs', 'bignall-offer-links' ) ) ),
					__( 'Offer Links shows each link’s total, not a count for each word yet.', 'bignall-offer-links' ),
				),
				__( 'What does it store about my visitors?', 'bignall-offer-links' ) => array(
					__( 'For each click: the time, the page they came from, their browser, and the word at the end of the link if there is one. Their IP address is stored only in scrambled form, and nothing is sent to anyone else.', 'bignall-offer-links' ),
				),
			),
			__( 'Offers that change or end', 'bignall-offer-links' ) => array(
				__( 'What happens when an offer ends?', 'bignall-offer-links' ) => array(
					/* translators: %s: link to "Settings → Fallback URL" */
					sprintf( __( 'For WarriorPlus, the link is marked in your list, and clicks go to your fallback page if you’ve chosen one under %s. For other networks, Offer Links can’t tell, so check those links yourself.', 'bignall-offer-links' ), self::settings( 'bignall_ol_inactive_url', __( 'Settings → Fallback URL', 'bignall-offer-links' ) ) ),
				),
				__( 'How often are links checked?', 'bignall-offer-links' ) => array(
					/* translators: 1: link to "Settings → Sync", 2: link to "Import Offers" */
					sprintf( __( 'WarriorPlus links are checked twice a day, if the sync is on under %1$s. To check now, click <strong>Sync existing links now</strong> on %2$s.', 'bignall-offer-links' ), self::settings( 'bignall-ol-sync', __( 'Settings → Sync', 'bignall-offer-links' ) ), self::to( ImportPage::url(), __( 'Import Offers', 'bignall-offer-links' ) ) ),
				),
				__( 'Why does it say the last sync failed?', 'bignall-offer-links' ) => array(
					/* translators: %s: link to "Settings → WarriorPlus" */
					sprintf( __( 'The message says what WarriorPlus answered. Most often, the API key was changed or removed there. Add the new one under %s, then click <strong>Test WarriorPlus connection</strong> at the bottom of that page.', 'bignall-offer-links' ), self::settings( 'bignall-ol-warriorplus', __( 'Settings → WarriorPlus', 'bignall-offer-links' ) ) ),
				),
				__( 'Will the sync change names I’ve given my links?', 'bignall-offer-links' ) => array(
					__( 'No. It only renames links that still have the name WarriorPlus gave them.', 'bignall-offer-links' ),
				),
			),
			__( 'Networks, updating and removing', 'bignall-offer-links' ) => array(
				__( 'Why is a link in the wrong network, or none?', 'bignall-offer-links' ) => array(
					/* translators: %s: link to "Networks" */
					sprintf( __( 'The network comes from the affiliate URL. Add the missing domain to a network under %s, or choose the network yourself when you edit the link.', 'bignall-offer-links' ), self::to( NetworksPage::url(), __( 'Networks', 'bignall-offer-links' ) ) ),
				),
				__( 'I used Offer Link Cloaker. Do I need to do anything?', 'bignall-offer-links' ) => array(
					/* translators: %s: link to "More about moving" */
					sprintf( __( 'No. Your links, clicks and settings moved over when you installed Offer Links, and links you’ve shared keep working. You can delete the old plugin. %s.', 'bignall-offer-links' ), self::guide( 'moving', __( 'More about moving', 'bignall-offer-links' ) ) ),
				),
				__( 'Will I lose my links if I deactivate or delete the plugin?', 'bignall-offer-links' ) => array(
					/* translators: %s: link to "Settings → Uninstall" */
					sprintf( __( 'They stop working while it’s off, but nothing is lost: they work again when you turn it back on. They’re only deleted if you delete the plugin after ticking the box under %s.', 'bignall-offer-links' ), self::settings( 'bignall-ol-uninstall', __( 'Settings → Uninstall', 'bignall-offer-links' ) ) ),
				),
			),
		);
	}

	/** Where to ask, and the details to include. */
	private static function stuck(): void {
		?>
		<section class="bignall-ol-help__stuck" id="bignall-ol-help-stuck" aria-labelledby="bignall-ol-help-stuck-title">
			<div>
				<h2 id="bignall-ol-help-stuck-title"><?php esc_html_e( 'Still stuck?', 'bignall-offer-links' ); ?></h2>
				<p><?php esc_html_e( 'Ask on the plugin’s GitHub page (you need a free GitHub account). Click New issue, say what you expected, what happened instead, and which page it’s on, and include these details about your site.', 'bignall-offer-links' ); ?></p>
				<p><?php esc_html_e( 'Everyone can read what’s posted there, so don’t include passwords, API keys or anything private.', 'bignall-offer-links' ); ?></p>
				<p><?php echo wp_kses_post( AboutPage::anchor( self::ISSUES, __( 'Ask on GitHub', 'bignall-offer-links' ), 'button button-primary' ) ); ?></p>
			</div>
			<div>
				<label for="bignall-ol-help-details"><?php esc_html_e( 'Details to include', 'bignall-offer-links' ); ?></label>
				<textarea id="bignall-ol-help-details" rows="8" readonly><?php echo esc_textarea( self::details() ); ?></textarea>
				<p><button type="button" class="button" id="bignall-ol-help-copy"><?php esc_html_e( 'Copy details', 'bignall-offer-links' ); ?></button> <span id="bignall-ol-help-copied" role="status"></span></p>
			</div>
		</section>
		<?php
	}

	/** Versions, the theme and how it's set up. In English, for GitHub, and without the site's address. */
	private static function details(): string {
		$theme = wp_get_theme();
		$lines = array(
			'Bignall Offer Links: ' . App::version(),
			'WordPress: ' . get_bloginfo( 'version' ),
			'PHP: ' . PHP_VERSION,
			'Theme: ' . $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ),
			'Permalinks: ' . ( '' !== (string) get_option( 'permalink_structure' ) ? 'on' : 'plain' ),
			'Redirect: ' . (int) Settings::get( 'redirect_type' ),
			'WarriorPlus: ' . ( '' !== Settings::warriorPlusApiKey() ? 'API key added' : 'no API key' ),
			'Sync: ' . ( Settings::get( 'auto_sync' ) ? 'on' : 'off' ) . self::lastSync(),
		);
		// Plugins it works with. Matched by main file, whatever their folder is called.
		$others = array( 'bignall-recommendation-shelf.php', 'bignall-recommendation-shelf-affiliate-tools.php', 'ad-network.php' );
		foreach ( get_plugins() as $file => $plugin ) {
			if ( in_array( basename( $file ), $others, true ) && is_plugin_active( $file ) ) {
				$lines[] = $plugin['Name'] . ': ' . $plugin['Version'];
			}
		}
		return implode( "\n", $lines );
	}

	/** When the last sync ran, and whether it worked. */
	private static function lastSync(): string {
		$last = get_option( Sync::LAST_RUN_OPTION );
		if ( ! is_array( $last ) || empty( $last['time'] ) ) {
			return ', not run yet';
		}
		return ', last run ' . gmdate( 'Y-m-d H:i', (int) $last['time'] ) . ' UTC' . ( empty( $last['errors'] ) ? '' : ', failed' );
	}

	/** A link to another admin screen. */
	private static function to( string $url, string $text ): string {
		return '<a href="' . esc_url( $url ) . '">' . esc_html( $text ) . '</a>';
	}

	/** A link to a section of Settings. */
	private static function settings( string $section, string $text ): string {
		return self::to( SettingsPage::url() . '#' . $section, $text );
	}

	/** A link to a section of the guide. */
	private static function guide( string $section, string $text ): string {
		return AboutPage::anchor( AboutPage::GUIDE . '#' . $section, $text );
	}
}
