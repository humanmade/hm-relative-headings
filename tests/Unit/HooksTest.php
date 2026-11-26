<?php
/**
 * Tests for the hook callbacks, with WordPress functions mocked by Brain Monkey.
 *
 * @package hm-relative-headings
 */

namespace HM\Relative_Headings\Tests\Unit;

use Brain\Monkey;
use Brain\Monkey\Filters;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase;

use function HM\Relative_Headings\bootstrap;
use function HM\Relative_Headings\record_title_level;
use function HM\Relative_Headings\relevel_content;
use function HM\Relative_Headings\title_level;

class HooksTest extends TestCase {
	use MockeryPHPUnitIntegration;

	private const FILTER = 'hm_relative_headings_top_level';

	// What H2 renders from a Granola note with `#` and `##` headings.
	private const GRANOLA = '<h1>Weekly sync</h1><p>Notes</p><h2>Actions</h2><ul><li>Ship it</li></ul>';

	protected function setUp() : void {
		parent::setUp();
		Monkey\setUp();
		title_level( null, true );
	}

	protected function tearDown() : void {
		Monkey\tearDown();
		parent::tearDown();
	}

	private function title_block( array $attrs ) : array {
		return [
			'blockName' => 'core/post-title',
			'attrs'     => $attrs,
		];
	}

	public function testBootstrapRegistersBothHooks(): void {
		bootstrap();

		$this->assertSame( 10, has_filter( 'render_block_data', 'HM\Relative_Headings\record_title_level' ) );
		$this->assertSame( 99, has_filter( 'the_content', 'HM\Relative_Headings\relevel_content' ) );
	}

	public function testContentIsUnchangedWhenNoTitleIsRecordedAndFilterIsNotSet(): void {
		$this->assertSame( self::GRANOLA, relevel_content( self::GRANOLA ) );
	}

	public function testFilterValueIsUsedWhenNoTitleIsRecorded(): void {
		Filters\expectApplied( self::FILTER )->once()->with( null )->andReturn( 3 );

		$this->assertSame(
			'<h3>Weekly sync</h3><p>Notes</p><h4>Actions</h4><ul><li>Ship it</li></ul>',
			relevel_content( self::GRANOLA )
		);
	}

	public function testRecordedTitleLevelSetsTopOneBelow(): void {
		Filters\expectApplied( self::FILTER )->never();

		record_title_level( $this->title_block( [ 'level' => 3 ] ) );

		$this->assertSame(
			'<h4>Weekly sync</h4><p>Notes</p><h5>Actions</h5><ul><li>Ship it</li></ul>',
			relevel_content( self::GRANOLA )
		);
	}

	public function testMissingLevelAttributeCountsAsTwo(): void {
		Filters\expectApplied( self::FILTER )->never();

		record_title_level( $this->title_block( [] ) );

		$this->assertSame( '<h3>A</h3>', relevel_content( '<h1>A</h1>' ) );
	}

	public function testLevelZeroRecordsNothingAndFallsBackToFilter(): void {
		Filters\expectApplied( self::FILTER )->once()->with( null )->andReturn( 3 );

		record_title_level( $this->title_block( [ 'level' => 0 ] ) );

		$this->assertSame( '<h3>A</h3>', relevel_content( '<h1>A</h1>' ) );
	}

	public function testTitleLevelSixClampsTopToSix(): void {
		record_title_level( $this->title_block( [ 'level' => 6 ] ) );

		$this->assertSame( '<h6>A</h6>', relevel_content( '<h1>A</h1>' ) );
	}

	public function testOtherBlocksAreNotRecorded(): void {
		record_title_level(
			[
				'blockName' => 'core/heading',
				'attrs'     => [ 'level' => 4 ],
			]
		);

		$this->assertNull( title_level() );
	}

	public function testRecordTitleLevelReturnsBlockDataUnchanged(): void {
		$block = $this->title_block( [ 'level' => 1 ] );

		$this->assertSame( $block, record_title_level( $block ) );
	}

	/**
	 * A filter that ran earlier can return a non-string, and a fatal error here would take the page down.
	 *
	 * @dataProvider nonStringContent
	 */
	public function testNonStringContentIsReturnedUnchanged( $content ): void {
		$this->assertSame( $content, relevel_content( $content ) );
	}

	public function nonStringContent() : array {
		return [
			'null'  => [ null ],
			'false' => [ false ],
			'array' => [ [ '<h1>A</h1>' ] ],
		];
	}

	public function testRecordedLevelIsReusedForLaterBodies(): void {
		Filters\expectApplied( self::FILTER )->never();

		record_title_level( $this->title_block( [ 'level' => 3 ] ) );

		$this->assertSame( '<h4>A</h4>', relevel_content( '<h1>A</h1>' ) );
		$this->assertSame( '<h4>B</h4>', relevel_content( '<h1>B</h1>' ) );
	}

	public function testLaterTitleBlockReplacesRecordedLevel(): void {
		record_title_level( $this->title_block( [ 'level' => 3 ] ) );
		record_title_level( $this->title_block( [ 'level' => 1 ] ) );

		$this->assertSame( '<h2>A</h2>', relevel_content( '<h1>A</h1>' ) );
	}

	/**
	 * @dataProvider filterValues
	 */
	public function testFilterValueIsClampedToOneToSix( $value, string $expected ): void {
		Filters\expectApplied( self::FILTER )->once()->andReturn( $value );

		$this->assertSame( $expected, relevel_content( '<h3>A</h3>' ) );
	}

	public function filterValues() : array {
		return [
			'zero'     => [ 0, '<h1>A</h1>' ],
			'negative' => [ -4, '<h1>A</h1>' ],
			'seven'    => [ 7, '<h6>A</h6>' ],
			'string'   => [ '4', '<h4>A</h4>' ],
		];
	}
}
