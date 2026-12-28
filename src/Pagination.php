<?php

declare(strict_types=1);

namespace JDZ\Search;

/**
 * Works out the page links of a list of results for a template to render.
 *
 * @author Joffrey Demetz <joffrey.demetz@gmail.com>
 */
final class Pagination
{
    /** the most page numbers listed by getNav() */
    public const int MAX_PAGES_DISPLAYED = 6;

    /**
     * The texts of the links, by key.
     *
     * @var array<string, string>
     */
    private array $i18n = [
        'START' => 'Start',
        'END' => 'End',
        'PREVIOUS' => 'Previous',
        'NEXT' => 'Next',
    ];

    private int $page = 1;
    private int $limit = 30;
    private int $total = 0;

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
     * @param array<string, string> $i18n  the keys START, PREVIOUS, NEXT and END, e.g. ['START' => 'Début']
     */
    public function setI18n(array $i18n): static
    {
        $this->i18n = array_merge($this->i18n, $i18n);
        return $this;
    }

    /**
     * The page links, or null when there is nothing to page through: no
     * result, a limit of 0 or less, or a single page.
     *
     * The current page is the one set, brought back to 1..last page. The list
     * holds a window of at most MAX_PAGES_DISPLAYED page numbers, starting
     * three pages before the current one (never before page 1) and shifted
     * back to end on the last page when it would reach it. When pages are
     * left out before or after the window, a gap stands for them.
     */
    public function getNav(): ?PaginationNav
    {
        $nbPages = $this->limit > 0 ? (int) ceil($this->total / $this->limit) : 0;

        if ($nbPages < 2) {
            return null;
        }

        // a page out of range is the nearest one (99 of 5 used to link to 98 and 100)
        $current = min(max(1, $this->page), $nbPages);

        // the window starts three pages before the current one, and ends on the last page at most
        $first = max(1, min($current - intdiv(self::MAX_PAGES_DISPLAYED, 2), $nbPages - self::MAX_PAGES_DISPLAYED + 1));
        $last = min($nbPages, $first + self::MAX_PAGES_DISPLAYED - 1);

        $list = [];

        if ($first > 1) {
            $list[$first - 1] = new PaginationLink(span: true);
        }

        for ($page = $first; $page <= $last; $page++) {
            $list[$page] = new PaginationLink($page, (string) $page, current: $page === $current);
        }

        if ($last < $nbPages) {
            $list[$last + 1] = new PaginationLink(span: true);
        }

        return new PaginationNav(
            $list,
            start: new PaginationLink(1, $this->i18n['START']),
            previous: new PaginationLink($current - 1, $this->i18n['PREVIOUS'], disabled: 1 === $current),
            next: new PaginationLink($current + 1, $this->i18n['NEXT'], disabled: $nbPages === $current),
            end: new PaginationLink($nbPages, $this->i18n['END']),
        );
    }
}
