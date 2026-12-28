# Changelog

## 2.0.0 — 2026-12-28

Requires PHP 8.5 (tested on 8.5 and 8.6) and `jdz/database ^3.0`. Read [UPGRADE.md](UPGRADE.md) before moving from 1.x. The SQL of a search and the excerpt of a row that matches do not change.

- **A row whose content does not match gets the first `numWordsAround × 2` words of it** (28 for a searcher), not the whole content. It is a row found through another column, or by an accent-insensitive collation.
- A term made only of non-breaking spaces is an empty search: it built `WHERE ()`, which the database refuses.
- `setType()` takes a `SearchType` (`Exact`, `Contains`, `Words`); `SearchType::fromInput()` reads the value of a form.
- `setFields()` replaces the fields, the new `addFields()` adds to them.
- `parseResults()` takes the rows by value: they are objects, still changed in place.
- `Isolator::setTerms(string ...$terms)` replaces `setRegexFromSearchArray()`.
- `Pagination::getNav()` returns a `PaginationNav` of `PaginationLink`, or `null`. The unused `ALL` and `VIEW_ALL` texts are gone.
- `SearchRepository::save()` returns nothing and lets a database error through (it returned `false`). It updates the row, or inserts it when there is none; two visitors who search the same new term at once are both counted. A term is scrubbed and cut to 255 characters, and a missing setting throws `SearchException`.
- `data/sql/search.mysql.sql`: `hits` is an `INT UNSIGNED` (a `SMALLINT` stops at 65,535), and the index that doubled the primary key is gone.
- Every file declares `strict_types`. `Isolator`, `Pagination` and `SearchRepository` are `final`.

## 1.1.0 — 2026-12-20

PHP 8.2 to 8.6 compatibility; still `php >=8.2`. Read [UPGRADE.md](UPGRADE.md) for what 2.0.0 changes.

- The excerpt uses `preg_replace()` instead of `mb_ereg_replace()`, deprecated on PHP 8.6. The output is the same: `\s` still matches Unicode white space (U+00A0, U+202F…), thanks to the `u` flag.
- Content that is not valid UTF-8 (a Latin-1 column, a cut multi-byte sequence) gets a readable excerpt: each bad byte becomes `?` (`mb_scrub()`). The excerpt was empty, with a deprecation, and the `mb_convert_encoding(…, 'auto')` meant to rescue it turned `é` into `?` anyway.
- `parseResults()` takes a row whose `content` is `NULL` or missing as an empty content (it was a `TypeError`).
- `Isolator::highlight()` restores libxml's error mode and clears the errors it collected (it left `libxml_use_internal_errors(true)` on for the whole process, and the errors piled up row after row).
- A blank term or text node is the same on every PHP version: `trim()` is given the form feed explicitly (PHP 8.6 added it to the default list).
- `makeQuery()` without `setDbo()` throws `SearchException` (it was an `Error`).
- The words of a term are split on any white space: `"foo\tbar"`, a trailing newline or a non-breaking space between two words gave a single LIKE term.
- `SearchRepository::save()` counts the hits of a component named `''` or `'0'` (the lookup read the component itself, so such a row looked missing: the INSERT hit the primary key and `save()` returned `false`).
- composer.json: `ext-dom`, `ext-libxml`, `ext-mbstring` (used, not declared); keywords. PHPUnit fails on a deprecation.
- Docblocks on the public API. README: `invalid` means no usable term, the no-match excerpt is the whole content, `$fields` go into the SQL as given, `getNav()` details, `SearchException`, `save()` swallows database errors; the changelog moved to this file.

## 1.0.4 — 2026-10-11

- The LIKE wildcards of a term are escaped (`50%` matched "50 euros" and "5000"; `ESCAPE` clause added when one was escaped); a search without a field throws `SearchException` (it built `WHERE ()`); `Pagination` clamps a page out of range; the excerpt highlights every match in a window of words around the first one and keeps the words after it (a greedy pattern kept the last match only and always cut what followed); a row is `invalid` when no usable term remains (the flag was unreachable); a curly apostrophe in the content matches the straight one of the term (the replace was a no-op). `Isolator::hasTerms()`.

## 1.0.3 — 2026-10-10

- A failed hit count update no longer inserts a duplicate term.

## 1.0.2 — 2026-10-04

- `setTerm(null)` is an empty term, not a `TypeError`.

## 1.0.1 — 2026-10-03

- Tests.

## 1.0.0 — 2026-07-06

- First release.
