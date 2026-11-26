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
 *
 * @param string $html The body HTML, at the author's literal levels.
 * @param int    $top  The level the highest heading should occupy.
 * @return string The HTML with its headings re-levelled.
 */
function anchor_headings( string $html, int $top ): string {
	preg_match_all( '#<h([1-6])\b#i', $html, $matches );
	$levels = array_map( 'intval', $matches[1] );
	if ( $levels === [] ) {
		return $html;
	}

	$shift = $top - min( $levels );
	if ( $shift === 0 ) {
		return $html;
	}

	return preg_replace_callback(
		'#<(/?)h([1-6])\b([^>]*)>#i',
		static function ( array $tag ) use ( $shift ): string {
			$level = max( 1, min( 6, (int) $tag[2] + $shift ) );
			return '<' . $tag[1] . 'h' . $level . $tag[3] . '>';
		},
		$html
	) ?? $html;
}

/**
 * Hooks the plugin into WordPress.
 */
function bootstrap(): void {
	add_filter( 'render_block_data', __NAMESPACE__ . '\\record_title_level' );
	add_filter( 'the_content', __NAMESPACE__ . '\\relevel_content', 99 );
}

/**
 * Reads or writes the level of the post title block rendered before the body.
 *
 * Block templates render the title block before the post content block, so
 * the title's level is known by the time the body is filtered. The level
 * stays stored for the rest of the request until another title block replaces it.
 *
 * @param int|null $level Level to store when $write is true. Null clears it, which tests use to reset.
 * @param bool     $write Whether to store $level.
 * @return int|null The stored level, or null when none is stored.
 */
function title_level( ?int $level = null, bool $write = false ): ?int {
	static $stored = null;

	if ( $write ) {
		$stored = $level;
	}

	return $stored;
}

/**
 * Records the level of a post title block before it renders.
 *
 * A level of 0 means the title renders as a paragraph, so it records nothing.
 *
 * @param array $parsed_block The block about to render.
 * @return array The block, unchanged.
 */
function record_title_level( array $parsed_block ): array {
	if ( ( $parsed_block['blockName'] ?? '' ) !== 'core/post-title' ) {
		return $parsed_block;
	}

	// The block's own default is 2 when it has no `level` attribute.
	$level = (int) ( $parsed_block['attrs']['level'] ?? 2 );
	if ( $level > 0 ) {
		title_level( $level, true );
	}

	return $parsed_block;
}

/**
 * Re-levels the headings in a post body to sit below the post title.
 *
 * The title level recorded earlier in the request is reused for every body.
 * With none recorded, the `hm_relative_headings_top_level` filter supplies the
 * level, and a non-numeric result (the default is null) leaves the body as is.
 *
 * @param string $content The post body HTML.
 * @return string The body with its headings re-levelled.
 */
function relevel_content( $content ) {
	$level = title_level();

	// An earlier filter may have returned a non-string, and a type error here would break the page.
	if ( ! is_string( $content ) ) {
		return $content;
	}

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
