<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Unit\Infrastructure\Doctrine;

use ArrayObject;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\Common\EventManager;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\PersistentCollection;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\Persistence\ManagerRegistry;
use Override;
use Phil\TenancyBundle\Application\TenantContext;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Phil\TenancyBundle\Infrastructure\Doctrine\ActiveTenantFilter;
use Phil\TenancyBundle\Infrastructure\Doctrine\DoctrineTenantActivation;
use Phil\TenancyBundle\Infrastructure\Doctrine\TenantScopedState;
use Phil\TenancyBundle\Infrastructure\Doctrine\TenantWriteGuard;
use Phil\TenancyBundle\Infrastructure\Exception\UnwrittenTenantWork;
use Phil\TenancyBundle\Tests\Unit\Infrastructure\Doctrine\Fixture\Switching\Gift;
use Phil\TenancyBundle\Tests\Unit\Infrastructure\Doctrine\Fixture\Switching\Member;
use Phil\TenancyBundle\Tests\Unit\Infrastructure\Doctrine\Fixture\Switching\Note;
use Phil\TenancyBundle\Tests\Unit\Infrastructure\Doctrine\Fixture\Switching\Purchase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Stringable;

/**
 * An entity manager of Doctrine on a database in memory: `ana`, whom both tenants share, holds R-1 and R-2 in retail
 * and W-1 in wholesale, and has one favourite in each.
 */
#[CoversClass(TenantScopedState::class)]
#[CoversClass(DoctrineTenantActivation::class)]
#[CoversClass(UnwrittenTenantWork::class)]
final class TenantScopedStateTest extends TestCase
{
    private EntityManagerInterface $manager;

    private TenantContext $context;

    /** @var ArrayObject<int, string> */
    private ArrayObject $warnings;

    #[Override]
    protected function setUp(): void
    {
        $this->manager = $this->manager();
        new SchemaTool($this->manager)->createSchema($this->manager->getMetadataFactory()->getAllMetadata());

        $ana = new Member('ana');
        $purchases = [new Purchase('R-1', 'retail', $ana), new Gift('R-2', 'retail', $ana), new Purchase('W-1', 'wholesale', $ana)];
        $ana->favourites = new ArrayCollection([$purchases[0], $purchases[2]]);

        foreach ([$ana, ...$purchases, new Note('n-1', $purchases[0]), new Note('n-2', member: $ana)] as $entity) {
            $this->manager->persist($entity);
        }

        $this->manager->flush();
        $this->manager->clear();
        $this->manager->getFilters()->enable(ActiveTenantFilter::NAME);

        $this->warnings = new ArrayObject();
        $logger = new class($this->warnings) extends AbstractLogger {
            /** @param ArrayObject<int, string> $warnings */
            public function __construct(private readonly ArrayObject $warnings)
            {
            }

            #[Override]
            public function log(mixed $level, string|Stringable $message, array $context = []): void
            {
                TestCase::assertSame('warning', $level);
                TestCase::assertIsString($context['work'] ?? null);
                $this->warnings->append(strtr((string) $message, ['{work}' => $context['work']]));
            }
        };
        $this->context = new TenantContext([$this->activation($logger, $this->manager)]);
        $this->context->enter(TenantId::fromString('retail'));
    }

    public function testACollectionOfASharedEntityFollowsTheTenant(): void
    {
        $ana = $this->ana();
        self::assertSame(['R-1', 'R-2'], $this->ids($ana->purchases));
        self::assertSame(['R-1'], $this->ids($ana->favourites));
        self::assertCount(1, $ana->notes);

        $this->wholesale(function () use ($ana): void {
            self::assertTrue($this->manager->contains($ana));
            self::assertTrue($this->loaded($ana->notes), 'a collection of shared entities stays loaded');
            self::assertSame(['W-1'], $this->ids($ana->purchases));
            self::assertSame(['W-1'], $this->ids($ana->favourites));
        });

        self::assertSame(['R-1', 'R-2'], $this->ids($ana->purchases));
        self::assertSame(['R-1'], $this->ids($ana->favourites));
    }

    public function testAFlushUnderTheNextTenantTouchesNothingOfTheTenantBefore(): void
    {
        $ana = $this->ana();
        $this->ids($ana->purchases);
        $this->ids($ana->favourites);

        $this->wholesale(function () use ($ana): void {
            $ana->name = 'Ana';
            $this->manager->flush();
        });

        self::assertSame('Ana', $this->manager->getConnection()->fetchOne('SELECT name FROM member'));
        self::assertSame(['R-1', 'R-2', 'W-1'], $this->column('SELECT id FROM purchase ORDER BY id'));
        self::assertSame(['R-1', 'W-1'], $this->column('SELECT purchase_id FROM member_favourite ORDER BY purchase_id'));
    }

