<?php

declare(strict_types=1);

namespace JDZ\Search\Exception;

/**
 * A search that cannot be built (no database, or no field to search in).
 *
 * @author Joffrey Demetz <joffrey.demetz@gmail.com>
 */
class SearchException extends \RuntimeException {}
