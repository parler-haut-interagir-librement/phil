<?php

declare(strict_types=1);

namespace Phil\LibraryBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Phil\LibraryBundle\Domain\Model\Copy;
use Phil\LibraryBundle\Domain\Model\Loan;
use Phil\LibraryBundle\Domain\Model\Title;
use Phil\LibraryBundle\Domain\Status\TitleKind;
use Phil\LibraryBundle\Domain\ValueObject\Record;
use Phil\LibraryBundle\Infrastructure\Doctrine\DoctrineLoanRepository;
use Phil\LibraryBundle\Infrastructure\Privacy\LoanHistoryPrivacy;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Infrastructure\Testing\AssertsRawErasure;
use Phil\PrivacyBundle\Infrastructure\Testing\PersonalColumns;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The erasure of a member on the tables of the library, on SQLite in memory, read in the raw rows.
 */
#[CoversClass(LoanHistoryPrivacy::class)]
#[CoversClass(DoctrineLoanRepository::class)]
final class RawErasureTest extends TestCase
{
    use AssertsRawErasure;

    public function testTheErasureLeavesTheMemberOnNoLoan(): void
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 3).'/src/Domain/Model'], true);
        $configuration->enableNativeLazyObjects(true);

        $manager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $configuration);
        new SchemaTool($manager)->createSchema($manager->getMetadataFactory()->getAllMetadata());
        $now = new DateTimeImmutable('2026-11-13 15:00:00 UTC');
        $title = Title::catalogue(new Record(TitleKind::Game, 'Azul'), $now);
        $first = Copy::of($title, 'G-1', $now);
        $second = Copy::of($title, 'G-2', $now);

        foreach ([$title, $first, $second] as $entity) {
            $manager->persist($entity);
        }

        $loans = new DoctrineLoanRepository($manager);
        $loans->save(Loan::lend($first, 'card-ada', $now->modify('+14 days'), $now));

        $returned = Loan::lend($second, 'card-8', $now->modify('+14 days'), $now);
        $returned->giveBack($now);

        $loans->save($returned);
        self::assertCount(1, $loans->ofMember('card-8', 10), 'the loans of a member, over or not');
        self::assertSame([], $loans->ofMember('card-8', 10, true), 'the open ones only');

        $manager->clear();
        $connection = $manager->getConnection();
        $held = $loans->ofMember('card-ada', 1)[0];

        self::assertErasureLeavesNoPersonalValue(
            $connection,
            new LoanHistoryPrivacy($loans),
            DataSubject::fromString('card-ada'),
            PersonalColumns::named(Loan::TABLE.'.member', Loan::TABLE, ['member'], ['member' => 'card-ada']),
        );
        self::assertFalse($manager->contains($held), 'a loan read before the erasure still names its member');
        self::assertSame([null, 'card-8'], $connection->fetchFirstColumn('SELECT member FROM '.Loan::TABLE.' ORDER BY member IS NOT NULL, member'), 'the loan stays as a count of the copy');
    }
}
