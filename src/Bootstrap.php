<?php
/**
 * Plugin definition: lifecycle handled by WP Foundation.
 *
 * @package BignallOL
 */

declare(strict_types=1);

namespace BignallOL;

use BignallOL\Admin\SettingsPage;
use BignallOL\Admin\SetupPage;
use BignallOL\Vendor\Bignall\WPFoundation\Plugin;
use BignallOL\Vendor\Bignall\WPFoundation\Support\Handlers\RemoteRegistrationHandler;
use BignallOL\Vendor\Bignall\WPFoundation\Support\Support;

final class Bootstrap {

	public const PREFIX    = 'bignall_ol';
	public const SYNC_HOOK = 'bignall_ol_sync_offers';

	public const SUPPORT_URL = 'https://rbcreativesolutions.net/support/';

	public const PRIVACY_URL = 'https://rbcreativesolutions.net/privacy-policy/';

	public const REGISTER_URL = 'https://rbcreativesolutions.net/wp-json/rb-registrations/v1/register';

	/**
	 * The support box on the plugin's screens, with optional free registration. Shared with the
	 * other RB Creative Solutions plugins, so registering once covers them all.
	 */
	public static function support(): Support {
		return Support::make( self::SUPPORT_URL )
			->author( 'RB Creative Solutions' )
			->group( 'rb-creative-solutions' )
			->registration(
				new RemoteRegistrationHandler( self::REGISTER_URL ),
				perks: array(
					__( 'Priority email support', 'bignall-offer-links' ),
					__( 'Early access to new versions', 'bignall-offer-links' ),
					__( 'Setup tips for Offer Links', 'bignall-offer-links' ),
				),
				privacyUrl: self::PRIVACY_URL,
				confirmByEmail: true
			)
			->screens( Links::POST_TYPE . '_page_' . SettingsPage::SLUG );
	}

	/** Start the plugin. Other plugins can check for BIGNALL_OL_FILE to see that it's running. */
	public static function start( string $file ): void {
		define( 'BIGNALL_OL_FILE', $file );
		self::plugin( $file )->boot();
	}

	public static function plugin( string $file ): Plugin {
		return Plugin::create( $file, self::PREFIX )
			->requires( php: '8.1', wp: '6.4', extensions: array( 'json' ) )
			// v0.1.0 predates WP Foundation and stored no plugin version; its clicks table
			// version option ("1") marks an existing install, so upgrade it from 0.1.0.
			->legacyVersion( static fn (): ?string => false !== get_option( 'bignall_ol_db_version' ) ? '0.1.0' : null )
			->options( array( Settings::OPTION => Settings::defaults() ), merge: true )
			->options( array( SetupPage::OPTION => array() ) )
			->tables( new ClicksTable() )
			->postTypes( Links::POST_TYPE )
			->taxonomies( Links::TAXONOMY, Networks::TAXONOMY )
			->cron( self::SYNC_HOOK, 'twicedaily' )
			->flushRewriteRules()
			->task( new Tasks\CleanupTask() )
			->migration( '0.2.0', array( Migrations::class, 'storeBuiltDestinations' ) )
			->migration( '0.7.1', array( Migrations::class, 'repairDescriptions' ) )
			->deactivationSurvey()
			->deleteDataOnUninstall( static fn (): bool => (bool) Settings::get( 'remove_data' ) )
			->onReady( static fn ( Plugin $plugin ) => App::boot( $plugin ) )
			// On init, so its translated text isn't loaded too early.
			->onReady(
				static function ( Plugin $plugin ): void {
					add_action( 'init', static fn () => $plugin->support( self::support() ) );
				}
			);
	}
}
