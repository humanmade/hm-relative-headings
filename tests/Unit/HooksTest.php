<?php
/**
 * Tests for the hook callbacks, with WordPress functions mocked by Brain Monkey.
 *
 * @package hm-relative-headings
 */

namespace HM\Relative_Headings\Tests\Unit;

use Brain\Monkey;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase;

use function HM\Relative_Headings\bootstrap;
use function HM\Relative_Headings\record_title_level;
use function HM\Relative_Headings\relevel_content;
use function HM\Relative_Headings\title_levels;

class HooksTest extends TestCase {
	use MockeryPHPUnitIntegration;

	private const FILTER = 'hm_relative_headings_top_level';

	// What H2 renders from a Granola note with `#` and `##` headings.
	private const GRANOLA = '<h1>Weekly sync</h1><p>Notes</p><h2>Actions</h2><ul><li>Ship it</li></ul>';

	// The post that get_the_ID() reports, which is the post being rendered.
	private int $current_post_id = 7;

	// The blog that get_current_blog_id() reports.
	private int $current_blog_id = 1;

	protected function setUp() : void {
		parent::setUp();
		Monkey\setUp();
		title_levels( [] );
		$this->current_post_id = 7;
		$this->current_blog_id = 1;
		Functions\when( 'get_the_ID' )->alias( fn() => $this->current_post_id );
		Functions\when( 'get_current_blog_id' )->alias( fn() => $this->current_blog_id );
	}

	protected function tearDown() : void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Runs the render_block callback for a post title block that printed $html.
	 *
	 * @param array    $attrs   The block's attributes.
	 * @param int|null $post_id The postId in the block's context, or null for no context.
	 * @param mixed    $html    What the block printed.
	 * @param string   $name    The block's name.
	 * @return mixed What the callback returned.
	 */
	private function render_title( array $attrs, ?int $post_id = 7, $html = '<h2>Title</h2>', string $name = 'core/post-title' ) {
		$instance = (object) [ 'context' => $post_id === null ? [] : [ 'postId' => $post_id ] ];

		return record_title_level( $html, [ 'blockName' => $name, 'attrs' => $attrs ], $instance );
	}

	public function testBootstrapRegistersBothHooks(): void {
		// The callback needs the block instance, which is the third argument.
		Filters\expectAdded( 'render_block' )->once()->with( 'HM\Relative_Headings\record_title_level', 10, 3 );

		bootstrap();

		// Priority 8 runs before do_blocks (9), so the filter sees the author's HTML and not what blocks rendered.
		$this->assertSame( 8, has_filter( 'the_content', 'HM\Relative_Headings\relevel_content' ) );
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

		$this->render_title( [ 'level' => 3 ] );

		$this->assertSame(
			'<h4>Weekly sync</h4><p>Notes</p><h5>Actions</h5><ul><li>Ship it</li></ul>',
			relevel_content( self::GRANOLA )
		);
	}

	public function testMissingLevelAttributeCountsAsTwo(): void {
		Filters\expectApplied( self::FILTER )->never();

		$this->render_title( [] );

		$this->assertSame( '<h3>A</h3>', relevel_content( '<h1>A</h1>' ) );
	}

	public function testLevelZeroRecordsNothingAndFallsBackToFilter(): void {
		Filters\expectApplied( self::FILTER )->once()->with( null )->andReturn( 3 );

		$this->render_title( [ 'level' => 0 ] );

		$this->assertSame( '<h3>A</h3>', relevel_content( '<h1>A</h1>' ) );
	}

	public function testTitleLevelSixClampsTopToSix(): void {
		$this->render_title( [ 'level' => 6 ] );

		$this->assertSame( '<h6>A</h6>', relevel_content( '<h1>A</h1>' ) );
	}

	public function testOtherBlocksAreNotRecorded(): void {
		$this->render_title( [ 'level' => 4 ], 7, '<h4>Heading</h4>', 'core/heading' );

		$this->assertSame( [], title_levels() );
	}

	public function testRecordTitleLevelReturnsBlockContentUnchanged(): void {
		$html = '<h1 class="wp-block-post-title">Title</h1>';

		$this->assertSame( $html, $this->render_title( [ 'level' => 1 ], 7, $html ) );
	}

