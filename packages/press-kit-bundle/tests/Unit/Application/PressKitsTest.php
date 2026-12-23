<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\PressKitBundle\Application\KitMedium;
use Phil\PressKitBundle\Application\PressKits;
use Phil\PressKitBundle\Application\ShownPressKit;
use Phil\PressKitBundle\Domain\Biography;
use Phil\PressKitBundle\Domain\PressKit;
use Phil\PressKitBundle\Domain\PressRelease;
use Phil\PressKitBundle\Infrastructure\Memory\InMemoryPressKitStore;
use Phil\PressKitBundle\Tests\Unit\Fixture\Kits;
use Phil\PressKitBundle\Tests\Unit\Fixture\MemoryKitFiles;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(PressKits::class)]
#[CoversClass(ShownPressKit::class)]
final class PressKitsTest extends TestCase
{
    public function testAPublishedKitIsShownWithItsReleasesOutOfEmbargoTheNewestFirst(): void
    {
        $kits = $this->kits('2026-12-08 13:59:59', Kits::full());

        $shown = $kits->shown('lantern');
        self::assertInstanceOf(ShownPressKit::class, $shown);
        self::assertSame('lantern', $shown->kit->key);
        self::assertSame(['announce'], $this->keys($shown->releases));

        $later = $this->kits('2026-12-08 14:00:00', Kits::full())->shown('lantern');
        self::assertInstanceOf(ShownPressKit::class, $later);
        self::assertSame(['launch', 'announce'], $this->keys($later->releases));
    }

    public function testReleasesOfTheSameDateAreOrderedByKey(): void
    {
        $date = new DateTimeImmutable('2026-01-01 00:00:00 UTC');
        $kit = new PressKit('k', 'n', true, releases: [new PressRelease('b', 't', $date, 'x'), new PressRelease('a', 't', $date, 'x'), new PressRelease('c', 't', $date->modify('+1 day'), 'x')]);

        self::assertSame(['c', 'a', 'b'], $this->keys($this->kits('2026-02-01', $kit)->shown('k')->releases ?? []));
    }

    public function testAKitNotPublishedIsNotShown(): void
    {
        $kits = $this->kits('2026-12-09', Kits::full(published: false));

        self::assertNull($kits->shown('lantern'));
        self::assertNull($kits->shown('nothing'));
        self::assertNull($kits->release('lantern', 'announce'));
        self::assertFalse($kits->shows('lantern', Kits::LOGO));
    }

    public function testAReleaseIsReadOnlyOnceOut(): void
    {
        $kits = $this->kits('2026-12-01', Kits::full());

        self::assertSame('Lantern announced', $kits->release('lantern', 'announce')?->title);
        self::assertNull($kits->release('lantern', 'launch'));
        self::assertNull($kits->release('lantern', 'nothing'));
        self::assertNull($kits->release('nothing', 'announce'));
        self::assertSame('Lantern is out', $this->kits('2026-12-09', Kits::full())->release('lantern', 'launch')?->title);
    }

    public function testAMediumIsShownOnlyByAPublishedKitThatNamesIt(): void
    {
        $kits = $this->kits('2026-12-01', Kits::full());

        self::assertTrue($kits->shows('lantern', Kits::PORTRAIT));
        self::assertFalse($kits->shows('lantern', '0193a5b2-7c1d-7e8f-9a0b-1c2d3e4f5aff'));
        self::assertFalse($kits->shows('nothing', Kits::LOGO));
    }

    public function testAPersonIsErasedFromEveryKit(): void
    {
        $store = new InMemoryPressKitStore(Kits::full(), new PressKit('other', 'Other', biographies: [new Biography('ADA LOVELACE', 't'), new Biography('Grace', 't')]), Kits::bare());
        $kits = new PressKits($store, new MockClock());

        self::assertSame(2, $kits->erasePerson('Ada Lovelace'));
        self::assertSame(['Alan Turing'], array_map(static fn (Biography $biography): string => $biography->name, $store->find('lantern')->biographies ?? []));
        self::assertSame(['Grace'], array_map(static fn (Biography $biography): string => $biography->name, $store->find('other')->biographies ?? []));
        self::assertSame(0, $kits->erasePerson('Ada Lovelace'));
    }

    private function kits(string $now, PressKit ...$kits): PressKits
    {
        return new PressKits(new InMemoryPressKitStore(...$kits), new MockClock($now.' UTC'));
    }

    public function testTheKitShownHoldsNoReleaseUnderEmbargo(): void
    {
        $shown = $this->kits('2026-12-01', Kits::full())->shown('lantern');

        self::assertNotNull($shown);
        self::assertSame(['announce'], array_map(static fn (PressRelease $release): string => $release->key, $shown->kit->releases));
        self::assertNull($shown->kit->release('launch'));
        self::assertSame([], $shown->media);
    }

    public function testTheKitShownSaysWhatIsKnownOfItsMedia(): void
    {
        $photo = new KitMedium(4, 'Photo: X', 'CC-BY-4.0');
        $portrait = new KitMedium(9);
        $kits = new PressKits(new InMemoryPressKitStore(Kits::full()), new MockClock(), new MemoryKitFiles([], [Kits::PHOTO => $photo, Kits::PORTRAIT => $portrait]));

        self::assertEqualsCanonicalizing([Kits::PHOTO => $photo, Kits::PORTRAIT => $portrait], $kits->shown('lantern')?->media);
    }

    /**
     * @param list<PressRelease> $releases
     *
     * @return list<string>
     */
    private function keys(array $releases): array
    {
        return array_map(static fn (PressRelease $release): string => $release->key, $releases);
    }
}
