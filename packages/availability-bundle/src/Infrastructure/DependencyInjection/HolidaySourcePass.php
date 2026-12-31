<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Infrastructure\DependencyInjection;

use LogicException;
use Override;
use Phil\Availability\Contract\HolidaySource;
use Phil\Availability\Holidays\FeedRefresher;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Stops the build when the configuration names a feed that nothing can read.
 *
 * @internal
 */
final readonly class HolidaySourcePass implements CompilerPassInterface
{
    #[Override]
    public function process(ContainerBuilder $container): void
    {
        if ($container->hasDefinition(FeedRefresher::class) && !$container->has(HolidaySource::class)) {
            throw new LogicException('phil_availability.holidays.feeds needs phil/calendar-import to read them: run "composer require phil/calendar-import", or alias your own "Phil\Availability\Contract\HolidaySource".');
        }
    }
}
