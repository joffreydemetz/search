<?php

declare(strict_types=1);

namespace JDZ\Search\Repository;

use JDZ\Database\Contract\DatabaseInterface;
use JDZ\Database\Exception\DatabaseException;
use JDZ\Database\Query\InsertQuery;
use JDZ\Database\Query\UpdateQuery;
use JDZ\Search\Exception\SearchException;

/**
 * The search log: one row of #__search per component and term (see
 * data/sql), its hits counted by save().
 *
 * @author Joffrey Demetz <joffrey.demetz@gmail.com>
 */
final class SearchRepository
{
    /** the length of the term column */
    private const int TERM_LENGTH = 255;

    private DatabaseInterface $dbo;
    private string $component;
    private string $term;

    /**
     * The database holding #__search; required by save().
     */
    public function setDbo(DatabaseInterface $dbo): static
    {
        $this->dbo = $dbo;
        return $this;
    }

    /**
     * The component searched, a searcher's name; required by save().
     */
    public function setComponent(string $component): static
    {
        $this->component = $component;
        return $this;
    }

    /**
     * The term searched, as the visitor typed it; required by save().
     *
     * It is made to fit the column, so that no term can make save() fail: its
     * bytes that are not valid UTF-8 become '?', and it is cut to 255
     * characters.
     */
    public function setTerm(string $term): static
    {
        $this->term = mb_substr(mb_scrub($term, 'UTF-8'), 0, self::TERM_LENGTH, 'UTF-8');
        return $this;
    }

    /**
     * Records one search: adds 1 to the hits of the row of the component and
     * term, or inserts it (hits from the column default, 1).
     *
     * @throws SearchException when the database, the component or the term was not set
     * @throws DatabaseException when the database refuses, e.g. without the table
     */
    public function save(): void
    {
        if (!isset($this->dbo, $this->component, $this->term)) {
            throw new SearchException('The search log needs a database, a component and a term: call setDbo(), setComponent() and setTerm() first');
        }

        if ($this->countHit()) {
            return;
        }

        try {
            $this->dbo->setQuery(
                (new InsertQuery())
                    ->insert('#__search')
                    ->columns('component, term')
                    ->values(':component, :term')
                    ->bindValue(':component', $this->component)
                    ->bindValue(':term', $this->term),
            );
            $this->dbo->execute();
        } catch (DatabaseException $e) {
            // another visitor searched the same new term meanwhile: the row is there now
            if (!$this->countHit()) {
                throw $e;
            }
        }
    }

    /**
     * Adds 1 to the hits of the row; false when there is none.
     */
    private function countHit(): bool
    {
        $this->dbo->setQuery(
            (new UpdateQuery())
                ->update('#__search')
                ->set('hits = hits+1')
                ->where('component = :component')
                ->bindValue(':component', $this->component)
                ->where('term = :term')
                ->bindValue(':term', $this->term),
        );
        $this->dbo->execute();

        return $this->dbo->getAffectedRows() > 0;
    }
}
