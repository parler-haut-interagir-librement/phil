<?php

declare(strict_types=1);

namespace Phil\DoctrineBehaviours\Tests\Unit;

use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\Schema\Index\IndexedColumn;
use Doctrine\ORM\Cache;
use Doctrine\ORM\Decorator\EntityManagerDecorator;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityNotFoundException;
use InvalidArgumentException;
use Override;
use Phil\DoctrineBehaviours\CorrectionWindow;
use Phil\DoctrineBehaviours\ListedPersonalFields;
use Phil\DoctrineBehaviours\PersonalFieldPolicy;
use Phil\DoctrineBehaviours\RefuseVersionRestore;
use Phil\DoctrineBehaviours\Tests\Unit\Fixtures\Database;
use Phil\DoctrineBehaviours\Tests\Unit\Fixtures\Entity\Message;
use Phil\DoctrineBehaviours\Tests\Unit\Fixtures\Entity\Profile;
use Phil\DoctrineBehaviours\Tests\Unit\Fixtures\MutableBlame;
use Phil\DoctrineBehaviours\Tests\Unit\Fixtures\ReversingCipher;
use Phil\DoctrineBehaviours\Version\RecordVersion;
use Phil\DoctrineBehaviours\Versions;
use Phil\DoctrineBehaviours\VersionStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Clock\MockClock;

/**
 * A record edited in place: what it held is kept under its number, with its author, and never lost to another edit.
 */
#[CoversClass(CorrectionWindow::class)]
#[CoversClass(Versions::class)]
#[CoversClass(VersionStore::class)]
#[CoversClass(RecordVersion::class)]
final class RevisionTest extends TestCase
{
    private EntityManager $manager;

    private Versions $versions;

    private VersionStore $store;

    #[Override]
    protected function setUp(): void
    {
        $clock = new MockClock('2026-12-30 10:00 UTC');
        $this->manager = Database::entityManager($clock, new MutableBlame('signed-in'));
        $this->versions = new Versions($this->manager, $clock, new RefuseVersionRestore());
        $this->store = new VersionStore($this->manager);
    }

    public function testTheFormerStateIsKeptWithItsAuthor(): void
    {
        $message = $this->message('m1');
        $version = $this->versions->revise($message, $this->write($message, 'Two', 'mod'));

        self::assertSame([1, ['text' => 'One'], 'ada', '2026-12-30 10:00'], [$version?->number(), $version?->state(), $version?->createdBy(), $version?->frozenAt()->format('Y-m-d H:i')]);
        $this->versions->revise($message, $this->write($message, 'Three', 'ada'));
        $this->manager->clear();

        $message = $this->manager->find(Message::class, 'm1');
        self::assertInstanceOf(Message::class, $message);
        self::assertSame(['Three', 3, false], [$message->text, $message->versionNumber(), $message->isVersionFrozen()]);
        self::assertSame([[2, 'mod', 'Two'], [1, 'ada', 'One']], $this->kept($message));
    }

    public function testNothingIsKeptOfTheSameStateNorWhenTheChangeSaysSo(): void
    {
        $message = $this->message('m1');

        self::assertNull($this->versions->revise($message, $this->write($message, 'One', 'mod')));
        self::assertNull($this->versions->revise($message, $this->write($message, 'Two', 'ada', false)));
        $this->manager->clear();
        $message = $this->manager->find(Message::class, 'm1');
        self::assertInstanceOf(Message::class, $message);
        self::assertSame(['Two', 1, []], [$message->text, $message->versionNumber(), $this->kept($message)]);
    }

    public function testAnAuthorNobodyKnowsIsWhoeverIsSignedIn(): void
    {
        $message = $this->message('m1', null);

        self::assertSame('signed-in', $this->versions->revise($message, $this->write($message, 'Two', 'mod'))?->createdBy());

        $profile = new Profile('p', 'Ada');
        $this->manager->persist($profile);
        $this->manager->flush();
        self::assertSame('signed-in', $this->versions->revise($profile, static function () use ($profile): bool {
            $profile->name = 'Grace';

            return true;
        })?->createdBy());
    }

    public function testAVersionFrozenBeforeStandsForTheFormerState(): void
    {
        $message = $this->message('m1');
        $this->versions->freeze($message);

        self::assertNull($this->versions->revise($message, $this->write($message, 'One', 'mod')));
        self::assertSame([1, true], [$message->versionNumber(), $message->isVersionFrozen()]);
        self::assertNull($this->versions->revise($message, $this->write($message, 'Two', 'mod', false)));
        self::assertSame([2, false], [$message->versionNumber(), $message->isVersionFrozen()]);
        self::assertSame(['One'], array_column($this->kept($message), 2));

        $unheard = new EntityManager($this->manager->getConnection(), $this->manager->getConfiguration());
        $versions = new Versions($unheard, new MockClock(), new RefuseVersionRestore());
        $message = $unheard->find(Message::class, 'm1');
        self::assertInstanceOf(Message::class, $message);
        $versions->freeze($message);
        $versions->revise($message, $this->write($message, 'Three', 'mod'));
        self::assertSame([3, false], [$message->versionNumber(), $message->isVersionFrozen()], 'without VersionListener too');
    }

