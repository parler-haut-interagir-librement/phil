<?php

declare(strict_types=1);

namespace Phil\DddBundle\Tests\Functional\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\DddBundle\Infrastructure\Doctrine\IdentifierType;
use Phil\DddBundle\Infrastructure\Doctrine\IdentifierTypesPass;
use Phil\DddBundle\Infrastructure\Doctrine\TypedColumnsPass;
use Phil\DddBundle\PhilDddBundle;
use Phil\DddBundle\Tests\Functional\Doctrine\App\DoctrineKernel;
use Phil\DddBundle\Tests\Functional\Doctrine\App\Domain\Model\Ticket;
use Phil\DddBundle\Tests\Functional\Doctrine\App\Domain\TicketId;
use Phil\DddBundle\Tests\Functional\Doctrine\App\Domain\VenueId;
use Phil\DddBundle\Tests\Functional\FunctionalTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The identifier columns of an application with DoctrineBundle: no `type` in the mapping, one type per identifier
 * class, and the class of each column checked on the way in.
 */
#[CoversClass(IdentifierTypesPass::class)]
#[CoversClass(TypedColumnsPass::class)]
#[CoversClass(PhilDddBundle::class)]
final class IdentifierColumnsTest extends KernelTestCase
{
    #[Override]
    protected static function getKernelClass(): string
    {
        return DoctrineKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        FunctionalTestCase::skipWithoutEventDispatcher();
        self::bootKernel();
    }

    public function testAColumnWithoutTypeMapsToTheTypeOfItsIdentifierClass(): void
    {
        $metadata = $this->entityManager()->getClassMetadata(Ticket::class);

        self::assertSame(TicketId::class, $metadata->getFieldMapping('id')->type);
        self::assertSame(VenueId::class, $metadata->getFieldMapping('venue')->type);
        self::assertSame('string', $metadata->getFieldMapping('note')->type);
    }

    public function testEachIdentifierClassHasItsOwnTypeOnTheConnection(): void
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);
        $types = $connection->getConfiguration()->getTypeProvider();

        $ticket = $types->get(TicketId::class);
        $venue = $types->get(VenueId::class);

        self::assertInstanceOf(IdentifierType::class, $ticket);
        self::assertInstanceOf(IdentifierType::class, $venue);
        self::assertSame(TicketId::class, $ticket->identifierClass());
        self::assertSame(VenueId::class, $venue->identifierClass());
    }

    public function testATicketIsStoredAndReadBack(): void
    {
        $entityManager = $this->entityManager();
        new SchemaTool($entityManager)->createSchema($entityManager->getMetadataFactory()->getAllMetadata());
        $ticket = new Ticket(TicketId::generate(), VenueId::generate(), 'front row');

        $entityManager->persist($ticket);
        $entityManager->flush();
        $entityManager->clear();

        $stored = $entityManager->find(Ticket::class, $ticket->id);
        self::assertInstanceOf(Ticket::class, $stored);
        self::assertTrue($ticket->id->equals($stored->id));
        self::assertInstanceOf(VenueId::class, $stored->venue);
        self::assertTrue($ticket->venue?->equals($stored->venue));
    }

    /**
     * The type named by its identifier class, as a query names it: a valid UUIDv7 of another class is refused.
     */
    public function testAnIdentifierOfAnotherClassIsRefusedByTheType(): void
    {
        $entityManager = $this->entityManager();
        new SchemaTool($entityManager)->createSchema($entityManager->getMetadataFactory()->getAllMetadata());

        $this->expectException(InvalidType::class);

        $entityManager->getConnection()->insert('Ticket', ['id' => VenueId::generate()], ['id' => TicketId::class]);
    }

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }
}
