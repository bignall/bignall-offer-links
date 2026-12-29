<?php
/**
 * Removes the plugin's leftovers that WP Foundation doesn't track, on uninstall (when the site
 * owner opted in). Posts, terms, registered options, the clicks table and cron are handled by
 * WP Foundation itself.
 *
 * @package BignallOL
 */

declare(strict_types=1);

namespace BignallOL\Tasks;

use BignallOL\Sources\WarriorPlus\WarriorPlusSource;
use BignallOL\Networks;
use BignallOL\PrefixMigration;
use BignallOL\Sync;
use BignallOL\Vendor\Bignall\WPFoundation\Plugin;
use BignallOL\Vendor\Bignall\WPFoundation\Tasks\AbstractTask;

final class CleanupTask extends AbstractTask {

	public function upgrade( Plugin $plugin, string $from, string $to ): void {
		// Nothing to create on upgrade.
	}

	public function uninstall( Plugin $plugin ): void {
		delete_option( Sync::LAST_RUN_OPTION );
		delete_option( Networks::SEEDED_OPTION );
		delete_option( PrefixMigration::MOVED_OPTION );
		WarriorPlusSource::forgetCache();

		// Product names cached by 0.7.0 and earlier: one transient per product, so match them by prefix.
		global $wpdb;
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_bignall_ol_jvz_name_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_bignall_ol_jvz_name_' ) . '%'
			)
		);
	}
}
