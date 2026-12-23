<?php

declare(strict_types=1);

namespace Phil\TenancyDatabaseBundle\Tests\Benchmark;

use Generator;
use LogicException;
use Phil\Bench\Attribute\Groups;
use Phil\Bench\Attribute\ParamProviders;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Phil\TenancyDatabaseBundle\Infrastructure\Placement\ConfiguredPlacements;

/**
 * Under PHP-FPM, each request builds the service from the whole list of `dedicated`, then asks it for one tenant.
 */
#[Groups('tenancy')]
final class ConfiguredPlacementsBench
{
    /**
     * @param array{dedicated: array<string, string>} $params
     */
    #[ParamProviders('applications')]
    public function benchRequest(array $params): void
    {
        $placement = new ConfiguredPlacements($params['dedicated'])->placementOf(TenantId::fromString('tenant-1'));

        if ('db_1' !== $placement->database) {
            throw new LogicException('The tenant is in the database of another.');
        }
    }

    /**
     * @return Generator<string, array{dedicated: array<string, string>}>
     */
    public static function applications(): Generator
    {
        foreach ([10, 100, 1000] as $count) {
            $dedicated = [];

            for ($i = 1; $i <= $count; ++$i) {
                $dedicated['tenant-'.$i] = 'db_'.$i;
            }

            yield $count.' tenants' => ['dedicated' => $dedicated];
        }
    }
}
