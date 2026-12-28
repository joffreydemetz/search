# Upgrade Guide

## From 1.x to 2.0.0

2.0.0 requires **PHP 8.5**. Until you move, stay on `^1.1`: 1.1.0 runs on PHP 8.2 to 8.6 without a deprecation and keeps receiving fixes on the `1.1` branch.

### Requirements

- PHP 8.5 or later.
- jdz/database 3.0.
- PHPUnit 13 for the package's own tests.

### To change in your code

| 1.x | 2.0.0 |
|---|---|
| `setType('exact')`, `'contains'`, anything else | `setType(SearchType::Exact)`, `SearchType::Contains`, `SearchType::Words` |
| `setType($form->get('type'))` | `setType(SearchType::fromInput($form->get('type')))`: an unknown value is `Words`, as before |
| `protected string $type` in a subclass | `protected SearchType $type` |
| `setFields($more)` to add to the current fields | `addFields($more)`: `setFields()` replaces them |
| `setRegexFromSearchArray($terms)` | `setTerms(...$terms)` |
| `if (false !== $nav)` | `if (null !== $nav)` |
| `isset($link->span)`, `isset($link->current)`, `isset($link->disabled)` | `$link->span`, `$link->current`, `$link->disabled`: always there, `true` or `false` |
| `if (!$repository->save())` | `save()` returns nothing: catch `JDZ\Database\Exception\DatabaseException` where a missing table must not break the page |
| `exactSearch(&$or, $term)`, `containsSearch()`, `wordsSearch()` in a subclass | they return the list of conditions |
| a class that extends `Isolator`, `Pagination` or `SearchRepository` | they are `final`: wrap them |

`parseResults(array $rows)` loses the reference. The call does not change; a class that implements `SearcherInterface` itself must follow, and add `addFields()`.

### What changes on the page

- **The no-match excerpt is cut.** When no paragraph of a row matches (a row found through another column, or an accent-insensitive SQL match such as `école` for `ecole`), 1.x returns the whole content; 2.0.0 returns its first `numWordsAround × 2` words, and `&hellip;`.

### Strict types

Every file declares `strict_types=1`: the terms passed to the `Isolator` must be strings. A `content` column that holds a number is still read.

### The table

An existing `#__search` table works as it is. Two improvements of `data/sql/search.mysql.sql` can be applied to it:

```sql
ALTER TABLE `#__search` MODIFY `hits` INT UNSIGNED NOT NULL DEFAULT 1, DROP KEY `component`;
```