    public function testThePersonalFieldsFollowTheirPolicyUnderTheFormerNumber(): void
    {
        $profile = new Profile('p', 'Ada', 'ada@example.org');
        $this->manager->persist($profile);
        $this->manager->flush();

        $cipher = new ReversingCipher('reverse.v1', 'key');
        $versions = new Versions($this->manager, new MockClock(), new RefuseVersionRestore(), new ListedPersonalFields([Profile::class => ['name']]), PersonalFieldPolicy::Encrypt, $cipher);
        $version = $versions->revise($profile, static function () use ($profile): bool {
            $profile->name = 'Grace';

            return true;
        });

        self::assertSame([Versions::SEALED => $cipher->seal('"Ada"', 'phil_record_version.v2|reverse.v1|profile|p|1|name'), Versions::ALGORITHM => 'reverse.v1'], $version?->state()['name']);
    }

    public function testARefusedChangeRollsBackAndLeavesTheManagerOpen(): void
    {
        $message = $this->message('m1');

        try {
            $this->versions->revise($message, static fn (): bool => throw new RuntimeException('Refused.'));
            self::fail('The exception of the change is given back.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('Refused.', $runtimeException->getMessage());
        }

        self::assertSame([true, false], [$this->manager->isOpen(), $this->manager->getConnection()->isTransactionActive()]);
        self::assertNotNull($this->versions->revise($message, $this->write($message, 'Two', 'ada')));
        self::assertFalse($this->manager->getConnection()->isTransactionActive());
    }

    public function testARecordDeletedMeanwhileIsNotChanged(): void
    {
        $message = $this->message('m1');
        $this->manager->getConnection()->executeStatement('DELETE FROM message');

        $this->expectException(EntityNotFoundException::class);
        $this->expectExceptionMessageIsOrContains('m1');
        $this->versions->revise($message, static fn (): bool => self::fail('Nothing is left to change.'));
    }

    public function testTheRecordIsReadAgainSoThatTheTextOfAnotherEditIsKept(): void
    {
        $message = $this->message('m1');
        $this->manager->getConnection()->update('message', ['text' => 'Meanwhile', 'author' => 'mod', 'version_number' => 4], ['id' => 'm1']);
        $message->text = 'Never flushed';

        $this->versions->revise($message, $this->write($message, 'Mine', 'ada'));
        self::assertSame([[4, 'mod', 'Meanwhile']], $this->kept($message));
        self::assertSame(5, $message->versionNumber());
    }

    public function testTheHistoryIsReadPageAfterPage(): void
    {
        $message = $this->message('m1');
        $this->versions->revise($other = $this->message('m2'), $this->write($other, 'Autre', 'ada'));

        foreach (['Two', 'Three', 'Four', 'Five'] as $text) {
            $this->versions->revise($message, $this->write($message, $text, 'ada'));
        }

        $numbers = fn (int $limit, ?int $before): array => array_map(static fn (RecordVersion $version): int => $version->number(), $this->versions->list($message, max(1, $limit), null === $before ? null : max(1, $before)));
        self::assertSame([4, 3], $numbers(2, null));
        $this->versions->revise($message, $this->write($message, 'Six', 'ada'));
        self::assertSame([2, 1], $numbers(2, 3), 'an edit meanwhile shifts nothing');
        self::assertSame([], $numbers(2, 1));
    }

    public function testTheVersionsOfAnAuthorAreIndexed(): void
    {
        $columns = [];

        foreach ($this->manager->getConnection()->createSchemaManager()->introspectTableIndexesByUnquotedName(RecordVersion::TABLE) as $index) {
            $columns[$index->getObjectName()->toString()] = array_map(static fn (IndexedColumn $column): string => $column->getColumnName()->toString(), $index->getIndexedColumns());
        }

        self::assertContains(['"subject_table"', '"created_by"'], $columns);
        self::assertContains(['"subject_table"', '"updated_by"'], $columns);
    }

    public function testTheVersionsMoveToTheRecordThatReplacesAnother(): void
    {
        [$message, $other, $new] = [$this->message('m1'), $this->message('m2'), $this->message('m3')];
        $this->versions->revise($message, $this->write($message, 'Two', 'ada'));
        $this->versions->revise($message, $this->write($message, 'Three', 'ada'));
        $this->versions->revise($other, $this->write($other, 'Two', 'ada'));

        $loaded = $this->versions->get($message, 1);
        $this->versions->move($message, $new);

        self::assertNotNull($loaded);
        self::assertFalse($this->manager->contains($loaded));
        self::assertSame([[], [2, 1], 1], [$this->kept($message), array_column($this->kept($new), 0), \count($this->kept($other))]);
        $this->manager->refresh($new);
        self::assertSame(3, $new->versionNumber());

        $this->versions->move($this->message('m4'), $new);
        self::assertSame(3, $new->versionNumber());
    }

    public function testTheVersionsOfManyRecords(): void
    {
        [$first, $second] = [$this->message('m1'), $this->message('m2', 'Ada')];
        $this->message('m3');
        $profile = new Profile('m1', 'Ada');
        $this->manager->persist($profile);
        $this->manager->flush();

        $this->versions->freeze($profile);

        foreach ([$first, $first, $second] as $index => $message) {
            $this->versions->revise($message, $this->write($message, 'Edit '.$index, 'ada'));
        }

        $numbers = fn (): array => array_map(static fn (array $versions): array => array_map(static fn (RecordVersion $version): array => [$version->number(), $version->createdBy()], $versions), $this->store->of(Message::class, ['m1', 'm2', 'm3']));
        self::assertEquals(['m1' => [[2, 'ada'], [1, 'ada']], 'm2' => [[1, 'Ada']]], $numbers());
        self::assertSame([], $this->store->of(Message::class, []));

        self::assertSame(2, $this->store->reattribute(Message::class, 'ada', 'ghost'));
        self::assertEquals(['m1' => [[2, 'ghost'], [1, 'ghost']], 'm2' => [[1, 'Ada']]], $numbers());
        self::assertSame(['Ada', 'ghost', 'ghost', 'signed-in'], $this->manager->getConnection()->fetchFirstColumn('SELECT updated_by FROM phil_record_version ORDER BY updated_by'));

        self::assertSame(2, $this->store->delete(Message::class, ['m1', 'm3']));
        self::assertEquals(['m2' => [[1, 'Ada']]], $numbers());
        self::assertTrue($this->versions->isFrozen($profile, 1), 'the versions of another class stay');
    }

    public function testTheCacheRegionOfTheVersionsIsEvicted(): void
    {
        $evicted = [];
        $cache = self::createStub(Cache::class);
        $cache->method('evictEntityRegion')->willReturnCallback(static function (string $class) use (&$evicted): void {
            $evicted[] = $class;
        });
        $cached = new class($this->manager, $cache) extends EntityManagerDecorator {
            public function __construct(EntityManagerInterface $wrapped, private readonly Cache $cache)
            {
                parent::__construct($wrapped);
            }

            #[Override]
            public function getCache(): Cache
            {
                return $this->cache;
            }
        };

        new VersionStore($cached)->delete(Message::class, ['m1']);
        self::assertSame([RecordVersion::class], $evicted);

        $evicted = [];
        new Versions($cached, new MockClock(), new RefuseVersionRestore())->move($this->message('m1'), $this->message('m2'));
        self::assertContains(RecordVersion::class, $evicted);
    }

    public function testMoreRecordsThanABatchHolds(): void
    {
        $ids = array_map(static fn (int $id): string => 'm'.$id, range(1, 501));

        foreach ($ids as $id) {
            $this->manager->persist(new RecordVersion('message', $id, 1, ['text' => 'One'], new DateTimeImmutable('2026-12-30 UTC')));
        }

        $this->manager->flush();

        self::assertCount(501, $this->store->of(Message::class, $ids));
        self::assertSame(501, $this->store->delete(Message::class, $ids));
    }

    public function testTheWindowOfTheCorrections(): void
    {
        $at = new DateTimeImmutable('2026-12-30 10:00:00 UTC');

        self::assertSame([true, false], [new CorrectionWindow()->covers($at, $at->modify('+299 seconds')), new CorrectionWindow()->covers($at, $at->modify('+300 seconds'))]);
        self::assertFalse(new CorrectionWindow(0)->covers($at, $at));
        self::assertTrue(new CorrectionWindow(86400)->covers($at, $at->modify('+86399 seconds')));

        foreach ([-1, 86401] as $seconds) {
            try {
                new CorrectionWindow($seconds);
                self::fail('A window lasts 0 to 86400 seconds.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame(\sprintf('A correction window lasts 0 to 86400 seconds, not %d.', $seconds), $exception->getMessage());
            }
        }
    }

    private function message(string $id, ?string $author = 'ada'): Message
    {
        $message = new Message($id, 'One', $author);
        $this->manager->persist($message);
        $this->manager->flush();

        return $message;
    }

    /**
     * @return Closure(): bool
     */
    private function write(Message $message, string $text, string $author, bool $keep = true): Closure
    {
        return static function () use ($message, $text, $author, $keep): bool {
            $message->text = $text;
            $message->author = $author;

            return $keep;
        };
    }

    /**
     * @return list<array{int, ?string, mixed}>
     */
    private function kept(Message $message): array
    {
        return array_map(static fn (RecordVersion $version): array => [$version->number(), $version->createdBy(), $version->state()['text']], $this->versions->list($message));
    }
}
