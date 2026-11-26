<?php
/**
 * Re-levels the headings in post content so they sit below the post title.
 *
 * @package hm-relative-headings
 */

namespace HM\Relative_Headings;

/**
 * Matches the opening and closing tags of h1-h6 and skips the spans where a heading tag is not a heading.
 *
 * A tag name ends at whitespace, `/` or `>`, so `<h1-card>` is not a heading. HTML comments and the
 * script, style, textarea and pre elements are matched first and then discarded, so the heading
 * match never starts inside them. The `i` flag makes the closing-tag backreference case-insensitive.
 */
const HEADING_TAG = '#(?:<!--.*?-->|<(script|style|textarea|pre)(?=[\s/>])[^>]*>.*?</\1\s*>)(*SKIP)(*FAIL)'
	. '|<(?<slash>/?)h(?<level>[1-6])(?=[\s/>])(?<attrs>[^>]*)>#is';

/**
 * Re-levels a body's headings so its highest heading sits at $top.
 *
 * The shift is signed, so a body that is too deep moves up as well as one that
 * is too shallow moving down. Levels stay relative to each other, opening and
 * closing tags shift alike, attributes are kept, and levels clamp to 1-6.
 * Lookalikes such as headings inside comments or `pre` are neither counted nor changed.
 *
 * @param string $html The body HTML, at the author's literal levels.
 * @param int    $top  The level the highest heading should occupy.
 * @return string The HTML with its headings re-levelled.
 */
function anchor_headings( string $html, int $top ): string {
	// A failed match (false) returns the body as it is, like no headings (0).
	if ( ! preg_match_all( HEADING_TAG, $html, $matches ) ) {
		return $html;
	}

	$shift = $top - (int) min( $matches['level'] );
	if ( $shift === 0 ) {
		return $html;
	}

	return preg_replace_callback(
		HEADING_TAG,
		static function ( array $tag ) use ( $shift ): string {
			$level = max( 1, min( 6, (int) $tag['level'] + $shift ) );
			return '<' . $tag['slash'] . 'h' . $level . $tag['attrs'] . '>';
		},
		$html
	) ?? $html;
}

/**
 * Hooks the plugin into WordPress.
 */
function bootstrap(): void {
	add_filter( 'render_block', __NAMESPACE__ . '\\record_title_level', 10, 3 );
	add_filter( 'the_content', __NAMESPACE__ . '\\relevel_content', 99 );
}

/**
 * Reads or replaces the title levels recorded for this request, keyed by post ID.
 *
 * Block templates render a post's title block before its post content block, so
 * the post's title level is known by the time its body is filtered.
 *
 * @param array<int,int>|null $replace Levels to store instead of the current ones. Null only reads, and [] clears, which tests use to reset.
 * @return array<int,int> The stored levels.
 */
function title_levels( ?array $replace = null ): array {
	static $stored = [];

	if ( $replace !== null ) {
		$stored = $replace;
	}

	return $stored;
}

/**
 * Records the level of a post title block that printed something.
 *
 * Runs after the block rendered, so a title that printed nothing, or that
 * printed a paragraph (level 0), records nothing.
 *
 * @param string|mixed   $block_content The rendered block HTML.
 * @param array          $block         The parsed block.
 * @param \WP_Block|null $instance      The block instance, whose context holds the post ID.
 * @return string|mixed The block HTML, unchanged.
 */
function record_title_level( $block_content, array $block, $instance = null ) {
	if ( ( $block['blockName'] ?? '' ) !== 'core/post-title' || ! is_string( $block_content ) || trim( $block_content ) === '' ) {
		return $block_content;
	}

	// The block's own default is 2 when it has no `level` attribute.
	$level   = (int) ( $block['attrs']['level'] ?? 2 );
	$post_id = (int) ( $instance->context['postId'] ?? get_the_ID() );
	if ( $level > 0 && $post_id > 0 ) {
		title_levels( [ $post_id => $level ] + title_levels() );
	}

	return $block_content;
}

/**
 * Re-levels the headings in a post body to sit below the post title.
 *
 * The body is re-levelled to one below the title level recorded for its own post.
 * With none recorded, the `hm_relative_headings_top_level` filter supplies the
 * level, and a non-numeric result (the default is null) leaves the body as is.
 *
 * @param string $content The post body HTML.
 * @return string The body with its headings re-levelled.
 */
function relevel_content( $content ) {
	// An earlier filter may have returned a non-string, and a type error here would break the page.
	if ( ! is_string( $content ) ) {
		return $content;
	}

	$level = title_levels()[ (int) get_the_ID() ] ?? null;

	if ( $level === null ) {
		$filtered = apply_filters( 'hm_relative_headings_top_level', null );
		// Without a recorded title level or a site-set level, leave the content alone.
		if ( ! is_numeric( $filtered ) ) {
			return $content;
		}
		$top = (int) $filtered;
	} else {
		$top = $level + 1;
	}

	return anchor_headings( $content, max( 1, min( 6, $top ) ) );
}
