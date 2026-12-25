<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Tests\Unit\Application;

use DateInterval;
use Phil\ClassifiedsBundle\Application\AdUpkeep;
use Phil\ClassifiedsBundle\Application\SweepResult;
use Phil\ClassifiedsBundle\Domain\Event\AdExpiresSoon;
use Phil\ClassifiedsBundle\Domain\Exception\InvalidQuery;
use Phil\ClassifiedsBundle\Domain\Model\Ad;
use Phil\ClassifiedsBundle\Domain\Outcome;
use Phil\ClassifiedsBundle\Domain\Photo;
use Phil\ClassifiedsBundle\Infrastructure\Console\PurgeCommand;
use Phil\ClassifiedsBundle\Infrastructure\Console\SweepCommand;
use Phil\ClassifiedsBundle\Tests\Unit\Fixture\AssertsRefusal;
use Phil\ClassifiedsBundle\Tests\Unit\Fixture\StaleBatch;
use Phil\ClassifiedsBundle\Tests\Unit\Fixture\World;
use Phil\Listings\ListingStatus;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversNamespace('Phil\ClassifiedsBundle')]
final class AdUpkeepTest extends TestCase
{
    use AssertsRefusal;

    public function testTheAuthorIsRemindedOnceBeforeTheExpiry(): void
    {
        $world = new World();
        $ad = $world->ad();
        $world->dispatcher->flush();
        $world->travel('+27 days -1 second');
        self::assertEquals(new SweepResult(0, 0), $world->upkeep->sweep(1));

        $world->travel('+1 second');
        self::assertEquals(new SweepResult(0, 1), $world->upkeep->sweep(1));
        self::assertEquals([new AdExpiresSoon(World::id('ad-1'), World::member('ada'), $world->clock->now()->add(new DateInterval('P3D')))], $world->dispatcher->flush());
        self::assertEquals($world->clock->now(), $ad->listing()->remindedAt);
        self::assertEquals(new SweepResult(0, 0), $world->upkeep->sweep(1000));

        $world->ads->extend(World::id('ad-1'), World::member('ada'));
        $world->travel('+30 days');
        self::assertEquals(new SweepResult(0, 1), $world->upkeep->sweep(1));
    }

    public function testAnAdThatCanNoLongerBeExtendedIsNotReminded(): void
    {
        $world = new World();
        $world->ad();

        foreach (range(1, 3) as $_) {
            $world->ads->extend(World::id('ad-1'), World::member('ada'));
        }

        $world->travel('+119 days');
        self::assertEquals(new SweepResult(0, 0), $world->upkeep->sweep(10));
    }

    public function testExpiredAndRemindedInOneSweep(): void
    {
        $world = new World();
        $world->ad('first');
        $world->travel('+1 minute');
        $world->ad('second');
        $world->travel('+2 days');
        $world->ad('third');
        $world->travel('2027-04-19 12:01:00 UTC');

        self::assertEquals(new SweepResult(1, 0), $world->upkeep->sweep(1));
        self::assertSame([ListingStatus::Expired, ListingStatus::Published], [$world->stored('first')->status(), $world->stored('second')->status()]);
        self::assertEquals(new SweepResult(1, 1), $world->upkeep->sweep(10));
        self::assertSame([ListingStatus::Expired, ListingStatus::Published], [$world->stored('second')->status(), $world->stored('third')->status()]);
    }

    /**
     * An ad deleted, or extended, since the batch was read does not stop the others.
     */
    public function testAnAdChangedDuringTheSweepDoesNotStopIt(): void
    {
        $world = new World();

        foreach (['a', 'b', 'c', 'd'] as $id) {
            $world->ad($id);
        }

        $world->travel('+28 days');
        $world->dispatcher->flush();
        $world->dispatcher->on(AdExpiresSoon::class, static function () use ($world): void {
            $world->entityManager->getConnection()->executeStatement("DELETE FROM phil_classifieds_ad WHERE id = 'b'");
            $world->entityManager->getConnection()->executeStatement("UPDATE phil_classifieds_ad SET expires_at = '2027-06-01 12:00:00' WHERE id = 'c'");
        });

        self::assertEquals(new SweepResult(0, 2), $world->upkeep->sweep(10));
        self::assertSame(['a', 'd'], array_map(static fn (object $event): string => $event instanceof AdExpiresSoon ? $event->ad->value : '', $world->dispatcher->flush()));
    }

    public function testABatchIsBounded(): void
    {
        $world = new World();

        self::assertEquals([new SweepResult(0, 0), 0], [$world->upkeep->sweep(1_000), $world->upkeep->purge(1_000)]);

        foreach ([0, 1_001] as $limit) {
            self::assertThrows(InvalidQuery::class, static fn (): SweepResult => $world->upkeep->sweep($limit));
            self::assertThrows(InvalidQuery::class, static fn (): int => $world->upkeep->purge($limit));
        }
    }

    public function testAnAdThatEndedIsDeletedAfterItsRetention(): void
    {
        $world = new World();
        $this->withPhoto($world, 'sold');
        $world->respond('bob', 'sold');
        $world->ads->close(World::id('sold'), World::member('ada'), Outcome::Sold);
        $world->draft('draft');
        $world->travel('+365 days');
        self::assertSame(0, $world->upkeep->purge(10));

        $world->travel('+1 second');
        $world->ad('visible');
        self::assertSame(1, $world->upkeep->purge(1));
        self::assertSame(1, $world->upkeep->purge(10));
        self::assertSame([1, 0], $world->rows());
        self::assertSame([], $world->store->kept);
    }

