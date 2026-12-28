<?php

declare(strict_types=1);

namespace JDZ\Search\Tests;

use JDZ\Search\Isolator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class IsolatorTest extends TestCase
{
    private function excerpt(array $terms, string $html, int $numWordsAround = 10): string
    {
        return (new Isolator())
            ->setNumWordsAround($numWordsAround)
            ->setTerms(...$terms)
            ->setContent($html)
            ->highlight()
            ->getContent();
    }

    public function testRegexCharactersAreMatchedLiterally(): void
    {
        $output = $this->excerpt(['c++'], '<p>We teach c++ daily.</p>');

        $this->assertStringContainsString('<strong>c++</strong>', $output);
    }

    public function testDelimiterInTermIsEscaped(): void
    {
        $output = $this->excerpt(['a/b'], '<p>We run a/b tests.</p>');

        $this->assertStringContainsString('<strong>a/b</strong>', $output);
    }

    public function testUnbalancedParenthesisInTerm(): void
    {
        $output = $this->excerpt(['(with'], '<p>Handled (with care).</p>');

        $this->assertStringContainsString('<strong>(with</strong>', $output);
    }

    public function testEmptyTermsAreIgnored(): void
    {
        $output = $this->excerpt(['', 'care'], '<p>Handled with care.</p>');

        $this->assertStringContainsString('<strong>care</strong>', $output);
        $this->assertStringNotContainsString('<strong></strong>', $output);
    }

    public function testFirstWordOfParagraphIsKept(): void
    {
        $output = $this->excerpt(['c++'], '<p>We teach c++ daily.</p>');

        $this->assertStringStartsWith('<p>We teach <strong>c++</strong>', $output);
    }

    public function testExcerptStartsAtSentenceBoundary(): void
    {
        $html = '<p>one two three four five six seven eight nine ten. alpha beta gamma delta epsilon zeta eta theta target</p>';

        $output = $this->excerpt(['target'], $html);

        $this->assertStringContainsString('&hellip; alpha beta gamma delta epsilon zeta eta theta <strong>target</strong>', $output);
        $this->assertStringNotContainsString('ten.', $output);
    }

    public function testNoMatchReturnsParagraphs(): void
    {
        $output = $this->excerpt(['missing'], '<p>First.</p><p>Second.</p>');

        $this->assertSame('<p>First. [...] Second.</p>', $output);
    }

    public function testSetContentStripsInlineMarkupAndAttributes(): void
    {
        $html = '<p class="lead" style="color:red">c' . "\u{0153}" . 'ur&nbsp;&nbsp;<span>de</span> <a href="/x">lion</a></p>  ';

        $this->assertSame('<p>c&oelig;ur de lion</p>', (new Isolator())->setContent($html)->getContent());
    }

    public function testEveryBlockElementIsAParagraph(): void
    {
        $html = '<h1>H1</h1><h2>H2</h2><h3>H3</h3><h4>H4</h4><h5>H5</h5><h6>H6</h6>'
            . '<ul><li>one</li><li>two</li></ul><ol><li>three</li></ol>'
            . '<div>four</div><blockquote>five</blockquote><figure>six<figcaption>seven</figcaption></figure>';

        $this->assertSame(
            '<p>H1 [...] H2 [...] H3 [...] H4 [...] H5 [...] H6 [...] one [...] two [...] three [...] four [...] five [...] six [...] seven</p>',
            $this->excerpt(['missing'], $html),
        );
    }

    public function testOnlyMatchingParagraphsAreKept(): void
    {
        $output = $this->excerpt(['care'], '<p>First care here.</p><p>Nothing.</p><ul><li>Second care there.</li></ul>');

        $this->assertSame('<p>First <strong>care</strong> here. Second <strong>care</strong> there.</p>', $output);
    }

    public function testEachTermCanMatchItsOwnParagraph(): void
    {
        $output = $this->excerpt(['foo', 'bar'], '<p>has foo</p><p>has bar</p><p>none</p>');

        $this->assertSame('<p>has <strong>foo</strong> has <strong>bar</strong></p>', $output);
    }

    public function testAdjacentEllipsesAreMerged(): void
    {
        $output = $this->excerpt(['x'], '<p>a b c d e f g h i j k l x m n o p q</p><p>a b c d e f g h i j k l x</p>', 3);

        $this->assertSame('<p>&hellip; j k l <strong>x</strong> m n o &hellip; j k l <strong>x</strong></p>', $output);
    }

    public function testMatchIsCaseInsensitiveAndKeepsTheContentCase(): void
    {
        $output = $this->excerpt(['care'], '<p>Handled with CARE today.</p>');

        $this->assertSame('<p>Handled with <strong>CARE</strong> today.</p>', $output);
    }

    public static function edgeProvider(): array
    {
        return [
            'term opens the paragraph' => ['<p>care is all</p>', '<p><strong>care</strong> is all</p>'],
            'term closes the paragraph' => ['<p>all is care</p>', '<p>all is <strong>care</strong></p>'],
            'plain text without markup' => ['plain text with care', '<p>plain text with <strong>care</strong></p>'],
        ];
    }

    #[DataProvider('edgeProvider')]
    public function testEllipsisOnlyMarksCutText(string $html, string $expected): void
    {
        $this->assertSame($expected, $this->excerpt(['care'], $html));
    }

    public static function windowProvider(): array
    {
        return [
            'five words' => [5, '<p>&hellip; w8 w9 w10 w11 w12 <strong>target</strong> end</p>'],
            'ten words by default' => [null, '<p>&hellip; w3 w4 w5 w6 w7 w8 w9 w10 w11 w12 <strong>target</strong> end</p>'],
        ];
    }

    #[DataProvider('windowProvider')]
    public function testExcerptKeepsNumWordsAroundBeforeTheMatch(?int $numWordsAround, string $expected): void
    {
        $isolator = new Isolator();
        if (null !== $numWordsAround) {
            $isolator->setNumWordsAround($numWordsAround);
        }

        $output = $isolator
            ->setTerms('target')
            ->setContent('<p>w1 w2 w3 w4 w5 w6 w7 w8 w9 w10 w11 w12 target end</p>')
            ->highlight()
            ->getContent();

        $this->assertSame($expected, $output);
    }

    public static function escapingProvider(): array
    {
        return [
            'markup in a matching paragraph' => [
                ['care'],
                '<p>x &lt;img src=x onerror=alert(1)&gt; with care</p>',
                '<p>x &lt;img src=x onerror=alert(1)&gt; with <strong>care</strong></p>',
            ],
            'markup in the matched term' => [
                ['<b>'],
                '<p>type &lt;b&gt; here</p>',
                '<p>type <strong>&lt;b&gt;</strong> here</p>',
            ],
            'markup when nothing matches' => [
                ['zzz'],
                '<p>a &lt;script&gt;alert(1)&lt;/script&gt; b</p>',
                '<p>a &lt;script&gt;alert(1)&lt;/script&gt; b</p>',
            ],
            'an ampersand' => [
                ['care'],
                '<p>Tom &amp; Jerry care</p>',
                '<p>Tom &amp; Jerry <strong>care</strong></p>',
            ],
        ];
    }

    /**
     * The DOM decodes entities, so the text it hands back is escaped again before
     * it goes into the excerpt, which is printed raw (it carries <strong>).
     */
    #[DataProvider('escapingProvider')]
    public function testTheContentTextIsEscapedInTheExcerpt(array $terms, string $html, string $expected): void
    {
        $this->assertSame($expected, $this->excerpt($terms, $html));
    }

    public static function noTermProvider(): array
    {
        return [
            'no term' => [[]],
            'only empty terms' => [['', '']],
            'a term that is not valid UTF-8' => [["\xC3"]],
        ];
    }

    /**
     * Without a usable term the pattern used to be (.*)()(.*): every paragraph
     * matched and got an empty <strong></strong>; a broken UTF-8 term made the
     * excerpt null (TypeError).
     */
    #[DataProvider('noTermProvider')]
    public function testWithoutAUsableTermNothingIsHighlighted(array $terms): void
    {
        $this->assertSame("<p>caf\u{e9} noir [...] Beta.</p>", $this->excerpt($terms, "<p>caf\u{e9} noir</p><p>Beta.</p>"));
    }

    public function testAccentedCapitalsMatchCaseInsensitively(): void
    {
        $this->assertSame(
            "<p>un <strong>\u{e9}t\u{e9}</strong> chaud</p>",
            $this->excerpt(["\u{c9}T\u{c9}"], "<p>un \u{e9}t\u{e9} chaud</p>"),
        );
    }

    public static function midWordProvider(): array
    {
        return [
            'end of a word' => [['each'], '<p>We teach daily.</p>', '<p>We t<strong>each</strong> daily.</p>'],
            'inside a word' => [['form'], '<p>Read the information now.</p>', '<p>Read the in<strong>form</strong>ation now.</p>'],
            'whole word' => [['the'], '<p>Read the information now.</p>', '<p>Read <strong>the</strong> information now.</p>'],
        ];
    }

    /**
     * The SQL search is LIKE '%word%', so a match inside a word is common: the
     * start of the word stays glued to the highlight.
     */
    #[DataProvider('midWordProvider')]
    public function testAMatchInsideAWordStaysGluedToIt(array $terms, string $html, string $expected): void
    {
        $this->assertSame($expected, $this->excerpt($terms, $html));
    }

    // --- 1.0.4 ---

    /**
     * The pattern was a greedy (.*)(term)(.*): only the last match of a paragraph
     * was highlighted, and whatever followed it was always cut. Every match is
     * highlighted now, in a window of numWordsAround words around the first one.
     */
    public function testEveryMatchOfTheWindowIsHighlighted(): void
    {
        $this->assertSame(
            '<p><strong>care</strong> for <strong>care</strong> and <strong>care</strong></p>',
            $this->excerpt(['care'], '<p>care for care and care</p>'),
        );
    }

    public function testExcerptKeepsNumWordsAroundAfterTheMatch(): void
    {
        $this->assertSame(
            '<p>start <strong>target</strong> w1 w2 w3 w4 w5 &hellip;</p>',
            $this->excerpt(['target'], '<p>start target w1 w2 w3 w4 w5 w6 w7 w8 w9 w10 w11 w12</p>', 5),
        );
    }

    public function testTheWindowIsAroundTheFirstMatch(): void
    {
        $this->assertSame(
            '<p>a <strong>x</strong> b c <strong>x</strong> d &hellip;</p>',
            $this->excerpt(['x'], '<p>a x b c x d e f g x h</p>', 4),
        );
    }

    /** the content's curly apostrophe used to be "replaced" by itself: l'eau never matched l’eau */
    public function testACurlyApostropheInTheContentMatchesAStraightOne(): void
    {
        $this->assertSame(
            "<p>vive <strong>l'eau</strong> fra\u{ee}che</p>",
            $this->excerpt(["l'eau"], "<p>vive l\u{2019}eau fra\u{ee}che</p>"),
        );
    }

    public static function termSets(): array
    {
        return [
            'a term' => [['care'], true],
            'no term' => [[], false],
            'only unusable terms' => [['', "\xC3"], false],
        ];
    }

    #[DataProvider('termSets')]
    public function testHasTermsSaysWhetherAUsableTermRemains(array $terms, bool $expected): void
    {
        $this->assertSame($expected, (new Isolator())->setTerms(...$terms)->hasTerms());
    }

    // --- 1.1.0 ---

    /** mb_ereg_replace() (deprecated on PHP 8.6) gave null on invalid UTF-8: the excerpt was empty */
    public function testContentThatIsNotValidUtf8KeepsAReadableExcerpt(): void
    {
        $this->assertSame('<p>caf? <strong>cr</strong>?me</p>', $this->excerpt(['cr'], "<p>caf\xe9  cr\xe8me</p>"));
    }

    /** \s is Unicode white space, as it was with mb_ereg_replace() */
    public function testUnicodeWhiteSpaceRunsCollapse(): void
    {
        $this->assertSame(
            '<p>un mot ; <strong>fin</strong></p>',
            $this->excerpt(['fin'], "<p>un\u{202F} mot\u{00A0} ; fin</p>"),
        );
    }

    /** trim() strips a form feed on PHP 8.6 only: the same on every version */
    public function testAFormFeedParagraphIsSkippedOnEveryPhpVersion(): void
    {
        $this->assertSame('<p>Beta.</p>', $this->excerpt([], "<p>\f</p><p>Beta.</p>"));
    }

    /** libxml_use_internal_errors(true) stayed on for the whole process, its errors piled up */
    public function testHighlightRestoresTheLibxmlErrorMode(): void
    {
        $previous = libxml_use_internal_errors(false);

        try {
            $this->excerpt(['x'], '<p>x <unknown-tag>y</unknown-tag></p>');

            $this->assertFalse(libxml_use_internal_errors(false));
            $this->assertSame([], libxml_get_errors());
        } finally {
            libxml_use_internal_errors($previous);
        }
    }

    // --- 2.0.0 ---

    public static function beginningProvider(): array
    {
        return [
            'cut inside a paragraph' => ['<p>a b c d e f g h</p>', '<p>a b c d &hellip;</p>'],
            'cut inside the second paragraph' => ['<p>a b c</p><p>d e f</p>', '<p>a b c [...] d &hellip;</p>'],
            'cut between two paragraphs' => ['<p>a b</p><p>c d</p><p>e f</p>', '<p>a b [...] c d &hellip;</p>'],
            'exactly the limit is not cut' => ['<p>a b</p><p>c d</p>', '<p>a b [...] c d</p>'],
            'shorter is the whole content' => ['<p>a b</p><p>c</p>', '<p>a b [...] c</p>'],
            'escaped' => ['<p>a &lt;b&gt; c d e</p>', '<p>a &lt;b&gt; c d &hellip;</p>'],
            'the white space inside the paragraph is not a word' => ["<p> a\u{00A0}b c\td </p>", "<p> a\u{00A0}b c\td </p>"],
        ];
    }

    /** without a match the excerpt was the whole content, however long */
    #[DataProvider('beginningProvider')]
    public function testWithoutAMatchTheExcerptIsTheFirstWords(string $html, string $expected): void
    {
        $this->assertSame($expected, $this->excerpt(['missing'], $html, 2));
        $this->assertSame($expected, $this->excerpt([], $html, 2));
    }

    public function testAWindowOfZeroWordsWithoutAMatchIsAnEllipsis(): void
    {
        $this->assertSame('<p>&hellip;</p>', $this->excerpt(['missing'], '<p>a b</p>', 0));
    }

    public function testSettingNoTermClearsTheTerms(): void
    {
        $isolator = (new Isolator())->setTerms('care');
        $this->assertTrue($isolator->hasTerms());
        $this->assertFalse($isolator->setTerms()->hasTerms());
    }

    public function testAnEmptyContentGivesAnEmptyExcerpt(): void
    {
        $this->assertSame('<p></p>', $this->excerpt(['care'], ''));
    }
}
