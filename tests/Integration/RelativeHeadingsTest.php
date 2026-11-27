<?php
/**
 * Tests the plugin inside a real WordPress install.
 *
 * @package hm-relative-headings
 */

namespace HM\Relative_Headings\Tests\Integration;

use WP_UnitTestCase;

class RelativeHeadingsTest extends WP_UnitTestCase {
	private const BODY = '<h1>Weekly sync</h1><p>Notes</p><h2>Actions</h2>';

	public function set_up(): void {
		parent::set_up();
		\HM\Relative_Headings\title_levels( [] );
		\HM\Relative_Headings\query_loop_depth( 0 );
	}

	public function testBodyStartsOneLevelBelowTheTitleBlockInsideAGroup(): void {
		$post_id = self::factory()->post->create(
			[
				'post_title'   => 'Post title',
				'post_content' => self::BODY,
			]
		);
		$this->go_to( get_permalink( $post_id ) );
		the_post();

		$template = '<!-- wp:group --><div class="wp-block-group">'
			. '<!-- wp:post-title {"level":1} /-->'
			. '<!-- wp:post-content /-->'
			. '</div><!-- /wp:group -->';

		$html = do_blocks( $template );

		$this->assertStringContainsString( '>Post title</h1>', $html );
		$this->assertStringContainsString( '<h2>Weekly sync</h2>', $html );
		$this->assertStringContainsString( '<h3>Actions</h3>', $html );
		$this->assertStringNotContainsString( '<h1>', $html );
	}

	public function testRenderingDoesNotChangeStoredPostContent(): void {
		$post_id = self::factory()->post->create( [ 'post_content' => self::BODY ] );

		add_filter( 'hm_relative_headings_top_level', static fn() => 2 );
		$rendered = apply_filters( 'the_content', get_post( $post_id )->post_content );
		clean_post_cache( $post_id );

		$this->assertStringContainsString( '<h2>Weekly sync</h2>', $rendered );
		$this->assertSame( self::BODY, get_post( $post_id )->post_content );
	}

	public function testExcerptRenderedAfterTitleBlockKeepsTitleLevel(): void {
		$post_id = self::factory()->post->create(
			[
				'post_title'   => 'Post title',
				'post_content' => self::BODY,
				'post_excerpt' => '',
			]
		);
		$this->go_to( get_permalink( $post_id ) );
		the_post();

		$html = do_blocks(
			'<!-- wp:post-title {"level":3} /--><!-- wp:post-excerpt /--><!-- wp:post-content /-->'
		);

		$this->assertStringContainsString( '<h4>Weekly sync</h4>', $html );
		$this->assertStringNotContainsString( '<h1>Weekly', $html );
	}

	/**
	 * A Query Loop that prints only the titles of posts of a type, at the given title level.
	 */
	private function title_loop( int $level, string $post_type = 'post' ): string {
		return '<!-- wp:query {"queryId":1,"query":{"perPage":2,"postType":"' . $post_type . '","inherit":false}} -->'
			. '<div class="wp-block-query"><!-- wp:post-template -->'
			. '<!-- wp:post-title {"level":' . $level . '} /-->'
			. '<!-- /wp:post-template --></div><!-- /wp:query -->';
	}

	public function testHeaderQueryLoopOfOtherPostsDoesNotShiftAPageWithoutATitleBlock(): void {
		self::factory()->post->create_many( 2, [ 'post_type' => 'post' ] );
		$page_id = self::factory()->post->create(
			[
				'post_type'    => 'page',
				'post_content' => self::BODY,
			]
		);
		$this->go_to( get_permalink( $page_id ) );
		the_post();

		// The loop prints the other posts' titles at level 6, then the page body renders with no title block of its own.
		$loop = do_blocks( $this->title_loop( 6 ) );
		$html = do_blocks( '<!-- wp:post-content /-->' );

		$this->assertStringContainsString( '</h6>', $loop );
		$this->assertStringContainsString( '<h1>Weekly sync</h1>', $html );
		$this->assertStringContainsString( '<h2>Actions</h2>', $html );
	}

	public function testQueryLoopInsideTheBodyDoesNotChangeTheOuterBodyLevel(): void {
		self::factory()->post->create_many( 2, [ 'post_type' => 'post' ] );
		// A page, so the loop of posts does not list the outer post and give it a second title.
		$page_id = self::factory()->post->create(
			[
				'post_type'    => 'page',
				'post_title'   => 'Outer title',
				'post_content' => '<h1>Outer heading</h1><p>Text</p>' . $this->title_loop( 3 ),
			]
		);
		$this->go_to( get_permalink( $page_id ) );
		the_post();

		$html = do_blocks( '<!-- wp:post-title {"level":1} /--><!-- wp:post-content /-->' );

		$this->assertStringContainsString( 'wp-block-post-template', $html, 'The inner loop must have rendered.' );
		$this->assertStringContainsString( '<h2>Outer heading</h2>', $html );
		// The filter runs before the blocks in the body render, so it never sees the loop's titles.
		$this->assertSame( 2, substr_count( $html, '<h3 class="wp-block-post-title">' ) );
	}

