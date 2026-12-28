<?php

declare(strict_types=1);

namespace JDZ\Search;

/**
 * How a search term matches.
 *
 * @author Joffrey Demetz <joffrey.demetz@gmail.com>
 */
enum SearchType: string
{
    /** the whole term, as one string, in any field */
    case Exact = 'exact';
    /** any of its words, in any field */
    case Contains = 'contains';
    /** every word, all in the same field (the default) */
    case Words = 'words';

    /**
     * The type a form or a URL asks for: an unknown, empty or null value is Words.
     */
    public static function fromInput(?string $value): self
    {
        return self::tryFrom($value ?? '') ?? self::Words;
    }
}
