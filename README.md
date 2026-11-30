# HM Relative Headings

Status: ready for testing

HM Relative Headings moves the headings in a post's content so that they sit
below the post title. The highest heading in the content becomes one level
below the title, and the other headings keep their level relative to it.

Text pasted from tools such as Granola often arrives with `#` headings, which
render as `<h1>`. When your theme prints the post title as an `<h2>`, those
headings outrank the title, and screen-reader users who navigate by heading
level get an outline that is out of order. The plugin fixes the outline in the
page that visitors receive.

For example, with a post title at `<h2>`, this content:

```html
<h1>Weekly sync</h1>
<h2>Actions</h2>
```

renders as:

```html
<h3>Weekly sync</h3>
<h4>Actions</h4>
```

The following examples are real WordPress output, before and after the plugin
runs. In this one, a block theme prints the post title as an `<h1>`, so the
content's highest heading moves from `<h1>` to `<h2>`:

![Before: the post title and the content's first heading are both H1. After: the content's headings move down one level, to H2, H3 and H4.](docs/images/title-block.png)

The plugin also moves headings up. If every heading in the content is too
deep, such as `<h4>` under an `<h2>` title, the highest one moves up to
`<h3>`. Levels stay between `<h1>` and `<h6>`, so headings that a shift pushes
past `<h6>` merge into `<h6>`, and a very deep outline loses the distinction
between its lowest levels. Content with no headings, or with headings that are
already at the right level, is not changed.

![Before: an H2 post title is followed by H4 and H5 headings. After: they move up to H3 and H4.](docs/images/body-too-deep.png)

![Before: headings H1 to H6 with the top level set to 4. After: they become H4, H5, and the last four all become H6.](docs/images/clamp-h6.png)

![Before and after are the same: an H2 post title is followed by H3 and H4 headings.](docs/images/already-correct.png)

## Install

Add the plugin to your site's plugins directory and activate it. The plugin
needs WordPress 6.5 or newer and has no settings page.

## Set the level for your theme

Block themes need no setup. The plugin reads the level of the heading with the
class `wp-block-post-title` that the Post Title block prints before the Post
Content block, so a filter that changes the title's tag changes the level too.
A title at level 2 puts the content's highest heading at `<h3>`. A Post Title
block with no level counts as level 2, which is the block's default.

Each post's content sits below that post's own title, and a title that belongs
to another post on the page does not change it. Content inside a Query Loop
sits below that loop's Post Title block for the post. Content outside any
Query Loop sits below the post's main Post Title block, the one outside any
loop. A Query Loop title never sets the level for content outside its loop,
and the main title never sets it for content inside a loop. When the matching
title is missing, the content follows the filter below, or stays unchanged
without it.

![Before: an H1 page title with H1 content, then a Query Loop with an H3 title for the same page and H1 content. After: the main content starts at H2, and the content inside the loop starts at H4, below the loop's H3 title.](docs/images/query-loop.png)

Classic themes are not supported. A classic theme prints its title with
template code, so the plugin cannot read the title's level.

When no Post Title block rendered for a post, the plugin leaves its content
unchanged. This happens in REST API responses, on a headless front end such as
H2, in a block theme template that has no Post Title block, and when the Post
Title block is set to "paragraph" or has an empty title. To re-level the
content in these cases, set the level with the `hm_relative_headings_top_level`
filter.

To set the level for a front end whose post title is an `<h2>`, return 3:

```php
add_filter( 'hm_relative_headings_top_level', function () {
	return 3;
} );
```

![Before: notes pasted with H1 and H2 headings. After: with the filter returning 3, they become H3 and H4.](docs/images/filter-level-3.png)

The filter takes the level, which is null by default, and the ID of the post
being rendered. The plugin keeps the result between 1 and 6. To set the level
for pages only:

```php
add_filter( 'hm_relative_headings_top_level', function ( $level, $post_id ) {
	return get_post_type( $post_id ) === 'page' ? 3 : $level;
}, 10, 2 );
```

## What the plugin does not change

- **Stored content.** The plugin changes only the output. The editor shows the
  headings that the author wrote, and deactivating the plugin restores the
  original levels with no data change.
- **Comments.** Comment text does not pass through the content filter that the
  plugin uses, so comments are not affected.
- **Headings that blocks and shortcodes print.** The plugin changes the
  headings that you wrote in the content, before blocks and shortcodes in it
  render. A heading that a Query Loop, Latest Posts block, table of contents or
  shortcode prints keeps its level, and a title that such a block prints for
  the same post does not change the level of the content outside that block.
- **Text that only looks like a heading.** Headings inside HTML comments,
  scripts, styles and text areas, in attribute values, and in custom elements
  such as `<h1-card>` are not headings, so the plugin leaves them as they are.
  Code that you show as text, such as `&lt;h1&gt;` in a paragraph, is also safe.
  A real `<h1>` tag inside a `<pre>` block is a heading, so the plugin changes
  it.

![Before: an H1 post title with an H1 heading, a commented-out heading, escaped code, a script, an attribute value and a custom element. After: only the real heading moves to H2.](docs/images/lookalikes.png)

## Limits

- **Paged posts.** Content split with `<!--nextpage-->` is re-levelled one page
  at a time, so the highest heading on each page sits below the title.
- **Heading block settings.** The editor still shows the level that the author
  chose for a Heading block, while the page shows the new level.
- **Headings inside `<select>`, `<svg>` and shortcode attributes.** These still
  count and change.

## Development

The project uses [devbox](https://www.jetify.com/devbox) for PHP, Composer for
packages, and Docker for the integration tests' database.

```sh
devbox run -- composer install
devbox run -- composer run lint
devbox run -- composer run test:unit
devbox run -- composer run test:integration
```

The unit tests run without WordPress. The integration tests start a
temporary MySQL container, install WordPress from the Composer package, and
remove the container when they finish.
