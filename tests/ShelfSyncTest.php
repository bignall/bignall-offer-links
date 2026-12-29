<?php
/**
 * @package BignallOL
 */

declare(strict_types=1);

use BignallOL\ShelfSync;
use PHPUnit\Framework\TestCase;

final class ShelfSyncTest extends TestCase {

	public function test_names_match_however_they_are_written(): void {
		self::assertSame( ShelfSync::key( 'Toys & Games' ), ShelfSync::key( 'toys and games' ) );
		self::assertSame( ShelfSync::key( 'Toys &amp; Games' ), ShelfSync::key( 'Toys & Games' ) );
		self::assertSame( ShelfSync::key( 'Warrior Plus' ), ShelfSync::key( 'WarriorPlus' ) );
		self::assertNotSame( ShelfSync::key( 'C' ), ShelfSync::key( 'C++' ) );
		self::assertNotSame( ShelfSync::key( '★' ), ShelfSync::key( '♥' ) );
	}

	public function test_whole_paths_match_before_names(): void {
		$ours   = array( 1 => 'Pets', 2 => "Pets\nToys", 3 => "Kids\nToys", 4 => 'Garden' );
		$theirs = array( 11 => 'pets', 12 => "Pets\nToys", 13 => "Home\nGarden", 14 => 'New' );
		self::assertSame( array( 1 => '11', 2 => '12', 4 => '13' ), ShelfSync::pair( $ours, $theirs ) );
	}

	public function test_a_name_two_have_is_not_guessed(): void {
		self::assertSame( array(), ShelfSync::pair( array( 1 => 'Toys' ), array( 11 => "Kids\nToys", 12 => "Pets\nToys" ) ) );
	}

	public function test_an_earlier_match_survives_a_rename(): void {
		self::assertSame( array( 1 => 'amazon' ), ShelfSync::pair( array( 1 => 'Amazon US' ), array( 'amazon' => 'Amazon', 'ebay' => 'eBay' ), array( 1 => 'amazon' ) ) );
		self::assertSame( array(), ShelfSync::pair( array( 1 => 'Amazon US' ), array( 'ebay' => 'eBay' ), array( 1 => 'gone' ) ) );
	}

	public function test_missing_domains(): void {
		self::assertSame( array( 'amzn.to' ), ShelfSync::missingDomains( array( 'walmart.com', 'amazon.com' ), array( 'goto.walmart.com', 'amazon.com', 'amzn.to' ) ) );
		self::assertSame( array( 'walmart.com' ), ShelfSync::missingDomains( array( 'goto.walmart.com' ), array( 'walmart.com' ) ) );
	}
}
