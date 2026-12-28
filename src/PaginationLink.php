<?php

declare(strict_types=1);

namespace JDZ\Search;

/**
 * One link of a {@see PaginationNav}: a page, a step (start, previous, next,
 * end), or a gap ($span) standing for the pages left out of the list.
 *
 * @author Joffrey Demetz <joffrey.demetz@gmail.com>
 */
final readonly class PaginationLink
{
    /**
     * @param int|null $page     the page to link to; null on a gap
     * @param string   $text     the text of the link; '' on a gap
     * @param bool     $current  the page being shown
     * @param bool     $disabled a step that leads nowhere: previous on the first page, next on the last
     * @param bool     $span     a gap, not a link
     */
    public function __construct(
        public ?int $page = null,
        public string $text = '',
        public bool $current = false,
        public bool $disabled = false,
        public bool $span = false,
    ) {}
}
