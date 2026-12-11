<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\Configuration;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\AuditBundle\Application\AuditTrail;
use Phil\AuditBundle\Application\Contract\ActorResolver;
use Phil\AuditBundle\Application\PayloadValue;
use Phil\AuditBundle\Domain\Chain\AuditRow;
use Phil\AuditBundle\Domain\Chain\Subject;
use Phil\AuditBundle\Domain\Commitment\Commitment;
use Phil\AuditBundle\Infrastructure\Doctrine\EntityChangeListener;
use Phil\AuditBundle\Tests\Unit\Fixture\Day;
use Phil\AuditBundle\Tests\Unit\Fixture\Entity\Account;
use Phil\AuditBundle\Tests\Unit\Fixture\Entity\Level;
use Phil\AuditBundle\Tests\Unit\Fixture\Entity\Note;
use Phil\AuditBundle\Tests\Unit\Fixture\InMemoryAuditRows;
use Phil\AuditBundle\Tests\Unit\Fixture\JsonSerializer;
use Phil\AuditBundle\Tests\Unit\Fixture\KeptValues;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;
use Stringable;
use Symfony\Component\Clock\MockClock;

#[CoversClass(EntityChangeListener::class)]
#[CoversClass(PayloadValue::class)]
final class EntityChangesTest extends TestCase
{
    private InMemoryAuditRows $rows;

    private KeptValues $keeper;

    private EntityChangeListener $listener;

    private EntityManager $manager;

    #[Override]
    protected function setUp(): void
    {
        $this->rows = new InMemoryAuditRows();
        $this->keeper = new KeptValues();
        $actors = new class implements ActorResolver {
            #[Override]
            public function current(): string
            {
                return 'acct-9';
            }
        };
        $this->listener = new EntityChangeListener(new AuditTrail($this->rows, new JsonSerializer(), new MockClock()), 'entities', ['updatedAt'], $actors, $this->keeper);
        $this->manager = $this->manager($this->listener);
    }

    public function testACreationRecordsTheNewValuesAndCommitsThePersonalOnes(): void
    {
        $account = new Account('Ada');
        $account->email = 'ada@example.org';
        $account->nickname = 'countess';
        $account->updatedAt = new DateTimeImmutable('2026-12-11 10:00:00');
        $account->level = Level::Gold;
        $account->tags = ['math'];
        $account->address->city = 'London';
        $account->birthYear = 1815;

        $this->manager->persist($account);
        $this->manager->persist(new Note('not audited'));
        $this->manager->flush();

        $rows = $this->rows('entities');
        self::assertCount(1, $rows);
        self::assertSame('entity.account.created', $rows[0]->facts->action);
        self::assertSame('acct-9', $rows[0]->facts->actor);
        self::assertEquals(Subject::of('account', (string) $account->id), $rows[0]->facts->subject);

        $payload = $this->payload($rows[0]);
        self::assertSame('Ada', $payload['name.new']);
        self::assertSame('gold', $payload['level.new']);
        self::assertSame('["math"]', $payload['tags.new']);
        self::assertNull($payload['sponsor.new']);
        self::assertNull($payload['phone.new'], 'A personal value that is null has nothing to hide.');
        self::assertArrayNotHasKey('name.old', $payload, 'A creation has no old values.');
        self::assertArrayNotHasKey('nickname.new', $payload, '#[AuditIgnore]');
        self::assertArrayNotHasKey('updatedAt.new', $payload, 'Ignored by the configuration.');
        self::assertStringNotContainsString('ada@example.org', $rows[0]->payload);
        self::assertStringNotContainsString('London', $rows[0]->payload);

        self::assertSame(['1:email.new', '1:birthYear.new', '1:address.city.new'], array_keys($this->keeper->kept));
        self::assertSame('1815', $this->keeper->kept['1:birthYear.new'][1], 'A value is kept as the string it was committed on.');
        [$salt, $value] = $this->keeper->kept['1:email.new'];
        self::assertSame('ada@example.org', $value);
        self::assertIsString($payload['email.new']);
        self::assertTrue(Commitment::fromBytes((string) hex2bin($payload['email.new']))->matches($salt, 'ada@example.org'));
        self::assertSame('London', $this->keeper->kept['1:address.city.new'][1]);
    }

    public function testAnUpdateRecordsTheOldAndTheNewValues(): void
    {
        $sponsor = new Account('Charles');
        $account = new Account('Ada');
        $account->email = 'ada@example.org';

        $this->manager->persist($sponsor);
        $this->manager->persist($account);
        $this->manager->flush();

        $account->name = 'Ada Lovelace';
        $account->email = 'ada@lovelace.org';
        $account->sponsor = $sponsor;
        $account->call('555-0100');

        $this->manager->flush();

        $rows = $this->rows('entities');
        self::assertCount(3, $rows);
        self::assertSame('entity.account.updated', $rows[2]->facts->action);
        self::assertSame((string) $account->id, $rows[2]->facts->subject?->id);

        $payload = $this->payload($rows[2]);
        self::assertSame(['Ada', 'Ada Lovelace'], [$payload['name.old'], $payload['name.new']]);
        self::assertSame([null, 'account:'.$sponsor->id], [$payload['sponsor.old'], $payload['sponsor.new']]);
        self::assertNull($payload['phone.old']);
        self::assertSame(['ada@example.org', 'ada@lovelace.org', '555-0100'], [$this->keeper->kept['3:email.old'][1], $this->keeper->kept['3:email.new'][1], $this->keeper->kept['3:phone.new'][1]]);
        self::assertNotSame($payload['email.old'], $payload['email.new']);
        self::assertCount(8, $payload);
    }