	public function testRecordTitleLevelReturnsNonStringContentUnchanged(): void {
		$this->assertNull( $this->render_title( [ 'level' => 1 ], 7, null ) );
		$this->assertSame( [], title_levels() );
	}

	/**
	 * A title that printed nothing, such as a post with no title, must not claim the post's level.
	 *
	 * @dataProvider emptyTitleOutput
	 */
	public function testTitleThatPrintedNothingRecordsNothing( string $html ): void {
		Filters\expectApplied( self::FILTER )->once()->with( null )->andReturn( 3 );

		$this->render_title( [ 'level' => 1 ], 7, $html );

		$this->assertSame( [], title_levels() );
		$this->assertSame( '<h3>A</h3>', relevel_content( '<h1>A</h1>' ) );
	}

	public function emptyTitleOutput() : array {
		return [
			'empty'      => [ '' ],
			'whitespace' => [ " \n\t" ],
		];
	}

	public function testLevelIsRecordedAgainstTheBlocksPostNotTheCurrentPost(): void {
		Filters\expectApplied( self::FILTER )->never();

		$this->current_post_id = 99;
		$this->render_title( [ 'level' => 3 ], 7 );

		$this->assertSame( [ '1:7' => 3 ], title_levels() );
		$this->current_post_id = 7;
		$this->assertSame( '<h4>A</h4>', relevel_content( '<h1>A</h1>' ) );
	}

	public function testMissingContextFallsBackToTheCurrentPost(): void {
		Filters\expectApplied( self::FILTER )->never();

		$this->current_post_id = 12;
		$this->render_title( [ 'level' => 3 ], null );

		$this->assertSame( [ '1:12' => 3 ], title_levels() );
		$this->assertSame( '<h4>A</h4>', relevel_content( '<h1>A</h1>' ) );
	}

	public function testMissingContextAndNoCurrentPostRecordsNothing(): void {
		$this->current_post_id = 0;

		$this->render_title( [ 'level' => 3 ], null );

		$this->assertSame( [], title_levels() );
	}

	public function testMissingInstanceFallsBackToTheCurrentPost(): void {
		record_title_level( '<h2>Title</h2>', [ 'blockName' => 'core/post-title', 'attrs' => [ 'level' => 3 ] ], null );

		$this->assertSame( [ '1:7' => 3 ], title_levels() );
	}

	public function testLevelRecordedForAnotherPostIsNotUsed(): void {
		Filters\expectApplied( self::FILTER )->once()->with( null )->andReturn( 3 );

		$this->render_title( [ 'level' => 6 ], 8 );

		// The body being filtered belongs to post 7, so post 8's title must not shift it.
		$this->assertSame( '<h3>A</h3>', relevel_content( '<h1>A</h1>' ) );
	}

	public function testLevelRecordedOnAnotherBlogIsNotUsed(): void {
		Filters\expectApplied( self::FILTER )->once()->with( null )->andReturn( 3 );

		$this->render_title( [ 'level' => 6 ], 7 );

		// Blog 2 has a post 7 of its own, which the title on blog 1 does not describe.
		$this->current_blog_id = 2;
		$this->assertSame( '<h3>A</h3>', relevel_content( '<h1>A</h1>' ) );

		$this->current_blog_id = 1;
		$this->assertSame( '<h6>A</h6>', relevel_content( '<h1>A</h1>' ) );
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

	public function testRecordedLevelIsReusedForLaterBodiesOfTheSamePost(): void {
		Filters\expectApplied( self::FILTER )->never();

		$this->render_title( [ 'level' => 3 ] );

		$this->assertSame( '<h4>A</h4>', relevel_content( '<h1>A</h1>' ) );
		$this->assertSame( '<h4>B</h4>', relevel_content( '<h1>B</h1>' ) );
	}

	public function testEachPostUsesItsOwnTitleLevel(): void {
		$this->render_title( [ 'level' => 3 ], 7 );
		$this->render_title( [ 'level' => 1 ], 8 );

		$this->assertSame( '<h4>A</h4>', relevel_content( '<h1>A</h1>' ) );
		$this->current_post_id = 8;
		$this->assertSame( '<h2>A</h2>', relevel_content( '<h1>A</h1>' ) );
	}

	public function testLaterTitleBlockForTheSamePostReplacesRecordedLevel(): void {
		$this->render_title( [ 'level' => 3 ] );
		$this->render_title( [ 'level' => 1 ] );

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
