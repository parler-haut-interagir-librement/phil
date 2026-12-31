<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Tests\Integration;

use App\Wallet\DbalPassRegistry;
use App\Wallet\Ticket;
use App\Wallet\TicketRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Override;
use Phil\WalletPasses\Apple\AuthenticationTokens;
use Phil\WalletPasses\Apple\PassRegistry;
use Phil\WalletPasses\Test\PassRegistryContract;
use Phil\WalletPasses\Tests\Integration\App\Environment;
use Phil\WalletPasses\Tests\Integration\App\ExampleKernel;
use Phil\WalletPasses\Tests\Unit\Fixture\Archive;
use Phil\WalletPasses\Tests\Unit\Fixture\Authority;
use Phil\WalletPasses\Tests\Unit\Fixture\Passes;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;

/**
 * The registry of `doc/symfony.md` on a real server: the contract every registry passes, requests that meet in separate
 * processes, and the life of a ticket through the routes of the example.
 */
abstract class DbalPassRegistryTestCase extends PassRegistryContract
{
    private const int RACES = 8;

    private const int CHANGES = 40;

    private string $url;

    private Connection $connection;

    abstract protected function variable(): string;

    abstract protected function schema(): string;

    protected function setUp(): void
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $this->variable()));
        }

        $this->url = $url;
        $this->connection = ExampleKernel::connect($url);
        $this->createTables();
    }

    protected function tearDown(): void
    {
        if (isset($this->connection)) {
            $this->dropTables();
            $this->connection->close();
        }
    }

    public function testADeviceThatRegistersTwiceAtOnceIsNewOnce(): void
    {
        $registry = new DbalPassRegistry($this->connection, new NativeClock());
        $registry->add(Authority::TYPE, Passes::SERIAL, 'k1');

        for ($race = 0; $race < self::RACES; ++$race) {
            $device = 'device-'.$race;
            $answers = $this->race(['register', $device, Passes::SERIAL], ['register', $device, Passes::SERIAL]);
            sort($answers);

            self::assertSame(['known', 'new'], $answers);
        }

        self::assertCount(self::RACES, [...$registry->pushTokens(Authority::TYPE, Passes::SERIAL)]);
    }

    public function testNoChangeIsLostWhileOthersAreMade(): void
    {
        $registry = new DbalPassRegistry($this->connection, new NativeClock());
        $serials = ['a', 'b'];

        foreach ($serials as $serial) {
            $registry->add(Authority::TYPE, $serial, 'k1');
            $registry->register('device', 'aa', Authority::TYPE, $serial);
        }

        self::assertSame(['changed', 'changed'], $this->race(['change', 'a', (string) self::CHANGES], ['change', 'b', (string) self::CHANGES]));
        self::assertSame((string) (2 + 2 * self::CHANGES), $registry->changedSince('device', Authority::TYPE, null)?->tag);

        $numbers = $this->connection->fetchFirstColumn('SELECT change_number FROM wallet_pass ORDER BY change_number');
        self::assertCount(2, $numbers);
        self::assertNotEquals($numbers[0], $numbers[1]);
        self::assertEquals(2 + 2 * self::CHANGES, $numbers[1]);
    }

    public function testATicketLivesThroughTheRoutesOfTheExample(): void
    {
        $environment = Environment::make();
        $kernel = new ExampleKernel($environment->directory, $this->url);

        try {
            $kernel->boot();
            $tickets = $kernel->getContainer()->get(TicketRepository::class);
            self::assertInstanceOf(TicketRepository::class, $tickets);
            $ticket = new Ticket('Big Night', 'ADMIT-42', new DateTimeImmutable('2027-03-14T19:30:00-04:00'));
            $tickets->tickets[Passes::SERIAL] = $ticket;
            $registry = new DbalPassRegistry($this->connection, new NativeClock());
            $registry->add(Authority::TYPE, Passes::SERIAL, 'k2027');
            $secret = $_ENV['WALLET_TOKEN_SECRET'];
            self::assertIsString($secret);
            $token = new AuthenticationTokens(['k2027' => $secret])->tokenFor(Authority::TYPE, Passes::SERIAL, 'k2027');
            $call = static fn (string $method, string $path, string $body = '', ?string $since = null): Response => $kernel->handle(Request::create('/wallet/v1/'.$path, $method, server: ['HTTP_AUTHORIZATION' => 'ApplePass '.$token] + (null === $since ? [] : ['HTTP_IF_MODIFIED_SINCE' => $since]), content: $body));
            $registration = 'devices/d1/registrations/'.Authority::TYPE;
            $pass = 'passes/'.Authority::TYPE.'/'.Passes::SERIAL;

            self::assertSame(201, $call('POST', $registration.'/'.Passes::SERIAL, '{"pushToken":"abcd"}')->getStatusCode());
            $first = $call('GET', $pass);
            self::assertSame(200, $first->getStatusCode());
            self::assertStringContainsString('"voided":false', Archive::files((string) $first->getContent())['pass.json'] ?? '');
            $list = json_decode((string) $call('GET', $registration)->getContent(), true);
            self::assertSame(['serialNumbers' => [Passes::SERIAL], 'lastUpdated' => '1'], $list);
            self::assertSame(204, $call('GET', $registration.'?passesUpdatedSince=1')->getStatusCode());

            // Within the second of the first version: the phone still gets the second one.
            $ticket->isCancelled = true;
            $registry->markChanged(Authority::TYPE, Passes::SERIAL);
            self::assertSame(200, $call('GET', $registration.'?passesUpdatedSince=1')->getStatusCode());
            $second = $call('GET', $pass, since: $first->headers->get('Last-Modified'));
            self::assertSame(200, $second->getStatusCode());
            self::assertStringContainsString('"voided":true', Archive::files((string) $second->getContent())['pass.json'] ?? '');

            self::assertSame(200, $call('DELETE', $registration.'/'.Passes::SERIAL)->getStatusCode());
            self::assertFalse($this->connection->fetchOne('SELECT device FROM wallet_device'));
            $token = str_repeat('a', 64);
            self::assertSame(401, $kernel->handle(Request::create('/wallet/v1/'.$pass, server: ['HTTP_AUTHORIZATION' => 'ApplePass '.$token]))->getStatusCode());
        } finally {
            $kernel->shutdown();
            $environment->remove();
        }
    }

    #[Override]
    protected function createRegistry(): PassRegistry
    {
        return new DbalPassRegistry($this->connection, new NativeClock());
    }

    #[Override]
    protected function addPass(PassRegistry $registry, string $passType, string $serial, string $tokenKey): void
    {
        self::assertInstanceOf(DbalPassRegistry::class, $registry);
        $registry->add($passType, $serial, $tokenKey);
    }

    #[Override]
    protected function changePass(PassRegistry $registry, string $passType, string $serial): void
    {
        self::assertInstanceOf(DbalPassRegistry::class, $registry);
        $registry->markChanged($passType, $serial);
    }

    private function createTables(): void
    {
        $this->dropTables();

        foreach (explode(";\n", (string) file_get_contents(__DIR__.'/App/'.$this->schema().'.sql')) as $statement) {
            if ('' !== $statement) {
                $this->connection->executeStatement($statement);
            }
        }
    }

    private function dropTables(): void
    {
        foreach (['wallet_registration', 'wallet_device', 'wallet_pass', 'wallet_counter'] as $table) {
            $this->connection->executeStatement('DROP TABLE IF EXISTS '.$table);
        }
    }

    /**
     * Runs two requests at the same moment, each in its own process.
     *
     * @param list<string> ...$requests
     *
     * @return list<string> what each one answered
     */
    private function race(array ...$requests): array
    {
        $started = [];

        foreach ($requests as $request) {
            $input = new InputStream();
            $process = new Process([\PHP_BINARY, __DIR__.'/race.php', $this->url, ...$request], input: $input);
            $process->start();
            $started[] = [$process, $input];
        }

        foreach ($started as [$process]) {
            $process->waitUntil(static fn (string $type, string $output): bool => str_contains($output, 'ready'));
        }

        foreach ($started as [, $input]) {
            $input->write("\n");
            $input->close();
        }

        return array_map(static function (array $pair): string {
            $pair[0]->wait();

            return trim(str_replace('ready', '', $pair[0]->getOutput()).$pair[0]->getErrorOutput());
        }, $started);
    }
}
