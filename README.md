# JDZ Search

Site search library with text isolation and highlighting.

## Installation

```bash
composer require jdz/search
```

## Requirements

- PHP 8.2 or higher (tested on 8.2 to 8.6), with `ext-dom`, `ext-libxml` and `ext-mbstring`
- jdz/database ^2.1 (queries are built with its `SelectQuery` and run through its `DatabaseInterface`)

## Components

Namespace `JDZ\Search\`.

- **Searcher** — Abstract base class for building component-specific searchers
- **Contract\SearcherInterface** — Contract for searcher implementations
- **Repository\SearchRepository** — Logs search terms and tracks hit counts
- **Isolator** — Extracts and highlights matching text from HTML content
- **Pagination** — Calculates page navigation for search results
- **Exception\SearchException** — Thrown by `makeQuery()` without a database, or without a field to search in

## Usage

Create a concrete searcher by extending `JDZ\Search\Searcher`:

```php
use JDZ\Search\Searcher;
use JDZ\Database\Query\SelectQuery;

class BlogSearcher extends Searcher
{
    protected string $name = 'blog';
    protected array $fields = ['blog.title', 'blog.content'];

    public function makeQuery(SelectQuery $query): void
    {
        $query
            ->select('DISTINCT(blog.id), blog.title, blog.content')
            ->from('#__blog AS blog')
            ->where('blog.published IS NOT NULL');

        parent::makeQuery($query);
    }
}
```

Run it:

```php
$searcher = (new BlogSearcher())
    ->setDbo($dbo)          // a JDZ\Database\Contract\DatabaseInterface
    ->setTitle('Blog')
    ->setType('words')      // 'exact' | 'contains' | anything else = every word in the same field
    ->setTerm('slim twig');

$query = new SelectQuery();
$searcher->makeQuery($query);   // adds "'blog' AS component" and the LIKE conditions on $fields

$dbo->setQuery($query);
$rows = $dbo->loadObjectList();
$searcher->parseResults($rows); // $row->content becomes a highlighted excerpt
```

`parseResults()` also defaults `group`, `url`, `hasher` and `json` on every row, and flags `invalid` when no usable term remains (a blank term, or one that is not valid UTF-8). A `NULL` content is an empty one.

The field names of `$fields` go into the SQL as given (the terms are quoted and their LIKE wildcards escaped): give developer constants, never user input. `getFilterOption()` returns `{value: name, text: title}` for a component filter.

### Isolator

```php
$excerpt = (new JDZ\Search\Isolator())
    ->setNumWordsAround(14)
    ->setRegexFromSearchArray(['slim', 'twig'])
    ->setContent($html)
    ->highlight()
    ->getContent();   // '<p>&hellip; words around <strong>slim</strong> &hellip;</p>'
```

`hasTerms()` tells whether a usable term remains. When no paragraph matches, the "excerpt" is the whole content, its paragraphs joined by ` [...] `: that happens for a row found through another column, and for an accent-insensitive SQL match (`LIKE '%ecole%'` finds `école` under a `_ci` collation, the highlight does not). Content that is not valid UTF-8 is scrubbed first (each bad byte becomes `?`).

### Pagination

`(new JDZ\Search\Pagination())->setPage(2)->setLimit(30)->setTotal(240)->getNav()` returns an object with `list` (page links, `current` on the active one, `span` for gaps) and `start` / `previous` / `next` / `end` links (`disabled` at the bounds), or `false` when there is a single page or no result. `list` is keyed by page number and shows a window of 6 pages around the current one; a `span` entry at first − 1 / last + 1 marks the pages left out. Labels come from `setI18n(['START' => '…', 'END' => '…', 'PREVIOUS' => '…', 'NEXT' => '…'])` (`ALL` and `VIEW_ALL` are not used).

### SearchRepository

`(new JDZ\Search\Repository\SearchRepository())->setDbo($dbo)->setComponent('blog')->setTerm('slim twig')->save()` logs the term in `#__search`, incrementing `hits` when it is already there. It returns `false` when the database refused (a missing table, a term over 255 characters in strict mode), without saying why. The table definition is in `data/sql/search.mysql.sql`.

## Changelog

See [CHANGELOG.md](CHANGELOG.md); [UPGRADE.md](UPGRADE.md) lists what 2.0.0 changes.

## License

MIT
