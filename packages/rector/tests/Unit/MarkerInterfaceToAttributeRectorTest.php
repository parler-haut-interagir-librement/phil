<?php

declare(strict_types=1);

namespace Phil\Rector\Tests\Unit;

use InvalidArgumentException;
use Phil\Rector\MarkerInterface;
use Phil\Rector\MarkerInterfaceToAttributeRector;
use PhpParser\Node\Stmt\Class_;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/../autoload.php';

#[CoversClass(MarkerInterface::class)]
#[CoversClass(MarkerInterfaceToAttributeRector::class)]
final class MarkerInterfaceToAttributeRectorTest extends TestCase
{
    public function testTheConfigurationIsAListOfMarkers(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The rule takes a list of "Phil\Rector\MarkerInterface".');

        new MarkerInterfaceToAttributeRector()->configure([new MarkerInterface('App\Handler', 'App\AsHandler'), 'App\Handler']);
    }

    public function testAClassWithoutMarkerIsNotReportedAsChanged(): void
    {
        $this->assertNull(new MarkerInterfaceToAttributeRector()->refactor(new Class_('PlaceOrderHandler')));
    }
}
