<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Tests\Unit;

use Override;
use Phil\MenuBuilderUi\Application\Contract\DestinationProvider;
use Phil\MenuBuilderUi\Domain\ValueObject\Destination;

/**
 * A provider of the application with a page that has no title.
 */
final readonly class BrokenDestinations implements DestinationProvider
{
    #[Override]
    public function offer(string $search, string $locale, int $limit): iterable
    {
        return $this->find([], $locale);
    }

    #[Override]
    public function find(array $ids, ?string $locale): iterable
    {
        yield Destination::route('home', 'Home', 'app_home');
        yield Destination::route('page:1', '', 'app_page');
    }
}
