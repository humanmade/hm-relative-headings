<?php
/**
 * Tests for anchor_headings(), a pure function with no WordPress dependency.
 *
 * @package hm-relative-headings
 */

namespace HM\Relative_Headings\Tests\Unit;

use PHPUnit\Framework\TestCase;

use function HM\Relative_Headings\anchor_headings;

class AnchorHeadingsTest extends TestCase {
	public function testAnchorsHighestHeadingToTop(): void {
		// A body starting at h2, fitted beneath an h2 title (top = h3).
		$this->assertSame( '<h3>A</h3>', anchor_headings( '<h2>A</h2>', 3 ) );
	}

	public function testShiftsShallowerBodiesDown(): void {
		$this->assertSame( '<h3>A</h3>', anchor_headings( '<h1>A</h1>', 3 ) );
	}

	public function testShiftsDeeperBodiesUp(): void {
		// Everything is too deep, so the highest heading moves up to the top.
		$this->assertSame( '<h3>A</h3>', anchor_headings( '<h4>A</h4>', 3 ) );
	}

	public function testKeepsLevelsRelative(): void {
		$html = '<h2>A</h2><h3>B</h3>';

		$this->assertSame( '<h3>A</h3><h4>B</h4>', anchor_headings( $html, 3 ) );
	}

	public function testClampsAtHSix(): void {
		// Highest is h2 (shift +1), so the h6 would become h7 and clamps.
		$this->assertSame( '<h3>A</h3><h6>B</h6>', anchor_headings( '<h2>A</h2><h6>B</h6>', 3 ) );
	}

	public function testClampsAtHOne(): void {
		// A top below 1 would make h0, so the highest heading clamps to h1.
		$this->assertSame( '<h1>A</h1>', anchor_headings( '<h2>A</h2>', 0 ) );
	}

	public function testNoOpWhenHighestAlreadyAtTop(): void {
		$html = '<h3>A</h3><h4>B</h4>';

		$this->assertSame( $html, anchor_headings( $html, 3 ) );
	}

	public function testPreservesAttributes(): void {
		$this->assertSame(
			'<h3 id="x" class="y">A</h3>',
			anchor_headings( '<h2 id="x" class="y">A</h2>', 3 )
		);
	}

	public function testClosingTagsShiftLikeOpeningTags(): void {
		$this->assertSame(
			'<h4>A</h4><h5>B</h5><h4>C</h4>',
			anchor_headings( '<h1>A</h1><h2>B</h2><h1>C</h1>', 4 )
		);
	}

	public function testLeavesNonHeadingMarkupUntouched(): void {
		$html = '<p>Hello</p><div>world</div><header><hr></header>';

		$this->assertSame( $html, anchor_headings( $html, 3 ) );
	}

	public function testLeavesEscapedHeadingTextUntouched(): void {
		$html = '<p>Use &lt;h1&gt; for the title.</p>';

		$this->assertSame( $html, anchor_headings( $html, 3 ) );
	}

	/**
	 * Each lookalike holds a heading tag that would set the shift to h1 and be rewritten if it counted.
	 *
	 * The real h2 beside it proves the lookalike was ignored, because the real heading moves to h3 only.
	 *
	 * @dataProvider lookalikes
	 */
	public function testLookalikesAreIgnoredAndKeptByteForByte( string $lookalike ): void {
		$this->assertSame(
			$lookalike . '<h3>Real</h3>',
			anchor_headings( $lookalike . '<h2>Real</h2>', 3 )
		);
		$this->assertSame(
			'<h3>Real</h3>' . $lookalike,
			anchor_headings( '<h2>Real</h2>' . $lookalike, 3 )
		);
	}

	public function lookalikes() : array {
		return [
			'comment'                => [ '<!-- <h1>Draft</h1> -->' ],
			'multi-line comment'     => [ "<!--\n<h1>Draft</h1>\n-->" ],
			'script'                 => [ '<script>var s = "<h1>Draft</h1>";</script>' ],
			'script with attributes' => [ '<SCRIPT type="text/html"><h1>Draft</h1></SCRIPT>' ],
			'style'                  => [ '<style>/* <h1>Draft</h1> */</style>' ],
			'textarea'               => [ '<textarea><h1>Draft</h1></textarea>' ],
			'pre'                    => [ '<pre class="code"><h1>Draft</h1></pre>' ],
			'pre uppercase'          => [ '<PRE><H1>Draft</H1></PRE>' ],
			'custom element'         => [ '<h1-card>Draft</h1-card>' ],
		];
	}

	public function testReturnsEmptyStringUnchanged(): void {
		$this->assertSame( '', anchor_headings( '', 3 ) );
	}

	public function testGranolaNoteMovesBelowTheTitle(): void {
		$html = '<h1>Weekly sync</h1><p>Notes</p><h2>Actions</h2><ul><li>Ship it</li></ul>';

		$this->assertSame(
			'<h3>Weekly sync</h3><p>Notes</p><h4>Actions</h4><ul><li>Ship it</li></ul>',
			anchor_headings( $html, 3 )
		);
	}
}
