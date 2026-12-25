<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\ManyToOneAssociationMapping;
use Phil\ClassifiedsBundle\Domain\AdQuery;
use Phil\ClassifiedsBundle\Domain\Exception\UnknownAd;
use Phil\ClassifiedsBundle\Domain\Exception\UnknownResponse;
use Phil\ClassifiedsBundle\Domain\Model\Ad;
use Phil\ClassifiedsBundle\Domain\Model\AdResponse;
use Phil\ClassifiedsBundle\Domain\PriceKind;
use Phil\ClassifiedsBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\ClassifiedsBundle\Infrastructure\Doctrine\DoctrineAdRepository;
use Phil\ClassifiedsBundle\Infrastructure\Doctrine\DoctrineAdResponseRepository;
use Phil\ClassifiedsBundle\Tests\Unit\Fixture\AssertsRefusal;
use Phil\ClassifiedsBundle\Tests\Unit\Fixture\World;
use Phil\Listings\Location;
use Phil\Listings\Response;
use Phil\Listings\ResponseId;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DoctrineAdRepository::class)]
#[CoversClass(DoctrineAdResponseRepository::class)]
#[CoversClass(BinaryKeysListener::class)]
#[CoversClass(Ad::class)]
#[CoversClass(AdResponse::class)]
final class DoctrineRepositoriesTest extends TestCase
{
    use AssertsRefusal;

    /**
     * An underscore and a percent sign are characters of an identifier, not wildcards of the search.
     */
    public function testTheReportsOfOneMemberAreForgotten(): void
    {
        $world = new World(reportsToHide: 100);
        $world->ad('ad-1');
        $world->ad('ad-2');

        foreach (['a_b', 'axb', 'a_bc', 'za_b'] as $reporter) {
            $world->ads->report(World::id('ad-1'), World::member($reporter));
        }

        $world->ads->report(World::id('ad-2'), World::member('axb'));
        self::assertSame(['ad-1'], World::ids($world->repository->reportedBy(World::member('a_b'))));
        self::assertSame(1, $world->repository->forgetReporter(World::member('a_b')));
        self::assertSame(0, $world->repository->forgetReporter(World::member('a_b')));
        self::assertSame([false, true, true, true], array_map($world->stored('ad-1')->isReportedBy(...), ['a_b', 'axb', 'a_bc', 'za_b']));
        self::assertSame(['ad-1'], World::ids($world->repository->reportedBy(World::member('za_b'))));
        self::assertSame(['ad-1', 'ad-2'], World::ids($world->repository->reportedBy(World::member('axb'))));
        $world->ads->report(World::id('ad-2'), World::member('a_b'));
        self::assertSame([0], array_keys($world->repository->reportedBy(World::member('a_b'))));
        self::assertSame(1, $world->repository->forgetReporter(World::member('a_b')));
        self::assertSame(2, $world->repository->forgetReporter(World::member('axb')));
        self::assertSame([], $world->stored('ad-2')->listing()->reporters);
        self::assertFalse($world->stored('ad-2')->isReportedBy(''));
    }

    /**
     * What another process wrote since the ad was read is kept.
     */
    public function testAReportSentMeanwhileIsKept(): void
    {
        $world = new World();
        $world->ad();
        $world->ads->report(World::id('ad-1'), World::member('bob'));
        $world->entityManager->getConnection()->executeStatement("UPDATE phil_classifieds_ad SET reporters = ' bob eve '");
        $world->repository->forgetReporter(World::member('bob'));

        self::assertSame([false, true], [$world->stored()->isReportedBy('bob'), $world->stored()->isReportedBy('eve')]);
    }

    public function testAnAdDeletedMeanwhileIsUnknown(): void
    {
        $world = new World();
        $world->ad();
        $world->entityManager->getConnection()->executeStatement('DELETE FROM phil_classifieds_ad');

        self::assertThrows(UnknownAd::class, static fn (): mixed => $world->repository->change(World::id('ad-1'), static fn (Ad $ad): string => $ad->id));
        self::assertFalse($world->entityManager->getConnection()->isTransactionActive());
    }

    public function testAChangeGivesBackItsResultAndReadsTheRowAgain(): void
    {
        $world = new World();
        $ad = $world->ad();
        $world->entityManager->getConnection()->executeStatement("UPDATE phil_classifieds_ad SET title = 'Elsewhere'");

        self::assertSame('Elsewhere', $world->repository->change(World::id('ad-1'), static fn (Ad $read): string => $read->title()));
        self::assertSame('Elsewhere', $ad->title());
    }

    public function testTheResponsesLeaveWithTheirAdWithoutForeignKeys(): void
    {
        $world = new World();
        $connection = $world->entityManager->getConnection();

        foreach (['OFF', 'ON'] as $enforced) {
            $connection->executeStatement('PRAGMA foreign_keys = '.$enforced);
            $world->ad();
            $world->ad('other');
            $world->respond('bob');
            $world->respond('bob', 'other');
            $world->repository->remove();
            $world->repository->remove($world->stored());
            self::assertSame([1, 1], $world->rows());
            self::assertNull($world->repository->get(World::id('ad-1')));
            $world->repository->remove($world->stored('other'));
        }
    }

