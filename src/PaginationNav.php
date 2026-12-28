<?php

declare(strict_types=1);

namespace JDZ\Search;

/**
 * The page links of a list of results, made by {@see Pagination::getNav()}.
 *
 * @author Joffrey Demetz <joffrey.demetz@gmail.com>
 */
final readonly class PaginationNav
{
    /**
     * @param array<int, PaginationLink> $list     the pages shown, keyed by page number, in display order; a gap
     *                                             has the key of the page next to the window (first - 1, last + 1)
     * @param PaginationLink             $start    the first page
     * @param PaginationLink             $previous the page before the current one, disabled on the first page
     * @param PaginationLink             $next     the page after the current one, disabled on the last page
     * @param PaginationLink             $end      the last page
     */
    public function __construct(
        public array $list,
        public PaginationLink $start,
        public PaginationLink $previous,
        public PaginationLink $next,
        public PaginationLink $end,
    ) {}
}
