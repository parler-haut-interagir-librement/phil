<?php

declare(strict_types=1);

namespace Phil\DigitalDownloads\Tests\Unit\Doctrine;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Override;
use Phil\DigitalDownloads\Doctrine\DbalEntitlementStore;
use Phil\DigitalDownloads\Doctrine\DownloadTables;
use Phil\DigitalDownloads\Doctrine\KeyMigration;
use Phil\DigitalDownloads\Doctrine\KeyPlan;
use Phil\DigitalDownloads\Entitlement;
use Phil\DigitalDownloads\Exception\InvalidDownload;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

#[CoversClass(KeyMigration::class)]
#[CoversClass(KeyPlan::class)]
final class KeyMigrationTest extends TestCase
{
    private Connection $connection;

    private DbalEntitlementStore $store;

    #[Override]
    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (DownloadTables::configure(Schema::editor()->create(), $this->connection->getDatabasePlatform())->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->connection->executeStatement($sql);
        }

        $this->store = new DbalEntitlementStore($this->connection);
    }

    public function testTheRightsOfAnAddressWithCapitalsMoveToTheAddressTheShopReceived(): void
    {
        $this->right('a', 'zoe@example.org', 'o1');
        $this->right('b', 'zoe@example.org', 'o2', 'atlas');
        $this->right('c', 'ada@example.org', 'o3');
        $migration = new KeyMigration($this->connection);

        $plan = $migration->plan($this->shop(['o1' => ' Zoe@Example.ORG ', 'o2' => 'Zoe@example.org', 'o3' => 'ada@example.org']));

        self::assertSame([['a', 'zoe@example.org', 'Zoe@example.org'], ['b', 'zoe@example.org', 'Zoe@example.org']], $plan->moves);
        self::assertSame([], $plan->shared);
        self::assertSame([], $plan->unknown);
        self::assertFalse($plan->isRefused());
        self::assertSame(['a', 'b'], $this->ids('zoe@example.org'), 'a plan changes nothing');

        self::assertSame(2, $migration->apply($plan));
        self::assertSame(['a', 'b'], $this->ids('Zoe@example.org'));
        self::assertSame([], $this->ids('zoe@example.org'));
        self::assertSame(['c'], $this->ids('ada@example.org'));
        self::assertSame([], $migration->plan($this->shop(['o1' => 'Zoe@example.org', 'o2' => 'Zoe@example.org', 'o3' => 'ada@example.org']))->moves, 'a second run has nothing to move');
    }

    public function testAKeyTwoMailboxesShareIsRefusedAndListed(): void
    {
        $this->right('a', 'ada@example.org', 'o1');
        $this->right('b', 'ada@example.org', 'o2');
        $this->right('c', 'ada@example.org', 'o3');
        $this->right('d', 'zoe@example.org', 'o4');

        $plan = new KeyMigration($this->connection)->plan($this->shop(['o1' => 'Ada@example.org', 'o2' => 'ada@example.org', 'o3' => 'ADA@example.org', 'o4' => 'Zoe@example.org']));

        self::assertSame(['ada@example.org' => ['ADA@example.org', 'Ada@example.org', 'ada@example.org']], $plan->shared);
        self::assertSame([['d', 'zoe@example.org', 'Zoe@example.org']], $plan->moves, 'the keys after it still move');
        self::assertTrue($plan->isRefused());
    }

    public function testTheRightsOfEveryKeyAreInThePlanSortedByKeyThenIdentifier(): void
    {
        $this->right('z2', 'zoe@example.org', 'o1');
        $this->right('a1', 'ada@example.org', 'o2');
        $this->right('z1', 'zoe@example.org', 'o3');

        $plan = new KeyMigration($this->connection)->plan($this->shop(['o1' => 'Zoe@example.org', 'o2' => 'Ada@example.org', 'o3' => 'Zoe@example.org']));

        self::assertSame([
            ['a1', 'ada@example.org', 'Ada@example.org'],
            ['z1', 'zoe@example.org', 'Zoe@example.org'],
            ['z2', 'zoe@example.org', 'Zoe@example.org'],
        ], $plan->moves);
    }

    public function testARightWhoseOrderGivesNoAddressOrAnotherStays(): void
    {
        $this->right('a', 'zoe@example.org', 'o1');
        $this->right('b', 'zoe@example.org', 'o2');
        $this->right('c', 'zoe@example.org', 'o3');
        $this->right('d', 'zoe@example.org', 'o3', 'atlas');
        $this->right('e', 'zoe@example.org', 'o4');
        $asked = [];
        $shop = ['o1' => 'Zoe@example.org', 'o3' => 'ada@example.org', 'o4' => 'not an address'];

        $plan = new KeyMigration($this->connection)->plan(static function (string $order) use ($shop, &$asked): ?string {
            $asked[] = $order;

            return $shop[$order] ?? null;
        });

        self::assertSame([['a', 'zoe@example.org', 'Zoe@example.org']], $plan->moves);
        self::assertSame(['o2', 'o3', 'o4'], $plan->unknown);
        self::assertSame(['o1', 'o2', 'o3', 'o4'], $asked, 'each order is asked once');
    }

    public function testARightKeyedWithACapitalIsLeftAsItIs(): void
    {
        $this->right('a', 'Zoe@example.org', 'o1');
        $this->right('b', 'Éva@exemple.ca', 'o2');
        $this->right('c', 'ada@example.org', 'o3');
        $asked = [];

        $plan = new KeyMigration($this->connection)->plan(static function (string $order) use (&$asked): string {
            $asked[] = $order;

            return 'Ada@example.org';
        });

        self::assertSame([['c', 'ada@example.org', 'Ada@example.org']], $plan->moves, 'the keys after them still move');
        self::assertSame([[], []], [$plan->shared, $plan->unknown]);
        self::assertSame(['o3'], $asked);
    }

    public function testARightWhoseKeyChangedSinceThePlanStays(): void
    {
        $this->right('a', 'zoe@example.org', 'o1');
        $migration = new KeyMigration($this->connection);
        $plan = $migration->plan($this->shop(['o1' => 'Zoe@example.org']));
        $this->connection->update(DownloadTables::ENTITLEMENTS, ['email' => 'ZOE@example.org'], ['id' => 'a']);

        self::assertSame(0, $migration->apply($plan));
        self::assertSame(['a'], $this->ids('ZOE@example.org'));
    }

    public function testAnAddressOutsideAsciiIsComparedInLowercase(): void
    {
        $this->right('a', 'éloïse@exemple.ca', 'o1');

        $plan = new KeyMigration($this->connection)->plan($this->shop(['o1' => 'ÉLOÏSE@EXEMPLE.ca']));

        self::assertSame([['a', 'éloïse@exemple.ca', 'ÉLOÏSE@exemple.ca']], $plan->moves);
        self::assertSame([], $plan->unknown);
    }

    public function testNumericIdentifiersStayText(): void
    {
        $this->right('10', 'zoe@example.org', '1001');

        $plan = new KeyMigration($this->connection)->plan($this->shop(['1001' => 'Zoe@example.org']));

        self::assertSame([['10', 'zoe@example.org', 'Zoe@example.org']], $plan->moves);
        self::assertSame(1, new KeyMigration($this->connection)->apply($plan));
    }

    public function testARowWithoutTextIsRefused(): void
    {
        $this->expectException(InvalidDownload::class);
        $this->expectExceptionMessageIs('The column order_ref of a right is not text.');

        new ReflectionMethod(KeyMigration::class, 'text')->invoke(new KeyMigration($this->connection), ['id' => 'a', 'order_ref' => 5], 'order_ref');
    }

    /**
     * @param array<array-key, string> $addresses the address of each order, whose numeric references PHP keys as integers
     *
     * @return Closure(string): ?string
     */
    private function shop(array $addresses): Closure
    {
        return static fn (string $order): ?string => $addresses[$order] ?? null;
    }

    private function right(string $id, string $email, string $order, string $product = 'guide'): void
    {
        $this->store->add(new Entitlement($id, $email, $order, $product, ['book'], null, new DateTimeImmutable('2026-12-05 10:00:00', new DateTimeZone('UTC'))));
    }

    /**
     * @return list<string>
     */
    private function ids(string $email): array
    {
        return array_map(static fn (Entitlement $right): string => $right->id, $this->store->forEmail($email));
    }
}
