<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Pdo\Sqlite;
use Phil\AccessLinks\TokenHasher;
use Phil\PodcastBundle\Application\IssuedFeed;
use Phil\PodcastBundle\Application\PrivateFeeds;
use Phil\PodcastBundle\Domain\Enum\Refusal;
use Phil\PodcastBundle\Domain\Event\PrivateFeedIssued;
use Phil\PodcastBundle\Domain\Event\PrivateFeedRevoked;
use Phil\PodcastBundle\Domain\Exception\NotFound;
use Phil\PodcastBundle\Domain\Model\PrivateFeed;
use Phil\PodcastBundle\Infrastructure\Doctrine\DoctrinePrivateFeedRepository;
use Phil\PodcastBundle\Infrastructure\Privacy\PodcastPrivacy;
use Phil\PodcastBundle\Tests\Unit\Fixture\World;
use Phil\PodcastBundle\Tests\Unit\Fixture\WorldTestCase;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(DoctrinePrivateFeedRepository::class)]
#[CoversClass(IssuedFeed::class)]
#[CoversClass(PodcastPrivacy::class)]
#[CoversClass(PrivateFeedIssued::class)]
#[CoversClass(PrivateFeedRevoked::class)]
#[CoversClass(PrivateFeeds::class)]
final class PrivateFeedsTest extends WorldTestCase
{
    public function testAFeedIsIssuedAndItsTokenIsNotKept(): void
    {
        $show = $this->world->podcast();
        $this->world->clock->modify('+500000 microseconds');
        $issued = $this->world->feeds->issue($show->id, 'Ada');
        self::assertSame([$show->id, 'Ada'], [$issued->podcast, $issued->subscriber]);
        self::assertMatchesRegularExpression('#^https://site\.example/podcasts/show/private/[A-Za-z0-9_-]{43}/feed\.xml$#', $issued->url);
        $token = basename(\dirname($issued->url));

        $told = $this->world->dispatcher->flush();
        self::assertEquals([new PrivateFeedIssued($show->id, 'Ada')], $told);
        self::assertStringNotContainsString($token, serialize([$told, $this->world->entityManager->getConnection()->fetchAllAssociative('SELECT * FROM '.PrivateFeed::TABLE)]));
        self::assertEquals(new DateTimeImmutable(World::NOW), $this->world->feedRows->ofSubscriber('Ada')[0]->issuedAt ?? null);
        self::assertTrue($this->world->feeds->opens($show, $token));
        $this->expectExceptionObject(NotFound::of('podcast'));
        $this->world->feeds->issue('01a2afb6-1e0b-7b55-88f5-c554316961c1', 'Ada');
    }

    public function testAnotherFeedTakesThePlaceOfTheFirst(): void
    {
        $show = $this->world->podcast();
        $first = $this->world->token();
        $second = $this->world->token();
        $other = $this->world->token('Ada');
        self::assertSame([false, true, true], array_map(fn (string $token): bool => $this->world->feeds->opens($show, $token), [$first, $second, $other]));
        self::assertSame(2, $this->world->rows(PrivateFeed::TABLE));
        self::assertRefused(Refusal::Subscriber, fn (): IssuedFeed => $this->world->feeds->issue($show->id, "a\u{200D}b"));
    }

    public function testATokenOpensOnlyItsPodcastWhileItsHolderIsASubscriber(): void
    {
        $show = $this->world->podcast();
        $token = $this->world->token();
        self::assertFalse($this->world->feeds->opens($this->world->podcast('other'), $token));

        foreach (['', 'short', strrev($token), $token.'a', substr($token, 0, 42).'!'] as $wrong) {
            self::assertFalse($this->world->feeds->opens($show, $wrong));
        }

        $this->world->ended = ['ada'];
        self::assertFalse($this->world->feeds->opens($show, $token));
        $this->world->ended = [];
        self::assertTrue($this->world->feeds->opens($show, $token));

        $renewed = $this->world->privateFeeds(new TokenHasher('another key, as long as it must be', World::KEY));
        $dropped = $this->world->privateFeeds(new TokenHasher('another key, as long as it must be'));
        self::assertSame([true, false], [$renewed->opens($show, $token), $dropped->opens($show, $token)]);

        $withoutPort = new PrivateFeeds($this->world->feedRows, $this->world->podcastRows, new TokenHasher(World::KEY), $this->world->urls, $this->world->clock);
        $this->world->ended = ['ada'];
        self::assertTrue($withoutPort->opens($show, $token));
        self::assertSame('bob', $withoutPort->issue($show->id, 'bob')->subscriber);
        self::assertSame(1, $withoutPort->revokeAll('bob'));
    }

