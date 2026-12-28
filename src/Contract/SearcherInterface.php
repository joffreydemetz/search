<?php

declare(strict_types=1);

namespace JDZ\Search\Contract;

use JDZ\Database\Contract\DatabaseInterface;
use JDZ\Database\Query\SelectQuery;
use JDZ\Search\SearchType;

/**
 * A component of the site search: adds its conditions to the search query,
 * then turns the rows found into highlighted excerpts.
 *
 * @author Joffrey Demetz <joffrey.demetz@gmail.com>
 */
interface SearcherInterface
{
    /**
     * The database, used to quote the terms; required by makeQuery().
     */
    public function setDbo(DatabaseInterface $dbo): static;
    /**
     * The component name: the `component` column of the rows found and the
     * value of the filter option.
     */
    public function setName(string $name): static;
    /**
     * The label of the component: the text of the filter option.
     */
    public function setTitle(string $title): static;
    /**
     * The columns to search in, instead of the current ones. They go into the
     * SQL as given: developer constants, never user input.
     *
     * @param string[] $fields  column names or SQL expressions, e.g. 'blog.title'
     */
    public function setFields(array $fields): static;
    /**
     * Adds columns to search in to the current ones, see setFields().
     *
     * @param string[] $fields  column names or SQL expressions, e.g. 'blog.title'
     */
    public function addFields(array $fields): static;
    /**
     * How the term matches. A type that comes from a form or a URL goes
     * through SearchType::fromInput().
     */
    public function setType(SearchType $type): static;
    /**
     * The search term; null is ''. A blank term adds no condition.
     */
    public function setTerm(?string $term): static;
    /**
     * The component name set by setName().
     */
    public function getName(): string;
    /**
     * The label set by setTitle().
     */
    public function getTitle(): string;
    /**
     * The option of this component in a filter select.
     *
     * @return \stdClass  {value: the name, text: the title}
     */
    public function getFilterOption(): \stdClass;
    /**
     * Adds this component's column and search conditions to a SELECT.
     *
     * @throws \JDZ\Search\Exception\SearchException when the search cannot be built
     */
    public function makeQuery(SelectQuery $query): void;
    /**
     * Prepares the rows found for display: each row object, changed in place,
     * gets its content as a highlighted excerpt.
     *
     * @param object[] $rows  the rows of the query, e.g. from loadObjectList()
     */
    public function parseResults(array $rows): void;
}
