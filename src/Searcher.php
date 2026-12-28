<?php

declare(strict_types=1);

namespace JDZ\Search;

use JDZ\Database\Contract\DatabaseInterface;
use JDZ\Database\Query\SelectQuery;
use JDZ\Search\Contract\SearcherInterface;
use JDZ\Search\Exception\SearchException;

/**
 * The base of a search component: a subclass sets its name and fields and
 * adds its columns and tables in makeQuery() before calling the parent, which
 * adds the conditions on the term; parseResults() then makes the excerpts.
 *
 * @author Joffrey Demetz <joffrey.demetz@gmail.com>
 */
abstract class Searcher implements SearcherInterface
{
    protected DatabaseInterface $dbo;
    protected string $name = '';
    protected string $title = '';
    /**
     * The columns to search in, put into the SQL as given.
     *
     * @var string[]
     */
    protected array $fields = [];
    protected string $term = '';
    protected SearchType $type = SearchType::Words;

    private Isolator $isolator;

    /**
     * Each searcher has its own Isolator for the excerpts.
     */
    public function __construct()
    {
        $this->isolator = new Isolator();
    }

    /**
     * The database, used to quote the terms; required by makeQuery().
     */
    public function setDbo(DatabaseInterface $dbo): static
    {
        $this->dbo = $dbo;
        return $this;
    }

    /**
     * The component name: selected as the `component` column of every row
     * found, and the value of the filter option.
     */
    public function setName(string $name): static
    {
        $this->name = $name;
        return $this;
    }

    /**
     * The label of the component: the text of the filter option.
     */
    public function setTitle(string $title): static
    {
        $this->title = $title;
        return $this;
    }

    /**
     * The columns to search in, instead of the current ones, duplicates dropped.
     *
     * The names go into the SQL as given (only the terms are quoted and
     * LIKE-escaped): they must be developer constants, never user input.
     *
     * @param string[] $fields  column names or SQL expressions, e.g. 'blog.title'
     */
    public function setFields(array $fields): static
    {
        $this->fields = array_values(array_unique($fields));
        return $this;
    }

    /**
     * Adds columns to search in to the current ones, see setFields().
     *
     * @param string[] $fields  column names or SQL expressions, e.g. 'blog.title'
     */
    public function addFields(array $fields): static
    {
        return $this->setFields([...$this->fields, ...$fields]);
    }

    /**
     * How the term matches (every word in the same field by default). Words
     * are separated by white space. A type that comes from a form or a URL
     * goes through SearchType::fromInput().
     */
    public function setType(SearchType $type): static
    {
        $this->type = $type;
        return $this;
    }

    /**
     * The search term, as typed; null is ''. A blank term adds no condition
     * to the query and highlights nothing.
     */
    public function setTerm(?string $term): static
    {
        $this->term = $term ?? '';
        return $this;
    }

    /**
     * The component name set by setName().
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * The label set by setTitle().
     */
    public function getTitle(): string
    {
        return $this->title;
    }

    /**
     * The option of this component in a filter select.
     *
     * @return \stdClass  {value: string, text: string}: the name and the title
     */
    public function getFilterOption(): \stdClass
    {
        return (object) [
            'value' => $this->name,
            'text' => $this->title,
        ];
    }

    /**
     * Adds to a SELECT the column `'<name>' AS component` and, when the term
     * is not blank, one condition (ANDed with the query's other WHERE
     * conditions) matching the term in the fields as setType() says: LIKE
     * '%…%', the term quoted and its LIKE wildcards escaped.
     *
     * @throws SearchException without a database (setDbo()), or without a
     *   field to search in when the term is not blank
     * @throws \JDZ\Database\Exception\QueryException when the query's WHERE
     *   conditions are glued with OR
     */
    public function makeQuery(SelectQuery $query): void
    {
        if (!isset($this->dbo)) {
            throw new SearchException('No database for the searcher ' . $this->name . ': call setDbo() first');
        }

        $query
          ->select($this->dbo->quote($this->name) . ' AS component');

        if ($this->hasTerm()) {
            // no field gave WHERE (): a syntax error from the database
            if (!$this->fields) {
                throw new SearchException('No field to search in: ' . $this->name);
            }

            $or = match ($this->type) {
                SearchType::Exact => $this->exactSearch($this->term),
                SearchType::Contains => $this->containsSearch($this->term),
                SearchType::Words => $this->wordsSearch($this->term),
            };

            $query->where('(' . implode(' OR ', $or) . ')');
        }
    }

