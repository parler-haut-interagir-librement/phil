<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Tests\Integration;

use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Tools\SchemaValidator;
use Override;
use Phil\LocaleBundle\Infrastructure\Doctrine\DoctrineAccountLocaleRepository;
use Phil\LocaleBundle\Tests\Unit\Fixture\Accounts;
use Phil\LocaleDimensions\Locale;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * The accounts' languages on a real server, read from the environment.
 */
abstract class ServerAccountsTestCase extends TestCase
{
    protected EntityManager $entityManager;

    private DoctrineAccountLocaleRepository $accounts;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    #[Override]
    protected function setUp(): void
    {
        $this->entityManager = Accounts::entityManager(Accounts::connect($this->url()));
        Accounts::createTable($this->entityManager);
        $this->accounts = new DoctrineAccountLocaleRepository($this->entityManager);
    }

    #[Override]
    protected function tearDown(): void
    {
        // Nothing was opened for a test skipped without its server.
        if (isset($this->entityManager)) {
            $this->entityManager->getConnection()->close();
        }
    }

    public function testTheTableIsTheOneOfTheMapping(): void
    {
        // The server is shared with the tests of other packages, whose tables no mapping here declares.
        $this->entityManager->getConnection()->getConfiguration()->setSchemaAssetsFilter(static fn (string $name): bool => 1 === preg_match('/^(public\.)?phil_locale_account$/', $name));

        self::assertTrue(new SchemaValidator($this->entityManager)->schemaInSyncWithMetadata());
    }

    /**
     * By case, by accent and by a space at the end, which `utf8mb4_bin` ignores.
     */
    public function testAccountsThatLookAlikeStayApart(): void
    {
        $this->save('ann', 'fr');
        $this->save('Ann', 'en');
        $this->save('änn', 'es');
        self::assertSame(['fr', 'en', 'es', null], array_map($this->accounts->localeOf(...), ['ann', 'Ann', 'änn', 'ann ']));

        $this->accounts->forget('ann ');
        $this->save('ann ', 'de');
        self::assertSame('fr', $this->accounts->localeOf('ann'));

        $this->accounts->forget('ann');
        self::assertSame([null, 'en', 'es'], array_map($this->accounts->localeOf(...), ['ann', 'Ann', 'änn']));
    }

    public function testAnIdentifierNoRowCanHoldIsNoError(): void
    {
        foreach (["ann\0", "ann\xE9", str_repeat('é', 192)] as $account) {
            $this->save($account, 'fr');
            self::assertNull($this->accounts->localeOf($account));
            $this->accounts->forget($account);
        }

        $this->save(str_repeat('é', 191), 'fr');
        self::assertSame('fr', $this->accounts->localeOf(str_repeat('é', 191)));
    }

    /**
     * The row was there already: PostgreSQL aborts a transaction in which a statement failed, save for a savepoint.
     */
    public function testASecondChoiceInATransactionOfTheApplication(): void
    {
        $connection = $this->entityManager->getConnection();
        $this->save('ann', 'fr');
        $connection->beginTransaction();
        $this->save('ann', 'en');
        $this->save('bob', 'fr');
        $connection->commit();

        self::assertSame(['en', 'fr'], array_map($this->accounts->localeOf(...), ['ann', 'bob']));
        self::assertTrue($this->entityManager->isOpen());
    }

    /**
     * Two first choices of one account: the insert of the second waits for the first, then becomes an update.
     */
    public function testTwoFirstChoicesAtOnce(): void
    {
        $monorepo = \dirname(__DIR__, 4).'/vendor/autoload.php';
        $script = \sprintf(
            'require $argv[1]; new %s(%s::entityManager(%2$s::connect($argv[2])))->save("ann", %s::fromString("en"));',
            DoctrineAccountLocaleRepository::class,
            Accounts::class,
            Locale::class,
        );
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();
        $this->save('ann', 'fr');
        $second = new Process([\PHP_BINARY, '-r', $script, '--', is_file($monorepo) ? $monorepo : \dirname(__DIR__, 2).'/vendor/autoload.php', $this->url()]);
        $second->start();
        usleep(400_000);
        self::assertTrue($second->isRunning(), 'The second choice did not wait.');
        $connection->commit();

        self::assertSame(0, $second->wait(), $second->getErrorOutput());
        self::assertSame('en', $this->accounts->localeOf('ann'));
    }

    private function save(string $account, string $locale): void
    {
        $this->accounts->save($account, Locale::fromString($locale));
    }

    private function url(): string
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $this->variable()));
        }

        return $url;
    }
}
