<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Tests\Functional\App;

use Override;
use Phil\RulesBundle\Application\Contract\FactProviderInterface;

/**
 * The facts of course access: the lessons each person completed, and their role.
 */
final readonly class CourseFacts implements FactProviderInterface
{
    #[Override]
    public function facts(string $scope, mixed $subject, ?string $userIdentifier): array
    {
        if ('course.access' !== $scope) {
            return [];
        }

        return [
            'completed_lessons' => static fn (): array => 'ada' === $userIdentifier ? ['intro'] : [],
            'role' => null === $userIdentifier ? 'guest' : 'student',
        ];
    }
}
