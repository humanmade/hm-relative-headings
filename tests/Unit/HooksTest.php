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
use function HM\Relative_Headings\enter_query_loop;
use function HM\Relative_Headings\leave_query_loop;
use function HM\Relative_Headings\query_loop_depth;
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
		query_loop_depth( 0 );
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
	 * Runs the post title callback for a title block that printed $printed.
	 *
	 * The block's attributes always say level 1, so a result of any other level must come from what the block printed.
	 *
	 * @param int|string|null $printed A heading level to print (0 for a paragraph), or the exact HTML.
	 * @param int|null        $post_id The postId in the block's context, or null for no context.
	 * @param bool            $in_loop Whether the block renders inside a Query Loop (a post template block).
	 * @return mixed What the callback returned.
	 */
	private function render_title( $printed, ?int $post_id = 7, bool $in_loop = false ) {
		if ( is_int( $printed ) ) {
			$tag     = $printed > 0 ? "h{$printed}" : 'p';
			$printed = "<{$tag} class=\"wp-block-post-title\">Title</{$tag}>";
		}
		$instance = (object) [ 'context' => $post_id === null ? [] : [ 'postId' => $post_id ] ];

		if ( $in_loop ) {
			enter_query_loop( [ 'blockName' => 'core/post-template' ] );
		}
		$result = record_title_level( $printed, [ 'blockName' => 'core/post-title', 'attrs' => [ 'level' => 1 ] ], $instance );
		if ( $in_loop ) {
			leave_query_loop( '' );
		}

		return $result;
	}

	/**
	 * Re-levels a body that renders inside a Query Loop.
	 *
	 * @param string $html The body HTML.
	 * @return string The re-levelled body.
	 */
	private function relevel_in_loop( string $html ): string {
		enter_query_loop( [ 'blockName' => 'core/post-template' ] );
		$result = relevel_content( $html );
		leave_query_loop( '' );

		return $result;
	}

	public function testBootstrapRegistersAllHooks(): void {
		// Last, so the loop is counted from the final block name after other render_block_data filters ran.
		Filters\expectAdded( 'render_block_data' )->once()->with( 'HM\Relative_Headings\enter_query_loop', PHP_INT_MAX );
		// Last, so the loop counts as finished only after other filters on its output ran.
		Filters\expectAdded( 'render_block_core/post-template' )->once()->with( 'HM\Relative_Headings\leave_query_loop', PHP_INT_MAX );
		// The last priority sees what other filters did to the title, and the callback needs the block instance, the third argument.
		Filters\expectAdded( 'render_block_core/post-title' )->once()->with( 'HM\Relative_Headings\record_title_level', PHP_INT_MAX, 3 );

		bootstrap();

		// Priority 8 runs before do_blocks (9), so the filter sees the author's HTML and not what blocks rendered.
		$this->assertSame( 8, has_filter( 'the_content', 'HM\Relative_Headings\relevel_content' ) );
	}

	public function testContentIsUnchangedWhenNoTitleIsRecordedAndFilterIsNotSet(): void {
		$this->assertSame( self::GRANOLA, relevel_content( self::GRANOLA ) );
	}

	public function testFilterValueIsUsedWhenNoTitleIsRecorded(): void {
		Filters\expectApplied( self::FILTER )->once()->with( null, 7 )->andReturn( 3 );

		$this->assertSame(
			'<h3>Weekly sync</h3><p>Notes</p><h4>Actions</h4><ul><li>Ship it</li></ul>',
			relevel_content( self::GRANOLA )
		);
	}

	public function testRecordedTitleLevelSetsTopOneBelow(): void {
		Filters\expectApplied( self::FILTER )->never();

		$this->render_title( 3 );

		$this->assertSame(
			'<h4>Weekly sync</h4><p>Notes</p><h5>Actions</h5><ul><li>Ship it</li></ul>',
			relevel_content( self::GRANOLA )
		);
	}

	public function testParagraphTitleRecordsNothingAndFallsBackToFilter(): void {
		Filters\expectApplied( self::FILTER )->once()->with( null, 7 )->andReturn( 3 );

		$this->render_title( 0 );

		$this->assertSame( '<h3>A</h3>', relevel_content( '<h1>A</h1>' ) );
	}

	public function testTitleLevelSixClampsTopToSix(): void {
		$this->render_title( 6 );

		$this->assertSame( '<h6>A</h6>', relevel_content( '<h1>A</h1>' ) );
	}

	public function testLevelComesFromThePrintedTagNotTheBlockAttributes(): void {
		Filters\expectApplied( self::FILTER )->never();

		// The attributes say level 1, and a filter changed the printed tag to h4 inside a wrapper.
		$this->render_title( '<div class="wrap"><h4 class="wp-block-post-title"><a href="/">Title</a></h4></div>' );

		$this->assertSame( [ '1:7' => [ 'main' => 4, 'loop' => null ] ], title_levels() );
		$this->assertSame( '<h5>A</h5>', relevel_content( '<h1>A</h1>' ) );
	}

	public function testRecordTitleLevelReturnsBlockContentUnchanged(): void {
		$html = '<h1 class="wp-block-post-title">Title</h1>';

		$this->assertSame( $html, $this->render_title( $html ) );
	}

	public function testRecordTitleLevelReturnsNonStringContentUnchanged(): void {
		$this->assertNull( $this->render_title( null ) );
		$this->assertSame( [], title_levels() );
	}

	/**
	 * A title that printed nothing, such as a post with no title, must not claim the post's level.
	 *
	 * @dataProvider emptyTitleOutput
	 */
	public function testTitleThatPrintedNothingRecordsNothing( string $html ): void {
		Filters\expectApplied( self::FILTER )->once()->with( null, 7 )->andReturn( 3 );

		$this->render_title( $html );

		$this->assertSame( [], title_levels() );
		$this->assertSame( '<h3>A</h3>', relevel_content( '<h1>A</h1>' ) );
	}

	public function emptyTitleOutput() : array {
		return [
			'empty'      => [ '' ],
			'whitespace' => [ " \n\t" ],
			'paragraph'  => [ '<p class="wp-block-post-title">Title</p>' ],
			'plain text' => [ 'Title' ],
		];
	}

	public function testLevelIsRecordedAgainstTheBlocksPostNotTheCurrentPost(): void {
		Filters\expectApplied( self::FILTER )->never();

		$this->current_post_id = 99;
		$this->render_title( 3, 7 );

		$this->assertSame( [ '1:7' => [ 'main' => 3, 'loop' => null ] ], title_levels() );
		$this->current_post_id = 7;
		$this->assertSame( '<h4>A</h4>', relevel_content( '<h1>A</h1>' ) );
	}

	public function testMissingContextFallsBackToTheCurrentPost(): void {
		Filters\expectApplied( self::FILTER )->never();

		$this->current_post_id = 12;
		$this->render_title( 3, null );

		$this->assertSame( [ '1:12' => [ 'main' => 3, 'loop' => null ] ], title_levels() );
		$this->assertSame( '<h4>A</h4>', relevel_content( '<h1>A</h1>' ) );
	}

	public function testMissingContextAndNoCurrentPostRecordsNothing(): void {
		$this->current_post_id = 0;

		$this->render_title( 3, null );

		$this->assertSame( [], title_levels() );
	}

	public function testMissingInstanceFallsBackToTheCurrentPost(): void {
		record_title_level( '<h3>Title</h3>', [ 'blockName' => 'core/post-title', 'attrs' => [] ], null );

		$this->assertSame( [ '1:7' => [ 'main' => 3, 'loop' => null ] ], title_levels() );
	}

	public function testLevelRecordedForAnotherPostIsNotUsed(): void {
		Filters\expectApplied( self::FILTER )->once()->with( null, 7 )->andReturn( 3 );

		$this->render_title( 6, 8 );

		// The body being filtered belongs to post 7, so post 8's title must not shift it.
		$this->assertSame( '<h3>A</h3>', relevel_content( '<h1>A</h1>' ) );
	}

	public function testLevelRecordedOnAnotherBlogIsNotUsed(): void {
		Filters\expectApplied( self::FILTER )->once()->with( null, 7 )->andReturn( 3 );

		$this->render_title( 6, 7 );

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

		$this->render_title( 3 );

		$this->assertSame( '<h4>A</h4>', relevel_content( '<h1>A</h1>' ) );
		$this->assertSame( '<h4>B</h4>', relevel_content( '<h1>B</h1>' ) );
	}

	public function testEachPostUsesItsOwnTitleLevel(): void {
		$this->render_title( 3, 7 );
		$this->render_title( 1, 8 );

		$this->assertSame( '<h4>A</h4>', relevel_content( '<h1>A</h1>' ) );
		$this->current_post_id = 8;
		$this->assertSame( '<h2>A</h2>', relevel_content( '<h1>A</h1>' ) );
	}

	public function testLaterTitleBlockForTheSamePostReplacesRecordedLevel(): void {
		$this->render_title( 3 );
		$this->render_title( 1 );

		$this->assertSame( '<h2>A</h2>', relevel_content( '<h1>A</h1>' ) );
	}

	public function testQueryLoopTitleSetsTheLoopLevelAndNotTheMainLevel(): void {
		$this->render_title( 3 );
		$this->render_title( 1, 7, true );

		$this->assertSame( [ '1:7' => [ 'main' => 3, 'loop' => 1 ] ], title_levels() );
		$this->assertSame( '<h4>A</h4>', relevel_content( '<h1>A</h1>' ) );
		$this->assertSame( '<h2>A</h2>', $this->relevel_in_loop( '<h1>A</h1>' ) );
	}

	public function testMainTitleAfterAQueryLoopTitleKeepsBothLevels(): void {
		$this->render_title( 1, 7, true );
		$this->render_title( 3 );

		$this->assertSame( [ '1:7' => [ 'main' => 3, 'loop' => 1 ] ], title_levels() );
	}

	public function testQueryLoopTitleDoesNotSetTheLevelOutsideItsLoop(): void {
		Filters\expectApplied( self::FILTER )->once()->with( null, 7 );

		$this->render_title( 3, 7, true );

		$this->assertSame( self::GRANOLA, relevel_content( self::GRANOLA ) );
		$this->assertSame( '<h4>A</h4>', $this->relevel_in_loop( '<h1>A</h1>' ) );
	}

	public function testMainTitleDoesNotSetTheLevelInsideAQueryLoop(): void {
		Filters\expectApplied( self::FILTER )->once()->with( null, 7 );

		$this->render_title( 3 );

		$this->assertSame( self::GRANOLA, $this->relevel_in_loop( self::GRANOLA ) );
	}

	public function testQueryLoopTitleIsReplacedByALaterQueryLoopTitle(): void {
		$this->render_title( 1, 7, true );
		$this->render_title( 3, 7, true );

		$this->assertSame( '<h4>A</h4>', $this->relevel_in_loop( '<h1>A</h1>' ) );
	}

	public function testTitleAfterAnInnerLoopEndedIsStillInTheOuterLoop(): void {
		$loop = [ 'blockName' => 'core/post-template' ];
		$this->render_title( 3 );

		enter_query_loop( $loop );
		enter_query_loop( $loop );
		leave_query_loop( '' );
		// Still inside the outer loop, so this title must set the loop level and not the main level.
		record_title_level( '<h1>Title</h1>', [ 'blockName' => 'core/post-title' ], (object) [ 'context' => [ 'postId' => 7 ] ] );
		leave_query_loop( '' );

		$this->assertSame( [ '1:7' => [ 'main' => 3, 'loop' => 1 ] ], title_levels() );
		$this->assertSame( '<h4>A</h4>', relevel_content( '<h1>A</h1>' ) );
	}

	public function testTitleHeadingCarriesTheTitleClassEvenAfterAnotherHeading(): void {
		$this->render_title( '<h2 class="screen-reader-text">Skip</h2><h1 class="wp-block-post-title">Title</h1>' );

		$this->assertSame( [ '1:7' => [ 'main' => 1, 'loop' => null ] ], title_levels() );
	}

	public function testHeadingWithoutTheTitleClassStillRecordsItsLevel(): void {
		$this->render_title( '<h4>Title</h4>' );

		$this->assertSame( [ '1:7' => [ 'main' => 4, 'loop' => null ] ], title_levels() );
	}

	public function testQueryLoopDepthCountsNestedLoops(): void {
		$loop = [ 'blockName' => 'core/post-template' ];

		enter_query_loop( $loop );
		enter_query_loop( $loop );
		$this->assertSame( 2, query_loop_depth() );

		leave_query_loop( '' );
		$this->assertSame( 1, query_loop_depth() );

		leave_query_loop( '' );
		$this->assertSame( 0, query_loop_depth() );
	}

	public function testOtherBlocksDoNotChangeTheQueryLoopDepth(): void {
		enter_query_loop( [ 'blockName' => 'core/group' ] );
		enter_query_loop( [] );

		$this->assertSame( 0, query_loop_depth() );
	}

	public function testLeavingMoreOftenThanEnteringKeepsTheDepthAtZero(): void {
		leave_query_loop( '' );
		leave_query_loop( '' );
		$this->assertSame( 0, query_loop_depth() );

		enter_query_loop( [ 'blockName' => 'core/post-template' ] );
		$this->assertSame( 1, query_loop_depth() );
	}

	public function testEnteringAndLeavingReturnTheirInputUnchanged(): void {
		$block = [ 'blockName' => 'core/post-template', 'attrs' => [] ];

		$this->assertSame( $block, enter_query_loop( $block ) );
		$this->assertSame( '<ul></ul>', leave_query_loop( '<ul></ul>' ) );
	}

	public function testFilterReceivesThePostId(): void {
		Filters\expectApplied( self::FILTER )->once()->with( null, 12 )->andReturn( 3 );

		$this->current_post_id = 12;

		$this->assertSame( '<h3>A</h3>', relevel_content( '<h1>A</h1>' ) );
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
