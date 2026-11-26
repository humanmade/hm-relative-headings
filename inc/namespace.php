<?php
/**
 * Re-levels the headings in post content so they sit below the post title.
 *
 * @package hm-relative-headings
 */

namespace HM\Relative_Headings;

/**
 * Re-levels a body's headings so its highest heading sits at $top.
 *
 * The shift is signed, so a body that is too deep moves up as well as one that
 * is too shallow moving down. Levels stay relative to each other, opening and
 * closing tags shift alike, attributes are kept, and levels clamp to 1-6.
 * Only tags that an HTML parser reads as headings count, so lookalikes such as
 * headings inside comments, attribute values or scripts are neither counted nor changed.
 * Only opening tags set the shift, so a stray closing tag does not.
 *
 * An unclosed script, style, textarea or comment hides the rest of the body from
 * the parser, as it does from a browser, so the headings before it are changed and the rest is kept.
 *
 * @param string $html The body HTML, at the author's literal levels.
 * @param int    $top  The level the highest heading should occupy.
 * @return string The HTML with its headings re-levelled.
 */
function anchor_headings( string $html, int $top ): string {
	$levels = [];
	$scan   = new Heading_Processor( $html );
	while ( $scan->next_tag() ) {
		$level = $scan->heading_level();
		if ( $level !== null ) {
			$levels[] = $level;
		}
	}

	if ( ! $levels ) {
		return $html;
	}

	$shift = $top - min( $levels );
	if ( $shift === 0 ) {
		return $html;
	}

	$processor = new Heading_Processor( $html );
	while ( $processor->next_tag( [ 'tag_closers' => 'visit' ] ) ) {
		$level = $processor->heading_level();
		if ( $level !== null ) {
			$processor->set_heading_level( max( 1, min( 6, $level + $shift ) ) );
		}
	}

	return $processor->get_updated_html();
}

/**
 * Hooks the plugin into WordPress.
 */
function bootstrap(): void {
	add_filter( 'render_block', __NAMESPACE__ . '\\record_title_level', 10, 3 );
	// Before do_blocks (9), so the filter sees only the author's HTML and not the headings that blocks in it render.
	add_filter( 'the_content', __NAMESPACE__ . '\\relevel_content', 8 );
}

/**
 * Reads or replaces the title levels recorded for this request, keyed by blog and post ID.
 *
 * A post ID is only unique within one site of a multisite network.
 *
 * Block templates render a post's title block before its post content block, so
 * the post's title level is known by the time its body is filtered.
 *
 * @param array<string,int>|null $replace Levels to store instead of the current ones. Null only reads, and [] clears, which tests use to reset.
 * @return array<string,int> The stored levels, keyed `<blog ID>:<post ID>`.
 */
function title_levels( ?array $replace = null ): array {
	static $stored = [];

	if ( $replace !== null ) {
		$stored = $replace;
	}

	return $stored;
}

/**
 * Gets the key under which a post's title level is stored.
 *
 * @param int $post_id The post ID on the current blog.
 * @return string The key.
 */
function title_key( int $post_id ): string {
	return get_current_blog_id() . ':' . $post_id;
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
		title_levels( [ title_key( $post_id ) => $level ] + title_levels() );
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

	$level = title_levels()[ title_key( (int) get_the_ID() ) ] ?? null;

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
