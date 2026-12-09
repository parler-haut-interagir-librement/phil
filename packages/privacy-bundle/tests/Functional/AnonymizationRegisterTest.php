<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Tests\Functional;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Override;
use Phil\PrivacyBundle\Application\Contract\AnonymizationRegister;
use Phil\PrivacyBundle\Infrastructure\Console\AnonymizationCommand;
use Phil\PrivacyBundle\Infrastructure\Console\AnonymizationsCommand;
use Phil\PrivacyBundle\Infrastructure\Database\DbalAnonymizationRegister;
use Phil\PrivacyBundle\Infrastructure\Database\PrivacyTables;
use Phil\PrivacyBundle\Tests\Functional\App\RightsKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * The register of anonymizations turned on in an application: its table, and its two commands from the console.
 */
#[CoversClass(AnonymizationCommand::class)]
#[CoversClass(AnonymizationsCommand::class)]
#[CoversClass(DbalAnonymizationRegister::class)]
final class AnonymizationRegisterTest extends KernelTestCase
{
    #[Override]
    protected function setUp(): void
    {
        FunctionalTestCase::skipWithoutEventDispatcher();
        self::bootKernel();

        $connection = self::getContainer()->get('database_connection');
        self::assertInstanceOf(Connection::class, $connection);

        foreach (PrivacyTables::configure(Schema::editor()->create(), null, [PrivacyTables::ANONYMIZATIONS])->toSql($connection->getDatabasePlatform()) as $statement) {
            $connection->executeStatement($statement);
        }
    }

    #[Override]
    protected static function getKernelClass(): string
    {
        return RightsKernel::class;
    }

    /**
     * @param array<array-key, mixed> $options
     */
    #[Override]
    protected static function createKernel(array $options = []): KernelInterface
    {
        return new RightsKernel([...RightsKernel::CONFIGURATION, 'anonymization_register' => ['enabled' => true]]);
    }

    public function testALineRecordedFromTheConsoleIsInTheRegister(): void
    {
        $application = new Application(self::$kernel ?? self::bootKernel());

        $record = new CommandTester($application->find('phil:privacy:anonymization'));
        $record->execute(['--information' => 'Orders of 2025, by postal area', '--purposes' => 'Yearly sales study', '--supervisor' => 'Jane Roe', '--techniques' => 'Generalisation', '--analysed' => '-1 day']);

        self::assertSame(Command::SUCCESS, $record->getStatusCode());
        $register = self::getContainer()->get(AnonymizationRegister::class);
        self::assertInstanceOf(DbalAnonymizationRegister::class, $register);
        self::assertCount(1, $register->all());

        $list = new CommandTester($application->find('phil:privacy:anonymizations'));
        $list->execute(['--due' => true]);
        self::assertSame(Command::SUCCESS, $list->getStatusCode());
    }
}