    /**
     * Adding to a collection does not load it: the snapshot of the tenant before would be taken for rows to delete.
     */
    public function testAnAdditionUnderTheNextTenantKeepsTheLinksOfTheTenantBefore(): void
    {
        $ana = $this->ana();
        $this->ids($ana->favourites);

        $this->wholesale(function () use ($ana): void {
            $added = new Purchase('W-2', 'wholesale', $ana);
            $this->manager->persist($added);
            $ana->favourites->add($added);
            $this->manager->flush();
        });

        self::assertSame(['R-1', 'W-1', 'W-2'], $this->column('SELECT purchase_id FROM member_favourite ORDER BY purchase_id'));
    }

    public function testACollectionChangedSinceTheLastFlushRefusesTheChangeOfTenant(): void
    {
        $ana = $this->ana();
        $gift = $this->manager->find(Purchase::class, 'R-2');
        self::assertInstanceOf(Gift::class, $gift);
        $ana->favourites->add($gift);
        self::assertFalse($this->loaded($ana->favourites), 'changed without being loaded');

        $this->assertRefused(\sprintf('The collection "%s::$favourites" holds tenant-scoped entities and has changed since the last flush: flush the entity manager before entering another tenant.', Member::class));

        self::assertTrue($this->manager->contains($gift));
        $this->manager->flush();
        self::assertSame(['R-1', 'R-2', 'W-1'], $this->column('SELECT purchase_id FROM member_favourite ORDER BY purchase_id'));
        $this->wholesale(static function (): void {});
    }

    /**
     * Doctrine deletes the rows of a collection the entity no longer holds, whatever took its place.
     */
    public function testACollectionReplacedSinceTheLastFlushRefusesTheChangeOfTenant(): void
    {
        $this->ana()->favourites = new ArrayCollection();

        $this->assertRefused(\sprintf('The collection "%s::$favourites" holds tenant-scoped entities', Member::class));
    }

    /**
     * The entities before it, a reference not loaded among them, are not the last looked at.
     */
    public function testACollectionChangedBehindAReferenceNotLoadedRefusesTheChangeOfTenant(): void
    {
        $this->manager->persist(new Member('bob'));
        $this->manager->getReference(Member::class, 'eve');
        $this->ana()->favourites = new ArrayCollection();

        $this->assertRefused(\sprintf('The collection "%s::$favourites" holds tenant-scoped entities', Member::class));
    }

    public function testACollectionOfASharedEntityNotInsertedYetRefusesTheChangeOfTenant(): void
    {
        $bob = new Member('bob');
        $this->manager->persist($bob);
        $this->wholesale(static function (): void {});

        $purchase = $this->manager->find(Purchase::class, 'R-1');
        self::assertInstanceOf(Purchase::class, $purchase);
        $bob->favourites->add($purchase);

        $this->assertRefused(\sprintf('The collection "%s::$favourites" holds tenant-scoped entities', Member::class));
    }

    public function testAnInsertionBehindATenantScopedEntityRefusesTheChangeOfTenant(): void
    {
        $purchase = $this->manager->find(Purchase::class, 'R-1');
        self::assertInstanceOf(Purchase::class, $purchase);
        $purchase->notes->add($note = new Note('n-3', $purchase));
        $this->manager->persist($note);

        $this->assertRefused(\sprintf('An entity "%s" waits to be inserted behind a tenant-scoped entity that the change of tenant detaches: flush the entity manager before entering another tenant.', Note::class));

        self::assertTrue($this->manager->contains($purchase));
        self::assertTrue($this->manager->contains($note));
        $this->manager->flush();
        self::assertSame(['n-1', 'n-2', 'n-3'], $this->column('SELECT id FROM note ORDER BY id'));
    }

    /**
     * Neither an entity not loaded nor one Doctrine does not manage hides the insertion behind the others, whose
     * collection may be indexed by a field.
     */
    public function testAnInsertionIsFoundBesideEntitiesWithNothingBehindThem(): void
    {
        $purchase = $this->manager->find(Purchase::class, 'R-1');
        self::assertInstanceOf(Purchase::class, $purchase);
        $this->manager->getReference(Gift::class, 'R-2');

        $purchase->cover = new Note('unmanaged');
        $purchase->notes = new ArrayCollection(['third' => $note = new Note('n-3', $purchase)]);

        $this->manager->persist($note);

        $this->assertRefused(\sprintf('An entity "%s" waits', Note::class));
    }