    /**
     * What a query asks of the database: never less than the search needs.
     */
    public function testTheDatabaseNarrowsTheRead(): void
    {
        $world = new World();
        $world->ad('here');
        $world->ad('mailed', content: World::content(location: Location::online()));
        $world->ad('toys', content: World::content(category: 'toys', event: 'spring', hours: [World::hours('2027-04-10 10:00', '2027-04-10 11:00')]));

        $read = static fn (AdQuery $query, int $limit = 10): array => World::ids($world->repository->visible($world->policy->kind, $query, $world->clock->now(), $limit));

        self::assertSame(['here', 'mailed', 'toys'], $read(AdQuery::of()));
        self::assertSame(['here', 'mailed'], $read(AdQuery::of(), 2));
        self::assertSame(['toys'], $read(AdQuery::of('toys')));
        self::assertSame(['toys'], $read(AdQuery::of(event: 'spring')));
        self::assertSame([], $read(AdQuery::of(prices: [PriceKind::Free])));
        self::assertSame(['here', 'mailed', 'toys'], $read(AdQuery::of(prices: [PriceKind::Free, PriceKind::Amount])));
        self::assertSame(['here', 'mailed', 'toys'], $read(AdQuery::of(area: 'ROSEMONT')));
        self::assertSame(['mailed'], $read(AdQuery::of(area: 'Verdun')));
        self::assertSame(['here', 'toys'], $read(AdQuery::of(area: 'Rosemont', byMail: false)));
        self::assertSame(['here', 'toys'], $read(AdQuery::of(byMail: false)));
        $world->travel('+30 days');
        self::assertSame([], $read(AdQuery::of()));
    }

    public function testTheOldestDormantAdsFirst(): void
    {
        $world = new World();

        foreach (['b', 'a', 'c'] as $id) {
            $world->draft($id);
            $world->travel('+'.('b' === $id ? 0 : 1).' minutes');
        }

        self::assertSame(['a', 'b', 'c'], World::ids($world->repository->dormant($world->policy->kind, $world->clock->now(), 10)));
        self::assertSame(['a', 'b'], World::ids($world->repository->dormant($world->policy->kind, $world->clock->now(), 2)));
    }

    public function testAResponseOfAnAdThatIsGoneIsNotKept(): void
    {
        $world = new World();
        $response = Response::pending(ResponseId::of('r1'), World::id('none'), World::member('bob'), $world->clock->now());

        self::assertThrows(UnknownAd::class, static fn (): bool => $world->entityManager->getConnection()->transactional(static fn (): bool => $world->answers->add($response)));
        self::assertThrows(UnknownResponse::class, static function () use ($world, $response): void {
            $world->answers->save($response);
        });
    }

    public function testTheKeysCompareByteByByteOnMySql(): void
    {
        $world = new World();

        foreach (BinaryKeysListener::FIELDS as $class => $fields) {
            $metadata = clone $world->entityManager->getClassMetadata($class);
            new BinaryKeysListener()->loadClassMetadata($this->loaded($metadata, new PostgreSQLPlatform()));
            self::assertArrayNotHasKey('collation', $metadata->getFieldMapping('id')->options ?? []);
            $metadata->getFieldMapping('id')->options = ['comment' => 'Kept'];
            new BinaryKeysListener()->loadClassMetadata($this->loaded($metadata, new MySQLPlatform()));

            foreach ($fields as $field) {
                self::assertSame(['charset' => 'utf8mb4', 'collation' => 'utf8mb4_bin'], array_diff_key($metadata->getFieldMapping($field)->options ?? [], ['comment' => 1]), $class.'::'.$field);
            }

            self::assertSame('Kept', $metadata->getFieldMapping('id')->options['comment']);
            self::assertArrayNotHasKey('collation', $metadata->getFieldMapping('status')->options ?? []);
        }

        $foreign = new ClassMetadata(self::class);
        new BinaryKeysListener()->loadClassMetadata($this->loaded($foreign, new MySQLPlatform()));
        self::assertSame([], $foreign->fieldMappings);
    }

    public function testAResponseIsSaved(): void
    {
        $world = new World();
        $world->ad();

        $response = $world->respond();
        $world->answers->save($response->response()->accept($world->clock->now()));
        $world->entityManager->flush();
        $world->entityManager->clear();

        self::assertTrue($world->answers->get(ResponseId::of('bob-ad-1'))?->permitsContact());
    }

    public function testAResponseAlwaysHasItsAd(): void
    {
        $world = new World();
        $association = $world->entityManager->getClassMetadata(AdResponse::class)->getAssociationMapping('ad');

        self::assertInstanceOf(ManyToOneAssociationMapping::class, $association);
        self::assertFalse($association->joinColumns[0]->nullable);
    }

    /**
     * @param ClassMetadata<object> $metadata
     */
    private function loaded(ClassMetadata $metadata, AbstractPlatform $platform): LoadClassMetadataEventArgs
    {
        $connection = self::createStub(Connection::class);
        $connection->method('getDatabasePlatform')->willReturn($platform);
        $entityManager = self::createStub(EntityManagerInterface::class);
        $entityManager->method('getConnection')->willReturn($connection);

        return new LoadClassMetadataEventArgs($metadata, $entityManager);
    }
}
