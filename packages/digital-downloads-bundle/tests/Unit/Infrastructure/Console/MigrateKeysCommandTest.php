<?php

declare(strict_types=1);

namespace Phil\DigitalDownloadsBundle\Tests\Unit\Infrastructure\Console;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Override;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\DigitalDownloads\Doctrine\DbalEntitlementStore;
use Phil\DigitalDownloads\Doctrine\DownloadTables;
use Phil\DigitalDownloads\Doctrine\KeyMigration;
use Phil\DigitalDownloads\Entitlement;
use Phil\DigitalDownloadsBundle\Application\Recipient;
use Phil\DigitalDownloadsBundle\Infrastructure\Console\MigrateKeysCommand;
use Phil\DigitalDownloadsBundle\Tests\Unit\Fixture\FixedRecipients;
use Phil\DigitalDownloadsBundle\Tests\Unit\Fixture\InMemoryOrders;
use Phil\Money\Currency;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;

#[CoversClass(MigrateKeysCommand::class)]
final class MigrateKeysCommandTest extends TestCase
{
    private Connection $connection;

    private DbalEntitlementStore $store;

    private InMemoryOrders $orders;

    #[Override]
    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (DownloadTables::configure(Schema::editor()->create(), $this->connection->getDatabasePlatform())->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->connection->executeStatement($sql);
        }

        $this->store = new DbalEntitlementStore($this->connection);
        $this->orders = new InMemoryOrders();
    }

    public function testWithoutForceItOnlySaysWhatItWouldMove(): void
    {
        $this->right('a', 'zoe@example.org', 'o1');
        $recipients = new FixedRecipients(['o1' => new Recipient('Zoe@example.org')]);

        [$code, $output] = $this->migrate($recipients);

        self::assertSame(Command::SUCCESS, $code);
        self::assertStringContainsString('1 rights would move; run again with --force to move them.', $output);
        self::assertSame('zoe@example.org', $this->store->find('a')?->email);
        self::assertSame([['o1', 'customer-7']], $recipients->asked, 'the customer of the order is given');
    }

    public function testAnOrderWhoseBuyerHasNoAddressStays(): void
    {
        $this->right('a', 'zoe@example.org', 'o1');

        [$code, $output] = $this->migrate(new FixedRecipients([]), force: true);

        self::assertSame(Command::SUCCESS, $code);
        self::assertStringContainsString('1 orders give no address of their key', $output);
        self::assertSame('zoe@example.org', $this->store->find('a')?->email);
    }

    public function testWithForceTheRightsMove(): void
    {
        $this->right('a', 'zoe@example.org', 'o1');
        $this->right('b', 'ada@example.org', 'free:0123');

        [$code, $output] = $this->migrate(new FixedRecipients(['o1' => new Recipient('Zoe@example.org')]), force: true);

        self::assertSame(Command::SUCCESS, $code);
        self::assertStringContainsString('1 rights moved.', $output);
        self::assertStringContainsString('1 orders give no address of their key', $output);
        self::assertStringNotContainsString('shared', $output);
        self::assertSame('Zoe@example.org', $this->store->find('a')?->email);
        self::assertSame('ada@example.org', $this->store->find('b')?->email);
    }

    public function testAKeyTwoMailboxesShareIsListedAndTheCommandFails(): void
    {
        $this->right('a', 'zoe@example.org', 'o1');
        $this->right('b', 'zoe@example.org', 'o2');

        [$code, $output] = $this->migrate(new FixedRecipients(['o1' => new Recipient('Zoe@example.org'), 'o2' => new Recipient('zoe@example.org')]), force: true);

        self::assertSame(Command::FAILURE, $code);
        self::assertStringContainsString('shared by two mailboxes or more', $output);
        self::assertStringContainsString('zoe@example.org: Zoe@example.org, zoe@example.org', $output);
        self::assertStringContainsString('0 rights moved.', $output);
        self::assertStringNotContainsString('give no address', $output);
        self::assertSame('zoe@example.org', $this->store->find('a')?->email);
        self::assertSame('phil:digital-downloads:migrate-keys', MigrateKeysCommand::NAME);
    }

    /**
     * @return array{int, string}
     */
    private function migrate(FixedRecipients $recipients, ?bool $force = null): array
    {
        $output = new BufferedOutput();
        $command = new MigrateKeysCommand(new KeyMigration($this->connection), $this->orders, $recipients);
        $io = new SymfonyStyle(new ArrayInput([]), $output);

        return [null === $force ? $command($io) : $command($io, $force), $output->fetch()];
    }

    private function right(string $id, string $email, string $order): void
    {
        if (!str_starts_with($order, 'free:')) {
            $placed = Order::open($order, Currency::of('CAD'));
            $placed->assignCustomer('customer-7');
            $this->orders->add($placed);
        }

        $this->store->add(new Entitlement($id, $email, $order, 'guide', ['book'], null, new DateTimeImmutable('2026-12-05 10:00:00', new DateTimeZone('UTC'))));
    }
}
