<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Unit\Infrastructure\KeyManagement;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\Persistence\ObjectManager;
use Phil\TenancyBundle\Infrastructure\Exception\MisconfiguredTenantScope;
use Phil\TenancyBundle\Infrastructure\KeyManagement\TenantEncryptedColumns;
use Phil\TenancyBundle\Tests\Unit\Infrastructure\KeyManagement\Fixture\ConflictLate\SharedLate;
use Phil\TenancyBundle\Tests\Unit\Infrastructure\KeyManagement\Fixture\Entity\JoinedChild;
use Phil\TenancyBundle\Tests\Unit\Infrastructure\KeyManagement\Fixture\Entity\JoinedRoot;
use Phil\TenancyBundle\Tests\Unit\Infrastructure\KeyManagement\Fixture\Entity\SharedNote;
use Phil\TenancyBundle\Tests\Unit\Infrastructure\KeyManagement\Fixture\Entity\TenantCard;
use Phil\TenancyBundle\Tests\Unit\Infrastructure\KeyManagement\Fixture\Entity\TenantNote;
use Phil\TenancyBundle\Tests\Unit\Infrastructure\KeyManagement\Fixture\EntityManagers;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

#[CoversClass(TenantEncryptedColumns::class)]
#[CoversClass(MisconfiguredTenantScope::class)]
final class TenantEncryptedColumnsTest extends TestCase
{
    public function testTheKeysNamedByTheColumnsOfATenantScopedEntityAreCovered(): void
    {
        $columns = $this->columns();

        self::assertTrue($columns->covers('note.title'));
        self::assertTrue($columns->covers('note.signature'), 'The column inherited from a mapped superclass.');
        self::assertTrue($columns->covers('note.secret'), 'The private column of a mapped superclass.');
        self::assertTrue($columns->covers('card.street'), 'The column of an embedded object.');
        self::assertFalse($columns->covers('shared.title'));
        self::assertFalse($columns->covers('unknown'));
    }

    public function testTheScopeSymfonyDerivesFromTheColumnIsCovered(): void
    {
        $columns = $this->columns();

        self::assertTrue($columns->covers($this->derived('tenant_note', 'body')));
        self::assertFalse($columns->covers($this->derived('shared_note', 'body')));
        self::assertFalse($columns->covers($this->derived('tenant_note', 'label')), 'A column in the clear has no data key.');
    }

    public function testTheColumnAJoinedChildInheritsHasTheScopeOfTheTableOfTheRoot(): void
    {
        $columns = $this->columns();

        self::assertTrue($columns->covers($this->derived('joined_root', 'code')));
        self::assertFalse($columns->covers($this->derived('joined_child', 'code')));
    }

    public function testTheEncryptedFieldsOfEachTenantScopedEntity(): void
    {
        $columns = $this->columns();

        self::assertEqualsCanonicalizing(['signature', 'secret', 'body', 'title'], $columns->fieldsOf(TenantNote::class));
        self::assertSame(['code', 'address.street'], $columns->fieldsOf(JoinedRoot::class));
        self::assertSame(['code', 'address.street'], $columns->fieldsOf(JoinedChild::class), 'The embedded column of the root, seen from the child.');
        self::assertSame(['address.street'], $columns->fieldsOf(TenantCard::class));
        self::assertSame([], $columns->fieldsOf(SharedNote::class));
    }

    public function testAKeyNamedByAColumnOfATenantAndByAColumnEveryTenantSharesIsRefused(): void
    {
        $columns = $this->columns([__DIR__.'/Fixture/Entity', __DIR__.'/Fixture/Conflict']);

        $this->expectException(MisconfiguredTenantScope::class);
        $this->expectExceptionMessageIsOrContains('The encryption key "note.title" is named by a column of the tenant-scoped entity "'.TenantNote::class.'" and by a column of "');
        $columns->covers('note.title');
    }

    public function testAKeyNamedByALaterColumnOfASharedEntityIsRefusedToo(): void
    {
        $columns = $this->columns([__DIR__.'/Fixture/Entity', __DIR__.'/Fixture/ConflictLate']);

        $this->expectException(MisconfiguredTenantScope::class);
        $this->expectExceptionMessageIsOrContains('and by a column of "'.SharedLate::class.'"');
        $columns->covers('note.title');
    }

    public function testTheMetadataIsReadOnce(): void
    {
        $manager = EntityManagers::of([__DIR__.'/Fixture/Entity']);
        $registry = $this->createMock(ManagerRegistry::class);
        $registry->expects($this->once())->method('getManagers')->willReturn([$manager]);
        $columns = new TenantEncryptedColumns($registry);

        $columns->covers('note.title');
        $columns->fieldsOf(TenantNote::class);
    }

    public function testAnObjectManagerOtherThanTheOrmIsSkipped(): void
    {
        $registry = self::createStub(ManagerRegistry::class);
        $registry->method('getManagers')->willReturn([self::createStub(ObjectManager::class), EntityManagers::of([__DIR__.'/Fixture/Entity'])]);

        self::assertTrue(new TenantEncryptedColumns($registry)->covers('note.title'));
    }

    public function testTheColumnsAreKeptFromOneProcessToTheNext(): void
    {
        $cache = new ArrayAdapter();
        self::assertTrue(new TenantEncryptedColumns($this->registry(EntityManagers::of([__DIR__.'/Fixture/Entity'])), $cache, 'build1')->covers('note.title'));

        $doctrine = $this->createMock(ManagerRegistry::class);
        $doctrine->expects(self::never())->method('getManagers');
        $next = new TenantEncryptedColumns($doctrine, $cache, 'build1');

        self::assertTrue($next->covers('note.title'));
        self::assertFalse($next->covers('shared.title'));
        self::assertSame(['address.street'], $next->fieldsOf(TenantCard::class));
        self::assertSame([], $next->fieldsOf(SharedNote::class));
        self::assertTrue($cache->hasItem('phil_tenancy.encrypted_columns.build1'));
    }

    public function testANewContainerReadsTheMappingAgain(): void
    {
        $cache = new ArrayAdapter();
        $before = self::createStub(ManagerRegistry::class);
        $before->method('getManagers')->willReturn([]);
        self::assertFalse(new TenantEncryptedColumns($before, $cache, 'build1')->covers('note.title'));

        self::assertTrue(new TenantEncryptedColumns($this->registry(EntityManagers::of([__DIR__.'/Fixture/Entity'])), $cache, 'build2')->covers('note.title'));
    }

    public function testARefusedMappingIsNeverKept(): void
    {
        $cache = new ArrayAdapter();

        for ($process = 1; $process <= 2; ++$process) {
            $columns = new TenantEncryptedColumns($this->registry(EntityManagers::of([__DIR__.'/Fixture/Entity', __DIR__.'/Fixture/Conflict'])), $cache);

            try {
                $columns->covers('note.title');
                self::fail('The mapping was not refused.');
            } catch (MisconfiguredTenantScope) {
                self::assertFalse($cache->hasItem('phil_tenancy.encrypted_columns.'));
            }
        }
    }

    /**
     * @param list<string> $directories
     */
    private function columns(array $directories = [__DIR__.'/Fixture/Entity']): TenantEncryptedColumns
    {
        return new TenantEncryptedColumns($this->registry(EntityManagers::of($directories)));
    }

    private function registry(EntityManagerInterface $manager): ManagerRegistry
    {
        $registry = self::createStub(ManagerRegistry::class);
        $registry->method('getManagers')->willReturn(['default' => $manager]);

        return $registry;
    }

    private function derived(string $table, string $column): string
    {
        return 'orm:'.hash('sha256', serialize([null, $table, $column]));
    }
}
