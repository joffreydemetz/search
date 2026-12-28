<?php

namespace JDZ\Search;

/**
 * The page links of a list of results, as a tree of \stdClass objects for a
 * template to render.
 *
 * @author Joffrey Demetz <joffrey.demetz@gmail.com>
 */
class Pagination
{
    /** the most page numbers listed by getNav() */
    public const MAX_PAGES_DISPLAYED = 6;

    /**
     * The texts of the links, by key: getNav() uses START, PREVIOUS, NEXT and
     * END; ALL and VIEW_ALL are not used by this class.
     *
     * @var array<string, string>
     */
    protected array $i18n = [
        'ALL' => 'All',
        'VIEW_ALL' => 'View all',
        'START' => 'Start',
        'END' => 'End',
        'PREVIOUS' => 'Previous',
        'NEXT' => 'Next',
    ];

    protected int $page = 1;
    protected int $limit = 30;
    protected int $total = 0;

    /**
     * The current page, from 1; getNav() takes a page out of range as the
     * nearest one.
     */
    public function setPage(int $page): static
    {
        $this->page = $page;
        return $this;
    }

    /**
     * The number of results per page (default 30); 0 or less gives no links.
     */
    public function setLimit(int $limit): static
    {
        $this->limit = $limit;
        return $this;
    }

    /**
     * The number of results over every page.
     */
    public function setTotal(int $total): static
    {
        $this->total = $total;
        return $this;
    }

    /**
     * Sets texts of the links, merged over the current ones by key.
     *
     * @param array<string, string> $i18n  e.g. ['START' => 'Début', 'END' => 'Fin']
     */
    public function setI18n(array $i18n): static
    {
        $this->i18n = array_merge($this->i18n, $i18n);
        return $this;
    }

    /**
     * The page links, or false when there is nothing to page through: no
     * result, a limit of 0 or less, or a single page.
     *
     * The current page is the one set, brought back to 1..last page. The list
     * holds a window of at most MAX_PAGES_DISPLAYED page numbers, starting
     * three pages before the current one (never before page 1) and shifted
     * back to end on the last page when it would reach it. When pages are
     * left out before or after the window, a placeholder {span: true} stands
     * for them, at the key of the page next to the window (first - 1, last + 1).
     *
     * @return \stdClass|false  an object with:
     *   - list: array<int, \stdClass> keyed by page number, in display order;
     *     a page is {page: int, text: string, current?: true}, a placeholder
     *     {span: true}
     *   - start: {page: 1, text: START}
     *   - previous: {page: current - 1, text: PREVIOUS, disabled?: true} (disabled on page 1)
     *   - next: {page: current + 1, text: NEXT, disabled?: true} (disabled on the last page)
     *   - end: {page: last page, text: END}
     */
    public function getNav(): \stdClass|false
    {
        $nbPages = $this->limit ? max(0, (int) ceil($this->total / $this->limit)) : 0;

        // a page out of range is the nearest one (99 of 5 used to link to 98 and 100)
        $current = min(max(1, $this->page), max(1, $nbPages));
        $firstPageDisplayed = $current - (self::MAX_PAGES_DISPLAYED / 2);

        if ($firstPageDisplayed < 1) {
            $firstPageDisplayed = 1;
        }

        if (($firstPageDisplayed + self::MAX_PAGES_DISPLAYED) > $nbPages) {
            $lastPageDisplayed = $nbPages;

            if ($nbPages < self::MAX_PAGES_DISPLAYED) {
                $firstPageDisplayed = 1;
            } else {
                $firstPageDisplayed = $nbPages - self::MAX_PAGES_DISPLAYED + 1;
            }
        } else {
            $lastPageDisplayed = ($firstPageDisplayed + self::MAX_PAGES_DISPLAYED - 1);
        }

        if ($nbPages === 1) {
            return false;
        }

        $links = new \stdClass();
        $links->list = [];

        if ($nbPages > self::MAX_PAGES_DISPLAYED && $firstPageDisplayed > 1) {
            $links->list[$firstPageDisplayed - 1] = new \stdClass();
            $links->list[$firstPageDisplayed - 1]->span = true;
        }

        for ($page = $firstPageDisplayed; $page <= $lastPageDisplayed; $page++) {
            $links->list[$page] = new \stdClass();
            $links->list[$page]->page = $page;
            $links->list[$page]->text = (string) $page;

            if ($links->list[$page]->page === $current) {
                $links->list[$page]->current = true;
            }
        }

        if (empty($links->list)) {
            return false;
        }

        if ($nbPages > self::MAX_PAGES_DISPLAYED && $lastPageDisplayed < $nbPages) {
            $links->list[$lastPageDisplayed + 1] = new \stdClass();
            $links->list[$lastPageDisplayed + 1]->span = true;
        }

        $links->start = new \stdClass();
        $links->start->page = 1;
        $links->start->text = $this->i18n['START'];

        $links->previous = new \stdClass();
        $links->previous->text = $this->i18n['PREVIOUS'];
        $links->previous->page = $current - 1;

        $links->next = new \stdClass();
        $links->next->text = $this->i18n['NEXT'];
        $links->next->page = $current + 1;

        $links->end = new \stdClass();
        $links->end->page = $nbPages;
        $links->end->text = $this->i18n['END'];

        if ($current === 1) {
            $links->previous->disabled = true;
        }

        if ($current === $nbPages) {
            $links->next->disabled = true;
        }

        return $links;
    }
}
