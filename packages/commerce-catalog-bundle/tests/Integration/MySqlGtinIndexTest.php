<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Tests\Integration;

use Override;
use Phil\CommerceCatalogBundle\Infrastructure\QuickOrder\DbalGtinIndex;
use Phil\CommerceCatalogBundle\Infrastructure\QuickOrder\GtinIndexListener;
use Phil\CommerceCatalogBundle\Infrastructure\QuickOrder\RebuildGtinIndexCommand;
use Phil\CommerceCatalogBundle\Tests\Unit\Support\GtinIndexTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

#[CoversClass(DbalGtinIndex::class)]
#[CoversClass(GtinIndexListener::class)]
#[CoversClass(RebuildGtinIndexCommand::class)]
#[Group('mysql')]
final class MySqlGtinIndexTest extends GtinIndexTestCase
{
    #[Override]
    protected function url(): ?string
    {
        $url = getenv('PHIL_TEST_MYSQL_URL');

        return \is_string($url) && '' !== $url ? $url : null;
    }
}