    /**
     * Prepares the rows found for display. The rows are objects, changed in
     * place; on each one:
     * - content (a string, null read as '') becomes its HTML excerpt, the
     *   matches in <strong>, 14 words around each (see Isolator::highlight());
     * - group, url and hasher are set to '' when missing;
     * - json becomes a bool: true when it holds 1 (or '1'), false when missing;
     * - invalid is set to true when the term has no usable word (blank, or not
     *   valid UTF-8), and left unset otherwise.
     *
     * @param object[] $rows  the rows of the query, e.g. from loadObjectList()
     */
    public function parseResults(array $rows): void
    {
        $this->isolator
          ->setNumWordsAround(14)
          ->setTerms(...$this->makeRegex());

        foreach ($rows as $row) {
            if (!isset($row->group)) {
                $row->group = '';
            }

            if (!isset($row->url)) {
                $row->url = '';
            }

            if (!isset($row->hasher)) {
                $row->hasher = '';
            }

            if (!isset($row->json)) {
                $row->json = false;
            } else {
                $row->json = intval($row->json) === 1;
            }

            $row->content = $this->isolator
              ->setContent((string) ($row->content ?? ''))
              ->highlight()
              ->getContent();

            // no usable term (the flag used to wait for an empty content, which an excerpt never is)
            if (!$this->isolator->hasTerms()) {
                $row->invalid = true;
            }
        }
    }

    /**
     * One LIKE per field for the whole term.
     *
     * @return list<string>  the conditions to join with OR
     */
    protected function exactSearch(string $searched): array
    {
        $or = [];

        foreach ($this->fields as $field) {
            $or[] = $this->like($field, $searched);
        }

        return $or;
    }

    /**
     * field LIKE '%word%', the LIKE wildcards of the word escaped (50% matched
     * "50 euros" and "5000"); the ESCAPE clause only when one was escaped.
     */
    protected function like(string $field, string $word): string
    {
        $escaped = addcslashes($word, '%_\\');
        $like = $field . ' LIKE ' . $this->dbo->quote('%' . $escaped . '%');

        if ($escaped !== $word) {
            $like .= ' ESCAPE ' . $this->dbo->quote('\\');
        }

        return $like;
    }

    /**
     * One LIKE per field and word: any word in any field.
     *
     * @return list<string>  the conditions to join with OR
     */
    protected function containsSearch(string $searched): array
    {
        $or = [];
        $words = $this->words($searched);

        foreach ($this->fields as $field) {
            foreach ($words as $word) {
                $or[] = $this->like($field, $word);
            }
        }

        return $or;
    }

    /**
     * Per field, the AND of one LIKE per word: every word in that same field.
     *
     * @return list<string>  the conditions to join with OR
     */
    protected function wordsSearch(string $searched): array
    {
        $or = [];
        $words = $this->words($searched);

        foreach ($this->fields as $field) {
            $and = [];
            foreach ($words as $word) {
                $and[] = $this->like($field, $word);
            }
            $or[] = '(' . implode(' AND ', $and) . ')';
        }

        return $or;
    }

    /**
     * Whether the term is more than white space (of any kind: a non-breaking
     * space alone has no word to search either).
     */
    private function hasTerm(): bool
    {
        return [] !== $this->words($this->term);
    }

    /**
     * The terms to highlight: the whole term for an exact search, its words
     * otherwise; none when the term is blank.
     *
     * @return list<string>
     */
    protected function makeRegex(): array
    {
        $words = $this->words($this->term);

        return $words && SearchType::Exact === $this->type ? [$this->term] : $words;
    }

    /**
     * The words of a term, split on any white space, without the empty ones that
     * double, leading or trailing spaces leave (LIKE '%%' matches every row).
     *
     * @return list<string>
     */
    protected function words(string $searched): array
    {
        // any white space separates words (a tab, a newline, a non-breaking space); a term
        // that is not valid UTF-8 is split on the spaces alone, as it always was
        $words = preg_split('/\s+/u', $searched) ?: explode(' ', $searched);

        return array_values(array_filter($words, fn($word) => '' !== $word));
    }
}
