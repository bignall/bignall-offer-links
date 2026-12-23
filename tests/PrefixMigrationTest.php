<?php
/**
 * @package BignallOL
 */

declare(strict_types=1);

use BignallOL\PrefixMigration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PrefixMigrationTest extends TestCase {

	#[DataProvider( 'content' )]
	public function test_the_old_shortcode_takes_the_new_name( string $old, string $new ): void {
		self::assertSame( $new, PrefixMigration::newNames( $old ) );
	}

	/** @return array<string, array{string, string}> */
	public static function content(): array {
		return array(
			'with text'       => array( '[alc_link slug="a"]Get it[/alc_link]', '[bignall_ol_link slug="a"]Get it[/bignall_ol_link]' ),
			'self-closing'    => array( '[alc_link/]', '[bignall_ol_link/]' ),
			'escaped'         => array( '[[alc_link]]', '[[bignall_ol_link]]' ),
			'in JSON'         => array( '{"t":"[alc_link slug=\"a\"]"}', '{"t":"[bignall_ol_link slug=\"a\"]"}' ),
			'other shortcode' => array( '[alc_links]', '[alc_links]' ),
			'plain text'      => array( 'alc_link', 'alc_link' ),
		);
	}

	public function test_serialized_meta_stays_readable(): void {
		$new = PrefixMigration::newNamesInMeta( serialize( array( 'a' => array( '[alc_link id="1"]', 3 ) ) ) );
		self::assertSame( array( 'a' => array( '[bignall_ol_link id="1"]', 3 ) ), unserialize( $new ) );
	}

	public function test_serialized_objects_are_left_alone(): void {
		$old = serialize( array( (object) array( 'a' => '[alc_link id="1"]' ) ) );
		self::assertSame( $old, PrefixMigration::newNamesInMeta( $old ) );
	}
}
