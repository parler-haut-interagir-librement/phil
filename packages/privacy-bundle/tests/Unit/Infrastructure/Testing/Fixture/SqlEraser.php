<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Tests\Unit\Infrastructure\Testing\Fixture;

use Doctrine\DBAL\Connection;
use Override;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;

/**
 * A witness eraser: runs its statements with the subject as their only parameter, and reports the effects it is given,
 * whatever the statements did — the soft delete that reports `Deleted` among them.
 */
final readonly class SqlEraser implements PersonalDataEraser
{
    /**
     * @param list<string>                 $statements
     * @param array<string, ErasureEffect> $effects
     */
    public function __construct(
        private Connection $connection,
        private array $statements,
        private array $effects,
    ) {
    }

    #[Override]
    public function module(): ModuleName
    {
        return ModuleName::fromString('members');
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        foreach ($this->statements as $statement) {
            $this->connection->executeStatement($statement, [$subject->value]);
        }

        return ErasureReport::of('members', $this->effects);
    }
}
