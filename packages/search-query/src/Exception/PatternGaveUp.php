<?php

declare(strict_types=1);

namespace Phil\SearchQuery\Exception;

use RuntimeException;

/**
 * PCRE stopped before it could answer: `pcre.backtrack_limit` is set very low. `QueryParser` turns it into a problem.
 *
 * @internal
 */
final class PatternGaveUp extends RuntimeException
{
}
