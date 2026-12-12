<?php

declare(strict_types=1);

namespace Phil\LandingPages\Tests\Unit;

use Phil\LandingPages\InMemoryLandingPageStore;
use Phil\LandingPages\Tests\Support\Pages;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InMemoryLandingPageStore::class)]
final class InMemoryLandingPageStoreTest extends TestCase
{
    public function testPagesAreFoundBySlug(): void
    {
        $launch = Pages::minimal('launch');
        $festival = Pages::full();
        $store = new InMemoryLandingPageStore($launch, $festival);

        self::assertSame($launch, $store->find('launch'));
        self::assertSame($festival, $store->find('festival-2027'));
        self::assertNull($store->find('other'));
    }

    public function testSavingReplacesThePageOfTheSameSlug(): void
    {
        $store = new InMemoryLandingPageStore(Pages::minimal('launch'));
        $replacement = Pages::minimal('launch');
        $store->save($replacement);

        self::assertSame($replacement, $store->find('launch'));
    }

    public function testARemovedPageIsGone(): void
    {
        $store = new InMemoryLandingPageStore(Pages::minimal('launch'), Pages::minimal('other'));
        $store->remove('launch');
        $store->remove('never-saved');

        self::assertNull($store->find('launch'));
        self::assertNotNull($store->find('other'));
    }
}
