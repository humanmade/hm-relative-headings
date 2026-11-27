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
 * @param string $html The body HTML, at the author's literal levels.
 * @param int    $top  The level the highest heading should occupy.
 * @return string The HTML with its headings re-levelled.
 */
function anchor_headings( string $html, int $top ): string {
	$levels = [];
	$scan   = new Heading_Processor( $html );
	// By default next_tag() skips closing tags, so a stray closing tag does not set the shift.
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
	// A Query Loop renders its titles between these two hooks, and core gives those titles no Query Loop context.
	// Last, so the block name is the final one after other render_block_data filters ran.
	add_filter( 'render_block_data', __NAMESPACE__ . '\\enter_query_loop', PHP_INT_MAX );
	add_filter( 'render_block_core/post-template', __NAMESPACE__ . '\\leave_query_loop', PHP_INT_MAX );
	// Last, so the level comes from the heading that the block finally printed after other filters changed it.
	add_filter( 'render_block_core/post-title', __NAMESPACE__ . '\\record_title_level', PHP_INT_MAX, 3 );
	// Before do_blocks (9), so the filter sees only the author's HTML and not the headings that blocks in it render.
	add_filter( 'the_content', __NAMESPACE__ . '\\relevel_content', 8 );
}

/**
 * Reads or replaces the title levels recorded for this request.
 *
 * @param array<string,array{main:?int,loop:?int}>|null $replace Entries to store instead of the current ones. Null only reads, and [] clears, which tests use to reset.
 * @return array<string,array{main:?int,loop:?int}> The stored entries, keyed `<blog ID>:<post ID>`. Each holds the level of the post's title outside any Query Loop (`main`) and inside one (`loop`), or null when none rendered.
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
	// A post ID is only unique within one site of a multisite network.
	return get_current_blog_id() . ':' . $post_id;
}

/**
 * Reads or replaces how many Query Loops are rendering at this moment.
 *
 * @param int|null $replace The depth to store instead of the current one. Null only reads, and 0 resets, which tests use.
 * @return int The depth, 0 outside any Query Loop.
 */
function query_loop_depth( ?int $replace = null ): int {
	static $depth = 0;

	if ( $replace !== null ) {
		$depth = max( 0, $replace );
	}

	return $depth;
}

/**
 * Counts a Query Loop (post template block) that is about to render.
 *
 * @param array $parsed_block The parsed block.
 * @return array The block, unchanged.
 */
function enter_query_loop( $parsed_block ) {
	if ( ( $parsed_block['blockName'] ?? '' ) === 'core/post-template' ) {
		query_loop_depth( query_loop_depth() + 1 );
	}

	return $parsed_block;
}

/**
 * Counts a Query Loop (post template block) as finished.
 *
 * @param string|mixed $block_content The rendered block HTML.
 * @return string|mixed The block HTML, unchanged.
 */
function leave_query_loop( $block_content ) {
	query_loop_depth( query_loop_depth() - 1 );

	return $block_content;
}

/**
 * Records the level of the heading that a post title block printed.
 *
 * @param string|mixed   $block_content The rendered block HTML.
 * @param array          $block         The parsed block.
 * @param \WP_Block|null $instance      The block instance, whose context holds the post ID.
 * @return string|mixed The block HTML, unchanged.
 */
function record_title_level( $block_content, array $block, $instance = null ) {
	if ( ! is_string( $block_content ) ) {
		return $block_content;
	}

	// The printed tag, not the block's `level` attribute, because a block filter can change the tag.
	$title = new Heading_Processor( $block_content );
	$level = null;
	$first = null;
	// An extra heading in the output, such as a screen-reader one, must not be taken for the title.
	while ( $level === null && $title->next_tag() ) {
		$found = $title->heading_level();
		$first ??= $found;
		$level   = $found !== null && $title->has_class( 'wp-block-post-title' ) ? $found : null;
	}
	$level ??= $first;

	$post_id = (int) ( $instance->context['postId'] ?? get_the_ID() );
	if ( $level === null || $post_id < 1 ) {
		return $block_content;
	}

	$key    = title_key( $post_id );
	$stored = title_levels();
	$entry  = $stored[ $key ] ?? [
		'main' => null,
		'loop' => null,
	];
	// A template can list the post in a Query Loop too, and that loop's title sets the level only for the content inside the loop.
	$entry[ query_loop_depth() > 0 ? 'loop' : 'main' ] = $level;

	title_levels( [ $key => $entry ] + $stored );

	return $block_content;
}

/**
 * Re-levels the headings in a post body to sit below the post title.
 *
 * Content inside a Query Loop sits below that loop's title for the post, and content outside any loop below the post's main title.
 *
 * @param string $content The post body HTML.
 * @return string The body with its headings re-levelled.
 */
function relevel_content( $content ) {
	// An earlier filter may have returned a non-string, and a type error here would break the page.
	if ( ! is_string( $content ) ) {
		return $content;
	}

	$post_id = (int) get_the_ID();
	$level   = title_levels()[ title_key( $post_id ) ][ query_loop_depth() > 0 ? 'loop' : 'main' ] ?? null;

	if ( $level === null ) {
		$filtered = apply_filters( 'hm_relative_headings_top_level', null, $post_id );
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
