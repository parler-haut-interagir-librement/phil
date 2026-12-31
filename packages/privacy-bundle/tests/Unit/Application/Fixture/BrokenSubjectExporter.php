<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Tests\Unit\Application\Fixture;

use Override;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;
use RuntimeException;

/**
 * Throws for the people whose identifier begins with `broken`, with a message that quotes them.
 */
final class BrokenSubjectExporter implements PersonalDataExporter
{
    #[Override]
    public function module(): ModuleName
    {
        return ModuleName::fromString('members');
    }

    #[Override]
    public function export(DataSubject $subject): array
    {
        return str_starts_with($subject->value, 'broken') ? throw new RuntimeException(\sprintf('No row for "%s".', $subject->value)) : [];
    }
}