    public function testAnAdPublishedIsNeverPurged(): void
    {
        $world = new World();
        $world->ad();
        $world->travel('+400 days');
        self::assertSame(0, $world->upkeep->purge(10));

        // Expired by the sweep: its retention starts now.
        $world->upkeep->sweep(10);
        self::assertSame(0, $world->upkeep->purge(10));
    }

    public function testAnAdRelaunchedDuringThePurgeStays(): void
    {
        $world = new World();

        foreach (['a', 'b', 'c'] as $id) {
            $this->withPhoto($world, $id);
        }

        $world->travel('+31 days');
        $world->upkeep->sweep(10);
        $world->travel('+366 days');

        $read = $world->repository->dormant($world->policy->kind, $world->clock->now(), 10);
        self::assertCount(3, $read);
        // Another process: what this one read is out of date.
        $other = new World($world->entityManager->getConnection(), create: false);
        $other->travel($world->clock->now()->format(\DATE_ATOM));
        $other->ads->relaunch(World::id('a'), World::member('ada'));
        $other->entityManager->getConnection()->executeStatement("DELETE FROM phil_classifieds_ad WHERE id = 'b'");
        $upkeep = new AdUpkeep(new StaleBatch($world->repository, $read), $world->changes, $world->store, $world->policy, $world->clock, 365);

        self::assertSame(1, $upkeep->purge(10));
        self::assertSame(ListingStatus::Published, $world->stored('a')->status());
        self::assertCount(1, $world->stored('a')->photos());
        self::assertSame(['photo-a', 'photo-b'], array_keys($world->store->kept));
    }

    /**
     * A photo added since the ad was read leaves with it.
     */
    public function testAPhotoAddedDuringADeletionLeavesWithTheAd(): void
    {
        $world = new World();
        $read = $this->withPhoto($world, 'ad-1');
        $world->store->kept['late'] = 'late.png';
        $world->entityManager->getConnection()->executeStatement('UPDATE phil_classifieds_ad SET photos = \'[{"id": "photo-ad-1", "alt": "A"}, {"id": "late", "alt": "B"}]\'');
        $world->upkeep->delete($read);

        self::assertSame([], $world->store->ids());
        self::assertSame([0, 0], $world->rows());
    }

    public function testAStoreOfPhotosThatFailsKeepsTheAd(): void
    {
        $world = new World();
        $ad = $this->withPhoto($world, 'ad-1');
        $world->respond('bob');
        $world->store->down = true;
        self::assertThrows(RuntimeException::class, static function () use ($world, $ad): void {
            $world->upkeep->delete($ad);
        });
        self::assertSame([1, 1], $world->rows());

        $world->store->down = false;
        $world->upkeep->delete($world->stored());
        self::assertSame([], $world->store->ids());
        self::assertSame([0, 0], $world->rows());
    }

    public function testTheCommandsWriteCountsOnly(): void
    {
        $world = new World();
        $world->ad();
        $world->ad('ad-2');
        $world->draft('draft');

        $application = new Application();
        $application->addCommand(new SweepCommand($world->upkeep));
        $application->addCommand(new PurgeCommand($world->upkeep));

        $run = static function (string $command, array $input = []) use ($application): string {
            $tester = new CommandTester($application->find($command));
            $tester->execute($input);
            $tester->assertCommandIsSuccessful();

            return trim($tester->getDisplay());
        };

        $world->travel('+28 days');
        self::assertSame('0 expired, 1 reminded.', $run('phil:classifieds:sweep', ['--limit' => '1']));
        self::assertSame('0 expired, 1 reminded.', $run('phil:classifieds:sweep'));
        $world->travel('+2 days');
        self::assertSame('2 expired, 0 reminded.', $run('phil:classifieds:sweep'));
        $world->travel('+366 days');
        self::assertSame('1 deleted.', $run('phil:classifieds:purge', ['--limit' => '1']));
        self::assertSame('2 deleted.', $run('phil:classifieds:purge'));
        self::assertSame(100, $application->find('phil:classifieds:sweep')->getDefinition()->getOption('limit')->getDefault());
        self::assertSame(100, $application->find('phil:classifieds:purge')->getDefinition()->getOption('limit')->getDefault());
    }

    /**
     * Two sweeps at once: the second one counts nothing again.
     */
    public function testAnAdSweptMeanwhileIsNotCountedTwice(): void
    {
        $world = new World();
        $read = [$world->ad()];
        $world->travel('+30 days');
        self::assertEquals(new SweepResult(1, 0), $world->upkeep->sweep(10));
        $upkeep = new AdUpkeep(new StaleBatch($world->repository, $read), $world->changes, $world->store, $world->policy, $world->clock, 365);

        self::assertEquals(new SweepResult(0, 0), $upkeep->sweep(10));
    }

    public function testWhenAnAdIsDormant(): void
    {
        $world = new World();
        $draft = $world->draft('draft');
        $published = $world->ad();
        $now = $world->clock->now();
        $later = $now->add(new DateInterval('PT1S'));

        self::assertSame([false, true, false], [$draft->isDormantSince($now), $draft->isDormantSince($later), $published->isDormantSince($later)]);
    }

    private function withPhoto(World $world, string $id): Ad
    {
        $world->ad($id);
        $world->store->kept['photo-'.$id] = 'photo.png';

        return $world->repository->change(World::id($id), static function (Ad $ad) use ($id): Ad {
            $ad->addPhoto(Photo::of('photo-'.$id, 'A photo'), 8);

            return $ad;
        });
    }
}
