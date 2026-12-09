<?php

declare(strict_types=1);

namespace Phil\RouteAccessCheckBundle\Tests\Unit\Fixture;

use Override;
use Phil\RouteAccessCheck\Contract\RouteCollectionReview;
use Symfony\Component\Routing\RouteCollection;

final class StaticReview implements RouteCollectionReview
{
    #[Override]
    public function configurationWarnings(RouteCollection $routes): array
    {
        return ['static review'];
    }
}
