<?php

declare(strict_types=1);

namespace JDZ\Search\Tests;

use JDZ\Database\Contract\DatabaseInterface;
use JDZ\Database\Query\SelectQuery;
use JDZ\Search\Exception\SearchException;
use JDZ\Search\Searcher;
use JDZ\Search\SearchType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SearcherTest extends TestCase
{
    private function searcher(array $fields = ['title']): Searcher
    {
        $dbo = $this->createStub(DatabaseInterface::class);
        $dbo->method('quote')->willReturnCallback(fn(string $text) => "'" . addslashes($text) . "'");

        return (new class extends Searcher {
            public function regex(): array
            {
                return $this->makeRegex();
            }
        })
            ->setDbo($dbo)
            ->setName('pages')
            ->setFields($fields);
    }

    public function testNullTermIsAnEmptySearch(): void
    {
        $query = new SelectQuery();

        $this->searcher()->setTerm(null)->makeQuery($query);

        $sql = $query->toString();
        $this->assertStringContainsString("'pages' AS component", $sql);
        $this->assertStringNotContainsString('LIKE', $sql);
    }

    public function testTermWithoutTypeSearchesEveryWord(): void
    {
        $query = new SelectQuery();

        $this->searcher()->setTerm('foo bar')->makeQuery($query);

        $sql = $query->toString();
        $this->assertStringContainsString("title LIKE '%foo%' AND title LIKE '%bar%'", $sql);
    }

    public static function strategyProvider(): array
    {
        return [
            'exact matches the whole phrase in any field' => [
                SearchType::Exact,
                'foo bar',
                "(title LIKE '%foo bar%' OR body LIKE '%foo bar%')",
            ],
            'exact quotes the term through the database' => [
                SearchType::Exact,
                "l'eau",
                "(title LIKE '%l\\'eau%' OR body LIKE '%l\\'eau%')",
            ],
            'contains matches any word in any field' => [
                SearchType::Contains,
                'foo bar',
                "(title LIKE '%foo%' OR title LIKE '%bar%' OR body LIKE '%foo%' OR body LIKE '%bar%')",
            ],
            'words matches every word within one field' => [
                SearchType::Words,
                'foo bar',
                "((title LIKE '%foo%' AND title LIKE '%bar%') OR (body LIKE '%foo%' AND body LIKE '%bar%'))",
            ],
        ];
    }

    #[DataProvider('strategyProvider')]
    public function testSearchStrategyBuildsTheWhereClause(SearchType $type, string $term, string $where): void
    {
        $query = new SelectQuery();

        $this->searcher(['title', 'body'])->setType($type)->setTerm($term)->makeQuery($query);

        $this->assertSame("SELECT 'pages' AS component" . PHP_EOL . 'WHERE ' . $where, (string) $query);
        $this->assertSame([], $query->getBounded());
    }

    public function testAddFieldsMergesWithoutDuplicates(): void
    {
        $query = new SelectQuery();

        $this->searcher()
            ->addFields(['body', 'title'])
            ->addFields(['summary', 'body'])
            ->addFields([])
            ->setType(SearchType::Exact)
            ->setTerm('foo')
            ->makeQuery($query);

        $this->assertSame(
            "SELECT 'pages' AS component" . PHP_EOL
            . "WHERE (title LIKE '%foo%' OR body LIKE '%foo%' OR summary LIKE '%foo%')",
            (string) $query,
        );
    }

    public function testFilterOptionUsesNameAsValueAndTitleAsText(): void
    {
        $option = $this->searcher()->setTitle('Pages')->getFilterOption();

        $this->assertSame(['value' => 'pages', 'text' => 'Pages'], (array) $option);
    }

    public static function regexProvider(): array
    {
        return [
            'exact keeps the phrase' => [SearchType::Exact, 'with care', ['with care']],
            'contains splits on spaces' => [SearchType::Contains, 'with care', ['with', 'care']],
            'words splits on spaces' => [SearchType::Words, 'with care', ['with', 'care']],
            'no term, no pattern' => [SearchType::Exact, '', []],
        ];
    }

    #[DataProvider('regexProvider')]
    public function testMakeRegex(SearchType $type, string $term, array $expected): void
    {
        $this->assertSame($expected, $this->searcher()->setType($type)->setTerm($term)->regex());
    }

    public static function rowProvider(): array
    {
        return [
            'missing columns get defaults' => [
                ['content' => '<p>No match.</p>'],
                ['content' => '<p>No match.</p>', 'group' => '', 'url' => '', 'hasher' => '', 'json' => false],
            ],
            'set columns are kept, json 1 is true' => [
                ['content' => '<p>x</p>', 'group' => 'Blog', 'url' => '/blog/x', 'hasher' => 'abc', 'json' => '1'],
                ['content' => '<p>x</p>', 'group' => 'Blog', 'url' => '/blog/x', 'hasher' => 'abc', 'json' => true],
            ],
            'json 0 is false' => [
                ['content' => '<p>x</p>', 'json' => '0'],
                ['content' => '<p>x</p>', 'json' => false, 'group' => '', 'url' => '', 'hasher' => ''],
            ],
            'json other than 1 is false' => [
                ['content' => '<p>x</p>', 'json' => 2],
                ['content' => '<p>x</p>', 'json' => false, 'group' => '', 'url' => '', 'hasher' => ''],
            ],
            'null columns count as missing' => [
                ['content' => '<p>x</p>', 'group' => null, 'url' => null, 'hasher' => null, 'json' => null],
                ['content' => '<p>x</p>', 'group' => '', 'url' => '', 'hasher' => '', 'json' => false],
            ],
        ];
    }

    #[DataProvider('rowProvider')]
    public function testParseResultsNormalisesRows(array $row, array $expected): void
    {
        $rows = [(object) $row];

        $this->searcher()->setTerm('zz')->parseResults($rows);

        $this->assertSame($expected, (array) $rows[0]);
    }

    public function testParseResultsExcerptsEachRowAroundTheTerm(): void
    {
        $rows = [
            (object) ['content' => '<p>w1 w2 w3 w4 w5 w6 w7 w8 w9 w10 w11 w12 w13 w14 w15 w16 with care, always.</p>'],
            (object) ['content' => '<p>Alpha.</p><p>Beta.</p>'],
        ];

        $this->searcher()->setType(SearchType::Exact)->setTerm('with care')->parseResults($rows);

        $this->assertSame(
            '<p>&hellip; w3 w4 w5 w6 w7 w8 w9 w10 w11 w12 w13 w14 w15 w16 <strong>with care</strong>, always.</p>',
            $rows[0]->content,
        );
        $this->assertSame('<p>Alpha. [...] Beta.</p>', $rows[1]->content);
    }

    // --- 1.0.4 ---

    public static function wildcards(): array
    {
        return [
            'percent' => ['50%', "(title LIKE '%50\\\\%%' ESCAPE '\\\\')"],
            'underscore' => ['a_b', "(title LIKE '%a\\\\_b%' ESCAPE '\\\\')"],
            'no wildcard, no ESCAPE clause' => ['plain', "(title LIKE '%plain%')"],
        ];
    }

    /** 50% used to be the LIKE wildcard: it matched "50 euros", "5000"... */
    #[DataProvider('wildcards')]
    public function testLikeWildcardsInATermAreEscaped(string $term, string $where): void
    {
        $query = new SelectQuery();

        $this->searcher()->setType(SearchType::Exact)->setTerm($term)->makeQuery($query);

        $this->assertStringEndsWith('WHERE ' . $where, (string) $query);
    }

    public function testWildcardsAreEscapedInEveryWordOfAWordsSearch(): void
    {
        $query = new SelectQuery();

        $this->searcher()->setTerm('100% sure')->makeQuery($query);

        $this->assertStringEndsWith("WHERE ((title LIKE '%100\\\\%%' ESCAPE '\\\\' AND title LIKE '%sure%'))", (string) $query);
    }

    /** no field gave WHERE (): a syntax error from the database */
    public function testSearchingWithoutAFieldThrows(): void
    {
        $this->expectException(SearchException::class);
        $this->expectExceptionMessage('No field to search in: pages');

        $this->searcher([])->setTerm('x')->makeQuery(new SelectQuery());
    }

    public function testAnEmptyTermWithoutAFieldIsStillAnEmptySearch(): void
    {
        $query = new SelectQuery();

        $this->searcher([])->setTerm('')->makeQuery($query);

        $this->assertStringNotContainsString('WHERE', (string) $query);
    }

    /** the invalid flag was set when the content was empty, which an excerpt never is */
    public function testARowIsInvalidWhenNoUsableTermRemains(): void
    {
        $rows = [(object) ['content' => '<p>Alpha.</p>']];

        $this->searcher()->setTerm("\xC3")->parseResults($rows);

        $this->assertTrue($rows[0]->invalid);
        $this->assertSame('<p>Alpha.</p>', $rows[0]->content);
    }

    public function testARowWithAUsableTermIsNotFlagged(): void
    {
        $rows = [(object) ['content' => '<p>Alpha.</p>']];

        $this->searcher()->setTerm('zz')->parseResults($rows);

        $this->assertObjectNotHasProperty('invalid', $rows[0]);
    }

    public function testTheTermZeroIsSearched(): void
    {
        $query = new SelectQuery();
        $searcher = $this->searcher()->setType(SearchType::Exact)->setTerm('0');

        $searcher->makeQuery($query);

        $this->assertSame("SELECT 'pages' AS component" . PHP_EOL . "WHERE (title LIKE '%0%')", (string) $query);
        $this->assertSame(['0'], $searcher->regex());
    }

    public static function spacingProvider(): array
    {
        return [
            'contains, trailing space' => [SearchType::Contains, 'foo ', "(title LIKE '%foo%')", ['foo']],
            'contains, double space' => [SearchType::Contains, 'foo  bar', "(title LIKE '%foo%' OR title LIKE '%bar%')", ['foo', 'bar']],
            'words, leading space' => [SearchType::Words, ' foo bar', "((title LIKE '%foo%' AND title LIKE '%bar%'))", ['foo', 'bar']],
            // 1.1.0: only the space separated words
            'words, a tab' => [SearchType::Words, "foo\tbar", "((title LIKE '%foo%' AND title LIKE '%bar%'))", ['foo', 'bar']],
            'words, a trailing newline' => [SearchType::Words, "foo\n", "((title LIKE '%foo%'))", ['foo']],
            'contains, a non-breaking space' => [SearchType::Contains, "foo\u{00A0}bar", "(title LIKE '%foo%' OR title LIKE '%bar%')", ['foo', 'bar']],
            'words, a word that is not valid UTF-8 is kept' => [SearchType::Words, "caf\xe9 bar", "((title LIKE '%caf\xe9%' AND title LIKE '%bar%'))", ["caf\xe9", 'bar']],
        ];
    }

    /**
     * An empty word used to become LIKE '%%', which in contains mode (OR) matches
     * every row.
     */
    #[DataProvider('spacingProvider')]
    public function testEmptyWordsAreSkipped(SearchType $type, string $term, string $where, array $regex): void
    {
        $query = new SelectQuery();
        $searcher = $this->searcher()->setType($type)->setTerm($term);

        $searcher->makeQuery($query);

        $this->assertSame("SELECT 'pages' AS component" . PHP_EOL . 'WHERE ' . $where, (string) $query);
        $this->assertSame($regex, $searcher->regex());
    }

    public static function blankTermProvider(): array
    {
        return [
            'exact' => [SearchType::Exact],
            'contains' => [SearchType::Contains],
            'words' => [SearchType::Words],
        ];
    }

    #[DataProvider('blankTermProvider')]
    public function testAWhitespaceTermIsAnEmptySearch(SearchType $type): void
    {
        $query = new SelectQuery();
        $searcher = $this->searcher()->setType($type)->setTerm('   ');

        $searcher->makeQuery($query);

        $this->assertSame("SELECT 'pages' AS component", (string) $query);
        $this->assertSame([], $searcher->regex());
    }

    // --- 1.1.0 ---

    /** a NULL content column (or none) was a TypeError in Isolator::setContent() */
    public static function noContentProvider(): array
    {
        return [
            'null' => [['content' => null]],
            'missing' => [[]],
        ];
    }

    #[DataProvider('noContentProvider')]
    public function testARowWithoutContentGetsAnEmptyExcerpt(array $row): void
    {
        $rows = [(object) $row];

        $this->searcher()->setTerm('zz')->parseResults($rows);

        $this->assertSame('<p></p>', $rows[0]->content);
    }

    /** it was an Error (typed property accessed before initialization) */
    public function testMakeQueryWithoutADatabaseThrowsASearchException(): void
    {
        $searcher = new class extends Searcher {};

        $this->expectException(SearchException::class);
        $searcher->setName('pages')->setFields(['title'])->setTerm('x')->makeQuery(new SelectQuery());
    }

    /** trim() strips a form feed on PHP 8.6 only: the same on every version */
    public function testAFormFeedTermIsAnEmptySearchOnEveryPhpVersion(): void
    {
        $query = new SelectQuery();
        $searcher = $this->searcher()->setTerm("\f");

        $searcher->makeQuery($query);

        $this->assertSame("SELECT 'pages' AS component", (string) $query);
        $this->assertSame([], $searcher->regex());
    }

    // --- 2.0.0 ---

    public static function inputs(): array
    {
        return [
            'exact' => ['exact', SearchType::Exact],
            'contains' => ['contains', SearchType::Contains],
            'words' => ['words', SearchType::Words],
            'unknown' => ['fuzzy', SearchType::Words],
            'another case' => ['Exact', SearchType::Words],
            'empty' => ['', SearchType::Words],
            'null' => [null, SearchType::Words],
        ];
    }

    #[DataProvider('inputs')]
    public function testTheTypeOfAFormFallsBackToWords(?string $value, SearchType $expected): void
    {
        $this->assertSame($expected, SearchType::fromInput($value));
    }

    /** it added them to the current ones */
    public function testSetFieldsReplacesTheFields(): void
    {
        $query = new SelectQuery();

        $this->searcher()->setFields(['body', 'summary', 'body'])->setType(SearchType::Exact)->setTerm('foo')->makeQuery($query);

        $this->assertStringEndsWith("WHERE (body LIKE '%foo%' OR summary LIKE '%foo%')", (string) $query);
    }

    /**
     * A term of non-breaking spaces is not blank for trim() but has no word: it
     * gave WHERE (), which the database refuses.
     */
    #[DataProvider('blankTermProvider')]
    public function testATermOfUnicodeWhiteSpaceIsAnEmptySearch(SearchType $type): void
    {
        $query = new SelectQuery();
        $rows = [(object) ['content' => '<p>Alpha.</p>']];
        $searcher = $this->searcher()->setType($type)->setTerm("\u{00A0}\u{202F} ");

        $searcher->makeQuery($query);
        $searcher->parseResults($rows);

        $this->assertSame("SELECT 'pages' AS component", (string) $query);
        $this->assertTrue($rows[0]->invalid);
    }

    /** the 14 words around a match make a beginning of 28 words */
    public function testARowFoundThroughAnotherColumnGetsTheStartOfItsContent(): void
    {
        $words = array_map(fn(int $i) => 'w' . $i, range(1, 40));
        $rows = [(object) ['content' => '<p>' . implode(' ', $words) . '</p>']];

        $this->searcher()->setTerm('zz')->parseResults($rows);

        $this->assertSame('<p>' . implode(' ', array_slice($words, 0, 28)) . ' &hellip;</p>', $rows[0]->content);
    }
}
