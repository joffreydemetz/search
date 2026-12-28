<?php

namespace JDZ\Search\Repository;

use JDZ\Database\Contract\DatabaseInterface;
use JDZ\Database\Query\InsertQuery;
use JDZ\Database\Query\SelectQuery;
use JDZ\Database\Query\UpdateQuery;

/**
 * The search log: one row of #__search per component and term (see
 * data/sql), its hits counted by save().
 *
 * @author Joffrey Demetz <joffrey.demetz@gmail.com>
 */
class SearchRepository
{
    protected DatabaseInterface $dbo;
    protected string $component;
    protected string $term;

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
     * The term searched, stored as given; required by save().
     */
    public function setTerm(string $term): static
    {
        $this->term = $term;
        return $this;
    }

    /**
     * Records one search: adds 1 to the hits of the component and term row,
     * or inserts the row (hits from the column default, 1) when the lookup
     * finds none or fails.
     *
     * @return bool  true once recorded; false when the database threw, the
     *   exception swallowed
     * @throws \Error when the database, the component or the term was not set
     *   (an uninitialized property is not caught)
     */
    public function save(): bool
    {
        try {
            // a failed lookup falls back to the INSERT, a failed UPDATE does not
            $exists = false;
            try {
                $this->dbo->setQuery(
                    (new SelectQuery())
                    ->select('component')
                    ->from('#__search')
                    ->where('component = :component')
                    ->bindValue(':component', $this->component)
                    ->where('term = :term')
                    ->bindValue(':term', $this->term),
                );

                // a row came back: its value is the component, which may be '' or '0'
                $exists = null !== $this->dbo->loadResult();
            } catch (\Exception $e) {
            }

            if ($exists) {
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
                return true;
            }

            $this->dbo->setQuery(
                (new InsertQuery())
                ->insert('#__search')
                ->columns('component, term')
                ->values(':component, :term')
                ->bindValue(':component', $this->component)
                ->bindValue(':term', $this->term),
            );
            $this->dbo->execute();

            return true;
        } catch (\Exception $e) {
        }

        return false;
    }
}
