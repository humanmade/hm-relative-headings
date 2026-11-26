# HM Relative Headings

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

The plugin also moves headings up. If every heading in the content is too
deep, such as `<h4>` under an `<h2>` title, the highest one moves up to
`<h3>`. Levels stay between `<h1>` and `<h6>`. Content with no headings, or
with headings that are already at the right level, is not changed.

## Install

Add the plugin to your site's plugins directory and activate it. The plugin
has no settings page.

## Set the level for your theme

Block themes need no setup. The plugin reads the level of the Post Title
block that renders before the Post Content block. A title at level 2 puts the
content's highest heading at `<h3>`. A Post Title block with no level counts as
level 2, which is the block's default.

Other themes, such as classic themes, give the plugin no title level to read.
The same applies to the REST API and to a Post Title block set to "paragraph".
In those cases the plugin uses the level that the `hm_relative_headings_top_level`
filter returns. The default is 2, so the content's highest heading becomes
`<h2>`.

To set the level for a theme whose post title is an `<h2>`, return 3:

```php
add_filter( 'hm_relative_headings_top_level', function () {
	return 3;
} );
```

The filter takes one argument, the default level, and the plugin keeps the
result between 1 and 6.

## What the plugin does not change

- **Stored content.** The plugin changes only the output. The editor shows the
  headings that the author wrote, and deactivating the plugin restores the
  original levels with no data change.
- **Comments.** Comment text does not pass through the content filter that the
  plugin uses, so comments are not affected.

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
