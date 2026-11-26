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

		$rendered = apply_filters( 'the_content', get_post( $post_id )->post_content );
		clean_post_cache( $post_id );

		$this->assertStringContainsString( '<h2>Weekly sync</h2>', $rendered );
		$this->assertSame( self::BODY, get_post( $post_id )->post_content );
	}
}