    public function testTheActionIsCutToSixtyFourCharacters(): void
    {
        $account = new Account('Ada');
        $account->auditType = str_repeat('a', 60);

        $this->manager->persist($account);
        $this->manager->flush();

        self::assertSame('entity.'.str_repeat('a', 57), $this->rows('entities')[0]->facts->action);
    }

    public function testAnUpdateOfIgnoredFieldsOrOfACollectionRecordsNothing(): void
    {
        $friend = new Account('Mary');
        $account = new Account('Ada');
        $this->manager->persist($friend);
        $this->manager->persist($account);
        $this->manager->flush();

        $account->nickname = 'countess';
        $account->updatedAt = new DateTimeImmutable();

        $this->manager->flush();
        $account->friends = new ArrayCollection([$friend]);
        $this->manager->flush();

        self::assertCount(2, $this->rows('entities'));
    }

    public function testADeletionNamesTheRecordItRemoved(): void
    {
        $account = new Account('Ada');
        $this->manager->persist($account);
        $this->manager->flush();

        $id = (string) $account->id;

        $this->manager->remove($account);
        $this->manager->flush();

        $rows = $this->rows('entities');
        self::assertSame('entity.account.deleted', $rows[1]->facts->action);
        self::assertSame($id, $rows[1]->facts->subject?->id);
        self::assertSame([], $this->payload($rows[1]));
    }

    public function testAFailedFlushLeavesNothingBehind(): void
    {
        $failing = new class {
            public bool $fail = true;

            public function onFlush(OnFlushEventArgs $event): void
            {
                if ($this->fail) {
                    $this->fail = false;

                    throw new RuntimeException('The database went away.');
                }
            }
        };
        $this->manager->getEventManager()->addEventListener([Events::onFlush], $failing);

        $this->manager->persist(new Account('Lost'));

        try {
            $this->manager->flush();
            self::fail('The flush should have failed.');
        } catch (RuntimeException) {
        }

        $this->listener->reset();
        $this->listener->postFlush();
        self::assertSame([], $this->rows->rows('entities'), 'Reset drops what a failed flush collected.');

        $manager = $this->manager($this->listener);
        $manager->persist(new Account('Kept'));
        $manager->flush();

        $this->listener->postFlush();

        $rows = $this->rows('entities');
        self::assertCount(1, $rows, 'A new flush starts from nothing, and its rows are written once.');
        self::assertSame('Kept', $this->payload($rows[0])['name.new']);
    }

    public function testWithoutKeeperNorActorTheSaltIsDropped(): void
    {
        $listener = new EntityChangeListener(new AuditTrail($this->rows, new JsonSerializer(), new MockClock()), 'entities');
        $manager = $this->manager($listener);
        $account = new Account('Ada');
        $account->email = 'ada@example.org';
        $account->updatedAt = new DateTimeImmutable('2026-12-11 10:00:00.5', new DateTimeZone('-05:00'));

        $manager->persist($account);
        $manager->flush();

        $rows = $this->rows('entities');
        self::assertNull($rows[0]->facts->actor);
        self::assertSame('2026-12-11T10:00:00.500000-05:00', $this->payload($rows[0])['updatedAt.new']);
        $commitment = $this->payload($rows[0])['email.new'];
        self::assertIsString($commitment);
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/D', $commitment);
        self::assertSame([], $this->keeper->kept);
    }

    public function testAValueIsWrittenAsThePayloadHoldsIt(): void
    {
        $stringable = new class implements Stringable {
            #[Override]
            public function __toString(): string
            {
                return 'uuid-1';
            }
        };
        $account = new Account('Ada');
        $account->id = 7;

        self::assertSame([null, true, 3, 1.5, 'text'], [PayloadValue::of(null), PayloadValue::of(true), PayloadValue::of(3), PayloadValue::of(1.5), PayloadValue::of('text')]);
        self::assertSame('2026-12-11T10:00:00.000000+00:00', PayloadValue::of(new DateTimeImmutable('2026-12-11 10:00:00+00:00')));
        self::assertSame('gold', PayloadValue::of(Level::Gold));
        self::assertSame('Monday', PayloadValue::of(Day::Monday));
        self::assertSame('account:7', PayloadValue::of($account));
        self::assertSame('uuid-1', PayloadValue::of($stringable));
        self::assertSame('{"a":"é/b"}', PayloadValue::of(['a' => 'é/b']));
        self::assertNull(PayloadValue::of(new stdClass()));
    }

    /**
     * @return list<AuditRow>
     */
    private function rows(string $segment): array
    {
        return iterator_to_array($this->rows->rows($segment), false);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(AuditRow $row): array
    {
        /** @var array<string, mixed> */
        return json_decode($row->payload, true, flags: \JSON_THROW_ON_ERROR);
    }

    private function manager(EntityChangeListener $listener): EntityManager
    {
        $config = new Configuration();
        $config->setMetadataDriverImpl(new AttributeDriver([\dirname(__DIR__).'/Fixture/Entity']));
        $config->enableNativeLazyObjects(true);

        $manager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $config);
        $manager->getEventManager()->addEventListener([Events::onFlush, Events::postFlush], $listener);
        new SchemaTool($manager)->createSchema($manager->getMetadataFactory()->getAllMetadata());

        return $manager;
    }
}