    public function testAFeedIsRevoked(): void
    {
        $show = $this->world->podcast();
        $other = $this->world->podcast('other');
        $tokens = [$this->world->token(), $this->world->token('ada', 'other'), $this->world->token('bob')];
        $this->world->dispatcher->flush();
        self::assertSame([true, true, false], [$this->world->feeds->has(strtoupper($show->id), 'ada'), $this->world->feeds->has($other->id, 'ada'), $this->world->feeds->has($show->id, 'Ada')]);

        self::assertFalse($this->world->feeds->has($other->id, 'bob'));

        self::assertTrue($this->world->feeds->revoke(strtoupper($show->id), 'ada'));
        self::assertEquals([new PrivateFeedRevoked($show->id, 'ada')], $this->world->dispatcher->flush());
        self::assertSame([false, true, true], [$this->world->feeds->opens($show, $tokens[0]), $this->world->feeds->opens($other, $tokens[1]), $this->world->feeds->opens($show, $tokens[2])]);
        self::assertFalse($this->world->feeds->revoke($show->id, 'ada'));

        $this->world->token();
        $this->world->dispatcher->flush();
        self::assertSame(2, $this->world->feeds->revokeAll('ada'));
        self::assertCount(2, $this->world->dispatcher->flush());
        self::assertSame([0, 1], [$this->world->feeds->revokeAll('ada'), $this->world->rows(PrivateFeed::TABLE)]);
    }

    public function testTheFeedsOfAPersonAreListedFromTheOldest(): void
    {
        $this->world->token();
        $this->world->clock->modify('-1 hour');
        $this->world->token('ada', 'other');
        self::assertSame([$this->world->podcast('other')->id, $this->world->podcast()->id], array_map(static fn (PrivateFeed $feed): string => $feed->podcast, $this->world->feedRows->ofSubscriber('ada')));
    }

    /**
     * The server gave the locks to another transaction.
     */
    public function testALostRaceIsRunAgain(): void
    {
        $show = $this->world->podcast();
        $connection = $this->world->entityManager->getConnection();
        $native = $connection->getNativeConnection();
        self::assertInstanceOf(Sqlite::class, $native);
        $races = 0;
        $native->createFunction('lost', static function () use (&$races): int {
            return ++$races;
        });
        $connection->executeStatement("CREATE TRIGGER race BEFORE INSERT ON phil_podcast_private_feed WHEN lost() = 1 BEGIN SELECT RAISE(ABORT, 'database is locked'); END");
        $issued = $this->world->feeds->issue($show->id, 'ada');

        self::assertSame([2, 1, 0], [$races, $this->world->rows(PrivateFeed::TABLE), $connection->getTransactionNestingLevel()]);
        self::assertTrue($this->world->feeds->opens($show, basename(\dirname($issued->url))));
    }

    public function testTheFeedsOfAPersonAreExportedAndErased(): void
    {
        $show = $this->world->podcast();
        $this->world->token();
        $this->world->clock->modify('+1 hour');
        $this->world->token('ada', 'other');
        $this->world->token('bob');
        $this->world->dispatcher->flush();

        $privacy = new PodcastPrivacy($this->world->feedRows, $this->world->dispatcher);
        $ada = DataSubject::fromString('ada');

        self::assertSame('podcast', $privacy->module()->value);
        self::assertSame(['private_feeds' => [['podcast' => $show->id, 'issued_at' => '2027-03-20T12:00:00+00:00'], ['podcast' => $this->world->podcast('other')->id, 'issued_at' => '2027-03-20T13:00:00+00:00']]], $privacy->export($ada));

        $privacy->erase($ada);
        self::assertEquals([new PrivateFeedRevoked($show->id, 'ada'), new PrivateFeedRevoked($this->world->podcast('other')->id, 'ada')], $this->world->dispatcher->flush());
        self::assertSame([], $privacy->export($ada));
        $privacy->erase($ada);
        self::assertSame([], $this->world->dispatcher->flush());
        self::assertFalse($this->world->feedRows->remove('01a2afb6-1e0b-7b55-88f5-c554316961c1'));
        self::assertSame(1, $this->world->rows(PrivateFeed::TABLE));
        $odd = DataSubject::fromString("a\u{200D}b");
        self::assertSame([], $privacy->export($odd));
        $privacy->erase($odd);
        new PodcastPrivacy($this->world->feedRows)->erase(DataSubject::fromString('bob'));
        self::assertSame(0, $this->world->rows(PrivateFeed::TABLE));
    }
}
