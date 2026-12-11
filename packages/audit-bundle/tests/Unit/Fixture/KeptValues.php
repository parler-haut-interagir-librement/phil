<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Tests\Unit\Fixture;

use Override;
use Phil\AuditBundle\Application\Contract\PersonalValueKeeper;
use Phil\AuditBundle\Domain\Chain\AuditRow;
use Phil\AuditBundle\Domain\Commitment\Salt;

/**
 * The plaintexts and salts handed over, by row sequence and field.
 */
final class KeptValues implements PersonalValueKeeper
{
    /**
     * @var array<string, array{Salt, string}>
     */
    public array $kept = [];

    #[Override]
    public function keep(AuditRow $row, string $field, Salt $salt, string $value): void
    {
        $this->kept[\sprintf('%d:%s', $row->sequence, $field)] = [$salt, $value];
    }
}