	public function testQueryLoopInsideTheBodyThatListsTheSamePostKeepsTheMainTitleLevel(): void {
		// The only page, so the loop of pages lists the outer post itself and prints a second title for it.
		$page_id = self::factory()->post->create(
			[
				'post_type'    => 'page',
				'post_title'   => 'Outer title',
				'post_content' => '<h1>Outer heading</h1><p>Text</p>' . $this->title_loop( 3, 'page' ),
			]
		);
		$this->go_to( get_permalink( $page_id ) );
		the_post();

		// The first body's loop prints a title for the post. The second body renders after it, and must still sit below the main title.
		$html = do_blocks( '<!-- wp:post-title {"level":1} /--><!-- wp:post-content /--><!-- wp:post-content /-->' );

		$this->assertStringContainsString( '>Outer title</h1>', $html );
		$this->assertStringContainsString( '<h3 class="wp-block-post-title">Outer title</h3>', $html, 'The loop must list the outer post.' );
		$this->assertSame( 2, substr_count( $html, '<h2>Outer heading</h2>' ), 'Both bodies sit below the main title.' );
		$this->assertSame( 2, substr_count( $html, '<h3 class="wp-block-post-title">' ), 'Each body prints one loop title, which is not re-levelled.' );
	}

	public function testQueryLoopInTheTemplateThatListsTheSamePostKeepsTheMainTitleLevel(): void {
		// The only page, so the loop of pages lists the post itself and prints a second title for it.
		$page_id = self::factory()->post->create(
			[
				'post_type'    => 'page',
				'post_title'   => 'Outer title',
				'post_content' => self::BODY,
			]
		);
		$this->go_to( get_permalink( $page_id ) );
		the_post();

		$html = do_blocks( '<!-- wp:post-title {"level":1} /-->' . $this->title_loop( 3, 'page' ) . '<!-- wp:post-content /-->' );

		$this->assertStringContainsString( '<h3 class="wp-block-post-title">Outer title</h3>', $html, 'The loop must list the page.' );
		$this->assertStringContainsString( '<h2>Weekly sync</h2>', $html );
		$this->assertStringContainsString( '<h3>Actions</h3>', $html );
	}

	public function testPostContentInsideAQueryLoopSitsBelowTheLoopTitleNotTheMainTitle(): void {
		// The only page, so the loop of pages lists the post that the main title and body belong to.
		$page_id = self::factory()->post->create(
			[
				'post_type'    => 'page',
				'post_title'   => 'Outer title',
				'post_content' => self::BODY,
			]
		);
		$this->go_to( get_permalink( $page_id ) );
		the_post();

		$loop = '<!-- wp:query {"queryId":1,"query":{"perPage":2,"postType":"page","inherit":false}} -->'
			. '<div class="wp-block-query"><!-- wp:post-template -->'
			. '<!-- wp:post-title {"level":3} /--><!-- wp:post-content /-->'
			. '<!-- /wp:post-template --></div><!-- /wp:query -->';

		$html = do_blocks( '<!-- wp:post-title {"level":1} /-->' . $loop . '<!-- wp:post-content /-->' );

		$this->assertStringContainsString( '<h3 class="wp-block-post-title">Outer title</h3>', $html, 'The loop must list the page.' );
		$this->assertSame( 1, substr_count( $html, '<h4>Weekly sync</h4>' ), 'The loop body sits below the loop title.' );
		$this->assertSame( 1, substr_count( $html, '<h2>Weekly sync</h2>' ), 'The main body sits below the main title.' );
	}

	public function testQueryLoopTitleDoesNotSetTheLevelOfTheContentOutsideTheLoop(): void {
		// The only page, so the loop of pages lists the post itself, and the template has no main title block.
		$page_id = self::factory()->post->create(
			[
				'post_type'    => 'page',
				'post_content' => self::BODY,
			]
		);
		$this->go_to( get_permalink( $page_id ) );
		the_post();

		$html = do_blocks( $this->title_loop( 3, 'page' ) . '<!-- wp:post-content /-->' );

		$this->assertStringContainsString( '</h3>', $html, 'The loop must have printed a title.' );
		$this->assertStringContainsString( '<h1>Weekly sync</h1>', $html );
		$this->assertStringContainsString( '<h2>Actions</h2>', $html );
	}

	public function testBodyLevelFollowsTheTagThatABlockFilterChangedTheTitleTo(): void {
		$post_id = self::factory()->post->create(
			[
				'post_title'   => 'Post title',
				'post_content' => self::BODY,
			]
		);
		$this->go_to( get_permalink( $post_id ) );
		the_post();

		add_filter( 'render_block_core/post-title', static fn( $html ) => str_replace( [ '<h1', '</h1>' ], [ '<h3', '</h3>' ], $html ) );

		$html = do_blocks( '<!-- wp:post-title {"level":1} /--><!-- wp:post-content /-->' );

		$this->assertStringContainsString( '>Post title</h3>', $html );
		$this->assertStringContainsString( '<h4>Weekly sync</h4>', $html );
		$this->assertStringContainsString( '<h5>Actions</h5>', $html );
	}
}
