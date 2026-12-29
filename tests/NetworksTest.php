<?php
/**
 * @package BignallOL
 */

declare(strict_types=1);

use BignallOL\Importer;
use BignallOL\Links;
use BignallOL\Migrations;
use BignallOL\Networks;
use BignallOL\Sources\JVZoo\JVZooSource;
use BignallOL\Sources\WarriorPlus\WarriorPlusSource;
use PHPUnit\Framework\TestCase;

final class NetworksTest extends TestCase {

	public function test_domains_are_read_from_what_someone_types(): void {
		self::assertSame( array( 'example.com', 'shop.example.org' ), Networks::parseDomains( "https://www.example.com/a?b=1, *.shop.example.org\nexample.com nonsense" ) );
	}

	public function test_the_most_specific_domain_wins(): void {
		$map = array( 1 => array( 'example.com' ), 2 => array( 'shop.example.com' ) );
		self::assertSame( 1, Networks::match( 'https://www.example.com/x', $map ) );
		self::assertSame( 2, Networks::match( 'https://a.shop.example.com/x', $map ) );
		self::assertSame( 0, Networks::match( 'https://notexample.com/x', $map ) );
	}

	public function test_destinations_must_be_whole_web_addresses(): void {
		self::assertTrue( Links::isValidDestination( 'https://warriorplus.com/o2/a/abc/0' ) );
		foreach ( array( '', 'example.com', 'javascript:alert(1)', 'https://localhost/', 'https://a.com/ b', 'ftp://a.com/' ) as $bad ) {
			self::assertFalse( Links::isValidDestination( $bad ), $bad );
		}
	}

	public function test_pasted_lines(): void {
		self::assertSame(
			array(
				array( 'url' => 'https://a.com/1', 'name' => 'One' ),
				array( 'url' => 'https://a.com/2', 'name' => 'Two' ),
				array( 'url' => 'https://a.com/3', 'name' => '' ),
			),
			Importer::parsePasted( "One | https://a.com/1\n# note\n\nhttps://a.com/2 | Two\nhttps://a.com/3" )
		);
	}

	public function test_jvzoo_links_and_names(): void {
		self::assertSame( array( 'affiliate' => '12', 'product' => '34' ), JVZooSource::parseLink( 'https://jvz3.com/c/12/34' ) );
		self::assertNull( JVZooSource::parseLink( 'https://www.jvzoo.com/products/34' ) );

		// No WordPress HTTP functions exist here, so this would fail if it asked JVZoo for anything.
		$source = new JVZooSource();
		self::assertSame( 'JVZoo product 34', $source->offerFromUrl( 'https://jvz3.com/c/12/34' )->name );
		self::assertSame( 'Mine', $source->offerFromUrl( 'https://jvz3.com/c/12/34', 'Mine' )->name );
		self::assertTrue( JVZooSource::isStandInName( 'JVZoo product 34' ) );
		self::assertFalse( JVZooSource::isStandInName( 'JVZoo product 34 review' ) );
	}

	public function test_repeated_escaping_is_undone(): void {
		foreach ( array( 'don&#039;t', 'don&#39;t', 'don&amp;#039;t', 'don&amp;amp;#039;t' ) as $broken ) {
			self::assertSame( "don't", Migrations::unescape( $broken ) );
		}
		self::assertSame( 'A & B', Migrations::unescape( 'A &amp;amp; B' ) );
		self::assertSame( 'A &amp; B', Migrations::unescape( 'A &amp; B' ) );
	}

	public function test_warriorplus_records(): void {
		$offer = WarriorPlusSource::offerFromRequest(
			array( 'id' => 'affreq_1', 'status' => 'active', 'promote_url' => 'https://warriorplus.com/o2/a/x/0', 'offer' => array( 'id' => 'offer_1', 'name' => 'Thing', 'status' => 'Active' ) )
		);
		self::assertTrue( $offer->isPromotable() );
		self::assertNull( WarriorPlusSource::offerFromRequest( array( 'id' => 'affreq_2' ) ) );
	}
}
