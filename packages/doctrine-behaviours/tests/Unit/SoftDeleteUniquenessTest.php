<?php

declare(strict_types=1);

namespace Phil\DoctrineBehaviours\Tests\Unit;

use DateTimeImmutable;
use Doctrine\Common\EventManager;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManager;
use Override;
use Phil\DoctrineBehaviours\SoftDeletedFilter;
use Phil\DoctrineBehaviours\SoftDeleteListener;
use Phil\DoctrineBehaviours\SoftDeletes;
use Phil\DoctrineBehaviours\Tests\Unit\Fixtures\Database;
use Phil\DoctrineBehaviours\Tests\Unit\Fixtures\Entity\Member;
use Phil\DoctrineBehaviours\Tests\Unit\Fixtures\Entity\Subscriber;
use Phil\DoctrineBehaviours\Tests\Unit\Fixtures\MutableBlame;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * What a soft-deleted row still holds on SQLite: its unique constraints, and its place in the identity map, where
 * `find()` serves it past the filter.
 */
#[CoversClass(SoftDeleteListener::class)]
#[CoversClass(SoftDeletedFilter::class)]
#[CoversClass(SoftDeletes::class)]
final class SoftDeleteUniquenessTest extends TestCase
{
    private MockClock $clock;

    private EntityManager $manager;

    #[Override]
    protected function setUp(): void
    {
        $this->clock = new MockClock(new DateTimeImmutable('2026-12-01 10:00 UTC'));
        $this->manager = Database::entityManager($this->clock, new MutableBlame());
    }

    public function testASoftDeletedRowBlocksASignUpWithTheSameAddress(): void
    {
        $this->softDeleted(new Member('m1', 'ada@example.com'));

        self::assertSame([], $this->manager->getRepository(Member::class)->findBy(['email' => 'ada@example.com']), 'hidden from the queries');
        self::assertFalse($this->signsUp(new Member('m2', 'ada@example.com')), 'yet its address is taken');
    }

    public function testTheSignUpPassesOnceTheDeletedRowIsErased(): void
    {
        $member = $this->softDeleted(new Member('m1', 'ada@example.com'));
        $member->erase();

        $this->manager->flush();

        self::assertTrue($this->signsUp(new Member('m2', 'ada@example.com')));
        self::assertSame('erased-m1@invalid', $this->manager->getConnection()->fetchOne("SELECT email FROM member WHERE id = 'm1' AND deleted_at IS NOT NULL"));
    }

    public function testTheSignUpPassesOnceTheDeletedRowIsPurged(): void
    {
        $member = $this->softDeleted(new Member('m1', 'ada@example.com'));
        new SoftDeletes($this->manager, $this->clock)->purge($member);

        self::assertTrue($this->signsUp(new Member('m2', 'ada@example.com')));
        self::assertSame(['m2'], $this->manager->getConnection()->fetchFirstColumn('SELECT id FROM member'));
    }

    public function testAPartialUniqueIndexLeavesTheDeletedRowsOut(): void
    {
        $this->manager->getConnection()->executeStatement('CREATE UNIQUE INDEX uniq_subscriber_live_email ON subscriber (email) WHERE deleted_at IS NULL');
        $this->softDeleted(new Subscriber('s1', 'ada@example.com'));

        self::assertTrue($this->signsUp(new Subscriber('s2', 'ada@example.com')), 'a deleted row is out of the index');
        self::assertFalse($this->signsUp(new Subscriber('s3', 'ada@example.com')), 'two live rows are not');
    }

    public function testFindServesASoftDeletedEntityFromTheIdentityMap(): void
    {
        $member = $this->softDeleted(new Member('m1', 'ada@example.com'));

        self::assertSame($member, $this->manager->find(Member::class, 'm1'), 'the entity stays managed, and find() reads the identity map first');
        self::assertTrue($this->manager->find(Member::class, 'm1')?->isDeleted());
        self::assertNull($this->manager->getRepository(Member::class)->findOneBy(['id' => 'm1']), 'a query applies the filter');

        $this->manager->clear();
        self::assertNull($this->manager->find(Member::class, 'm1'), 'once the identity map is cleared');
    }

    /**
     * @template T of Member|Subscriber
     *
     * @param T $entity
     *
     * @return T
     */
    private function softDeleted(Member|Subscriber $entity): Member|Subscriber
    {
        $this->manager->persist($entity);
        $this->manager->flush();
        $this->manager->remove($entity);
        $this->manager->flush();

        self::assertTrue($entity->isDeleted());

        return $entity;
    }

    /**
     * Whether a new account is written. A refused flush closes the entity manager: the test goes on with a new one on
     * the same database.
     */
    private function signsUp(Member|Subscriber $entity): bool
    {
        try {
            $this->manager->persist($entity);
            $this->manager->flush();

            return true;
        } catch (UniqueConstraintViolationException) {
            $events = $this->manager->getEventManager();
            self::assertInstanceOf(EventManager::class, $events);
            $this->manager = new EntityManager($this->manager->getConnection(), $this->manager->getConfiguration(), $events);
            $this->manager->getFilters()->enable(SoftDeletedFilter::NAME);

            return false;
        }
    }
}
