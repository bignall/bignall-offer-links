<?php
/**
 * Plugin Name:       Bignall Offer Links
 * Plugin URI:        https://rbcreativesolutions.net/bignall-offer-links/
 * Description:       Import your affiliate offers from WarriorPlus, or paste links from any network, and turn them into short, cloaked, trackable redirect links you can use on this site or anywhere else.
 * Version:           0.9.3
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            RB Creative Solutions
 * Author URI:        https://rbcreativesolutions.net/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       bignall-offer-links
 *
 * @package BignallOL
 */

defined( 'ABSPATH' ) || exit;

// Keep this file PHP 5.6-compatible so old hosts get a notice instead of a parse error.
if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
	add_action(
		'admin_notices',
		function () {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Bignall Offer Links requires PHP 8.1 or newer.', 'bignall-offer-links' ) . '</p></div>';
		}
	);
	return;
}

// Another copy is already loaded from a different folder. It has the same links and settings.
if ( class_exists( 'BignallOL\PrefixMigration', false ) ) {
	return;
}

if ( ! file_exists( __DIR__ . '/vendor/autoload.php' ) ) {
	add_action(
		'admin_notices',
		function () {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Bignall Offer Links is missing its dependencies. Run "composer install" in the plugin folder, or install a release zip.', 'bignall-offer-links' ) . '</p></div>';
		}
	);
	return;
}

if ( file_exists( __DIR__ . '/vendor-prefixed/autoload.php' ) ) {
	require_once __DIR__ . '/vendor-prefixed/autoload.php';
}
require_once __DIR__ . '/vendor/autoload.php';

// Sites that ran Offer Link Cloaker, as this plugin was called before 0.7.0: wait while it's
// active, then move its data to the new names before anything here reads it.
if ( BignallOL\PrefixMigration::ready( __FILE__ ) ) {
	BignallOL\Bootstrap::start( __FILE__ );
}
