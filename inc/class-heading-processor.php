<?php
/**
 * Tag processor that renames heading tags.
 *
 * @package hm-relative-headings
 */

namespace HM\Relative_Headings;

/**
 * Walks the tags of an HTML string and renames h1-h6 tags in place.
 *
 * Core offers no way to rename a tag, so this class queues the replacement itself
 * through the protected `bookmarks` and `lexical_updates`, the members that core's
 * own WP_HTML_Processor extends the tag processor with. Needs WordPress 6.5 or newer,
 * where `WP_HTML_Text_Replacement` takes a length and `next_tag()` pauses on incomplete tokens.
 */
class Heading_Processor extends \WP_HTML_Tag_Processor {
	/**
	 * Gets the level of the current tag when it is an h1-h6 tag, opening or closing.
	 *
	 * @return int|null The level 1-6, or null for any other tag.
	 */
	public function heading_level(): ?int {
		$tag = $this->get_tag();

		return $tag !== null && preg_match( '/^H([1-6])$/', $tag, $match ) ? (int) $match[1] : null;
	}

	/**
	 * Renames the current heading tag to another level, keeping the case of its `H` and its attributes.
	 *
	 * @param int $level The new level, 1-6.
	 */
	public function set_heading_level( int $level ): void {
		if ( ! $this->set_bookmark( 'heading' ) ) {
			return;
		}

		// The bookmark starts at the `<`, and a closing tag has a `/` before its name.
		$name_at = $this->bookmarks['heading']->start + ( $this->is_tag_closer() ? 2 : 1 );
		$this->release_bookmark( 'heading' );

		// The name is `h` plus the digit, so replace the digit only.
		$this->lexical_updates[] = new \WP_HTML_Text_Replacement( $name_at + 1, 1, (string) $level );
	}
}
