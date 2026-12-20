# Upgrade Guide

## From 1.x to 2.0.0

2.0.0 requires **PHP 8.5**. Until you move, stay on `^1.1`: 1.1.0 runs on PHP 8.2 to 8.6 without a deprecation and keeps receiving fixes on the `1.1` branch.

### Requirements

- PHP 8.5 or later.
- jdz/database 3.0.
- PHPUnit 13 for the package's own tests.

### Changed

- **The no-match excerpt is cut.** When no paragraph of a row matches (a row found through another column, or an accent-insensitive SQL match such as `école` for `ecole`), 1.x returns the whole content; 2.0.0 returns its first `numWordsAround × 2` words.
- `Searcher::parseResults(array $rows): void` loses the reference: the rows are objects and are still changed in place.
- `setType()` takes an enum of the three strategies (exact, contains, words) instead of a free string.
- `setFields()` replaces the fields (1.x merges them with the current ones); `addFields()` merges.
- `SearchRepository::save()` returns nothing and lets a database error through (1.x returns `false` and swallows it); the hit count is one `INSERT … ON DUPLICATE KEY UPDATE`.
- `Pagination::getNav()` returns a typed value object, or `null` when there is nothing to show (1.x: a `\stdClass` tree or `false`).
- `Isolator::setRegexFromSearchArray(array $terms)` becomes `setTerms(string ...$terms)`.
- Every file declares `strict_types=1`: a `content` column that is a number must be cast by the query (`CAST(x AS CHAR)`), and terms passed to the `Isolator` must be strings.
