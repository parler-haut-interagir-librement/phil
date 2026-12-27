<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Application\Contract;

use Phil\ReputationBundle\Application\SubjectView;

/**
 * What the application says of the contributions a history names: their title and their page, for the ones the reader
 * may still see. The history hides every other one — deleted, made private, moved to a closed group —, so that an old
 * line never reveals a content its reader has lost.
 */
interface SubjectDirectoryInterface
{
    /**
     * @param list<string> $subjects the subjects given to `Recognitions`, such as `answer:42`, each once
     * @param string       $reader   the member who reads the history, not always the one it is about
     *
     * @return array<string, SubjectView> by subject; one left out is hidden
     */
    public function visibleTo(string $reader, array $subjects): array;
}
