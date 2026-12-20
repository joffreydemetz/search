# Changelog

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
