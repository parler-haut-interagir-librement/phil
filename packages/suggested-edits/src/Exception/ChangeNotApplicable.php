<?php

declare(strict_types=1);

namespace Phil\SuggestedEdits\Exception;

use RuntimeException;

/**
 * A change asked for no longer applies: the content changed at the same place since the author saw it.
 */
final class ChangeNotApplicable extends RuntimeException implements SuggestedEditsExceptionInterface
{
    /**
     * @param list<int> $changes the indexes of the changes that no longer apply
     */
    public function __construct(public readonly array $changes)
    {
        parent::__construct(\sprintf('The content changed at the place of the changes %s since the suggestion was made.', implode(', ', $changes)));
    }
}
