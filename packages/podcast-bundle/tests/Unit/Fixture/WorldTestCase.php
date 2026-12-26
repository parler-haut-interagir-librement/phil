<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Tests\Unit\Fixture;

use Override;
use PHPUnit\Framework\TestCase;

/**
 * A test on the whole bundle, whose files are deleted after it.
 */
abstract class WorldTestCase extends TestCase
{
    use AssertsRefusal;

    protected World $world;

    #[Override]
    protected function setUp(): void
    {
        $this->world = new World();
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->world->leave();
    }

    /**
     * Another world in place of the one of the test.
     */
    protected function enter(World $world): World
    {
        $this->world->leave();

        return $this->world = $world;
    }
}