    /**
     * It is not behind an entity the change of tenant detaches: the guard of the writes judges it when it is flushed.
     */
    public function testATenantScopedEntityNotInsertedYetStaysToBeInserted(): void
    {
        $purchase = new Purchase('W-2', 'wholesale');
        $this->manager->persist($purchase);

        $this->wholesale(function () use ($purchase): void {
            self::assertTrue($this->manager->contains($purchase));
            $this->manager->flush();
        });

        self::assertSame(['R-1', 'R-2', 'W-1', 'W-2'], $this->column('SELECT id FROM purchase ORDER BY id'));
    }

    /**
     * Doctrine cascades through an entity scheduled for deletion, and through one the first merely leads to.
     */
    public function testAnInsertionIsFoundAsFarAsTheCascadeGoes(): void
    {
        $purchase = $this->manager->find(Purchase::class, 'R-1');
        $removed = $this->manager->find(Note::class, 'n-2');
        self::assertInstanceOf(Purchase::class, $purchase);
        self::assertInstanceOf(Note::class, $removed);
        $removed->next = new Note('n-3');
        $removed->next->next = $removed;

        $purchase->cover = $removed;
        $this->manager->persist($removed->next);
        $this->manager->remove($removed);

        $this->assertRefused(\sprintf('An entity "%s" waits', Note::class));
    }

    public function testAnInsertionTheCascadeDoesNotReachDoesNotRefuseTheChangeOfTenant(): void
    {
        $purchase = $this->manager->find(Purchase::class, 'R-1');
        self::assertInstanceOf(Purchase::class, $purchase);
        $purchase->aside = new Note('n-3');
        $unmanaged = new Note('unmanaged');
        $unmanaged->next = $purchase->aside;

        $purchase->cover = $unmanaged;
        $this->manager->persist($purchase->aside);

        $this->wholesale(static function (): void {});

        self::assertTrue($this->manager->contains($purchase->aside));
    }

    /**
     * Looking for the insertions loads nothing.
     */
    public function testAnEntityNotLoadedStaysSo(): void
    {
        $reference = $this->manager->getReference(Gift::class, 'R-2');
        $member = $this->manager->getReference(Member::class, 'ana');
        self::assertNotNull($reference);
        $this->manager->persist(new Note('n-3'));

        $this->wholesale(static function (): void {});

        self::assertTrue($this->manager->isUninitializedObject($reference));
        $this->assertInstanceOf(Member::class, $member);
        self::assertTrue($this->manager->isUninitializedObject($member));
    }

    public function testCrossTenantWorkKeepsItsCollections(): void
    {
        $ana = $this->ana();
        $this->manager->getFilters()->suspend(ActiveTenantFilter::NAME);
        self::assertSame(['R-1', 'R-2', 'W-1'], $this->ids($ana->purchases));

        $this->wholesale(fn () => self::assertTrue($this->loaded($ana->purchases)));
    }

    public function testTheSameTenantAgainIsNeverRefused(): void
    {
        $ana = $this->ana();
        $replacement = new ArrayCollection();
        $ana->favourites = $replacement;

        $this->context->within(TenantId::fromString('retail'), static fn (): null => null);

        self::assertSame($replacement, $ana->favourites);
    }

    /**
     * Leaving cannot be refused: the filter closes, a warning names the work dropped, and nothing of the tenant is left
     * to the next one.
     */
    public function testLeavingDropsTheUnwrittenWorkWithAWarning(): void
    {
        $ana = $this->ana();
        $purchase = $this->manager->find(Purchase::class, 'R-1');
        self::assertInstanceOf(Purchase::class, $purchase);
        $ana->favourites = new ArrayCollection([$purchase]);
        $ana->purchases->removeElement($purchase);

        $purchase->notes->add($note = new Note('n-3', $purchase));
        $this->manager->persist($note);

        $this->context->leave();

        self::assertCount(3, $this->warnings);
        self::assertStringStartsWith('Work of the tenant left was not written: An entity "'.Note::class.'" waits', (string) $this->warnings[0]);
        self::assertStringStartsWith('Work of the tenant left was not written: The collection "'.Member::class.'::$purchases"', (string) $this->warnings[1]);
        self::assertStringStartsWith('Work of the tenant left was not written: The collection "'.Member::class.'::$favourites"', (string) $this->warnings[2]);

        $this->context->enter(TenantId::fromString('wholesale'));
        self::assertSame(['W-1'], $this->ids($ana->purchases));
        self::assertSame(['W-1'], $this->ids($ana->favourites));
    }

