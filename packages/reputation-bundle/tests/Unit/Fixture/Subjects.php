<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Tests\Unit\Fixture;

use Override;
use Phil\ReputationBundle\Application\Contract\SubjectDirectoryInterface;
use Phil\ReputationBundle\Application\SubjectView;

/**
 * The contributions of an application: each has a title, and the readers it is closed to.
 */
final class Subjects implements SubjectDirectoryInterface
{
    /** @var list<array{string, list<string>}> what was asked, in order */
    public array $asked = [];

    /**
     * @param array<array-key, string> $titles the title of each contribution, by subject
     * @param list<string>             $closed the contributions nobody may read anymore
     */
    public function __construct(
        private readonly array $titles = [],
        public array $closed = [],
    ) {
    }

    #[Override]
    public function visibleTo(string $reader, array $subjects): array
    {
        $this->asked[] = [$reader, $subjects];
        $views = [];

        foreach ($subjects as $subject) {
            if (isset($this->titles[$subject]) && !\in_array($subject, $this->closed, true)) {
                $views[$subject] = new SubjectView($this->titles[$subject], '/read/'.$subject);
            }
        }

        return $views;
    }
}