    public function testAnInsertionReachedTwiceIsWarnedOfOnce(): void
    {
        $purchase = $this->manager->find(Purchase::class, 'R-1');
        self::assertInstanceOf(Purchase::class, $purchase);
        $purchase->notes->add($note = new Note('n-3', $purchase));
        $purchase->cover = $note;

        $this->manager->persist($note);

        $this->context->leave();

        self::assertCount(1, $this->warnings);
    }

    public function testLeavingWithoutALoggerDropsTheUnwrittenWork(): void
    {
        $this->ana()->favourites = new ArrayCollection();

        $this->activation(null, $this->manager)->deactivate();

        self::assertNull($this->tenantOf($this->manager));
    }

    public function testTheFiltersCloseEvenWhenTheWarningFails(): void
    {
        $this->ana()->favourites = new ArrayCollection();
        $logger = self::createStub(LoggerInterface::class);
        $logger->method('warning')->willThrowException(new RuntimeException('The log is full.'));

        try {
            $this->activation($logger, $this->manager)->deactivate();
            self::fail('The failure of the logger must be reported.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('The log is full.', $runtimeException->getMessage());
        }

        self::assertNull($this->tenantOf($this->manager));
    }

    /**
     * An entity manager may already be in the tenant entered, when the activation of another one failed.
     */
    public function testAManagerAlreadyInTheTenantDoesNotHideTheWorkOfTheNext(): void
    {
        $this->ana()->favourites = new ArrayCollection();
        $first = $this->manager();
        $first->getFilters()->enable(ActiveTenantFilter::NAME);
        $this->activation(null, $first)->activate(TenantId::fromString('wholesale'));

        $this->expectException(UnwrittenTenantWork::class);

        $this->activation(null, $first, $this->manager)->assertCanActivate(TenantId::fromString('wholesale'));
    }

    public function testLeavingWithEverythingWrittenWarnsOfNothing(): void
    {
        $this->ids($this->ana()->purchases);

        $this->context->leave();

        self::assertCount(0, $this->warnings);
    }

    /**
     * @param non-empty-string $message
     */
    private function assertRefused(string $message): void
    {
        try {
            $this->wholesale(static fn (): never => self::fail('The change of tenant must be refused.'));
            self::fail('The change of tenant must be refused.');
        } catch (UnwrittenTenantWork $unwrittenTenantWork) {
            self::assertStringStartsWith($message, $unwrittenTenantWork->getMessage());
        }

        self::assertSame('retail', $this->context->current()?->value);
        self::assertSame('retail', $this->tenantOf($this->manager));
    }

    private function tenantOf(EntityManagerInterface $manager): ?string
    {
        $filter = $manager->getFilters()->getFilter(ActiveTenantFilter::NAME);
        self::assertInstanceOf(ActiveTenantFilter::class, $filter);

        return $filter->tenant();
    }

    private function activation(?LoggerInterface $logger, EntityManagerInterface ...$managers): DoctrineTenantActivation
    {
        $registry = self::createStub(ManagerRegistry::class);
        $registry->method('getManagers')->willReturn($managers);

        return new DoctrineTenantActivation($registry, $logger);
    }

    private function manager(): EntityManagerInterface
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([__DIR__.'/Fixture/Switching'], true);
        $configuration->enableNativeLazyObjects(true);
        $configuration->addFilter(ActiveTenantFilter::NAME, ActiveTenantFilter::class);

        $events = new EventManager();
        $events->addEventListener(Events::onFlush, new TenantWriteGuard());

        return new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $configuration, $events);
    }

    /**
     * @param callable(): mixed $work
     */
    private function wholesale(callable $work): void
    {
        $this->context->within(TenantId::fromString('wholesale'), $work);
    }

    private function ana(): Member
    {
        $ana = $this->manager->find(Member::class, 'ana');
        self::assertInstanceOf(Member::class, $ana);

        return $ana;
    }

    /**
     * @param Collection<int, Note>|Collection<int, Purchase> $collection
     */
    private function loaded(Collection $collection): bool
    {
        return $collection instanceof PersistentCollection && $collection->isInitialized();
    }

    /**
     * @param Collection<int, Purchase> $collection
     *
     * @return list<string>
     */
    private function ids(Collection $collection): array
    {
        return array_values(array_map(static fn (Purchase $purchase): string => $purchase->id, $collection->toArray()));
    }

    /**
     * @return list<mixed>
     */
    private function column(string $sql): array
    {
        return $this->manager->getConnection()->fetchFirstColumn($sql);
    }
}
