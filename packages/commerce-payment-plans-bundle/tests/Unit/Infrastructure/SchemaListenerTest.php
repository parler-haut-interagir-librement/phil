<?php

declare(strict_types=1);

namespace Phil\CommercePaymentPlansBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Index\IndexedColumn;
use Doctrine\DBAL\Schema\Name\UnqualifiedName;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Phil\CommercePaymentPlansBundle\Infrastructure\Doctrine\PaymentPlanTables;
use Phil\CommercePaymentPlansBundle\Infrastructure\Doctrine\SchemaListener;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(SchemaListener::class)]
#[CoversClass(PaymentPlanTables::class)]
final class SchemaListenerTest extends TestCase
{
    public function testTheTablesAreAddedToTheSchemaOfTheirConnection(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $manager = self::createStub(EntityManagerInterface::class);
        $manager->method('getConnection')->willReturn($connection);
        $event = new GenerateSchemaEventArgs($manager, Schema::editor()->create());

        new SchemaListener($connection)->postGenerateSchema($event);

        self::assertTrue($event->getSchema()->hasTable(PaymentPlanTables::PLAN));
        self::assertTrue($event->getSchema()->hasTable(PaymentPlanTables::INSTALMENT));
    }

    public function testAnotherConnectionIsLeftAlone(): void
    {
        $manager = self::createStub(EntityManagerInterface::class);
        $manager->method('getConnection')->willReturn(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]));
        $event = new GenerateSchemaEventArgs($manager, Schema::editor()->create());

        new SchemaListener(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]))->postGenerateSchema($event);

        self::assertFalse($event->getSchema()->hasTable(PaymentPlanTables::PLAN));
    }

    public function testATableAlreadyThereIsLeftAsItIs(): void
    {
        $schema = PaymentPlanTables::configure(Schema::editor()->create());
        $plan = $schema->getTable(PaymentPlanTables::PLAN);

        self::assertSame($plan, PaymentPlanTables::configure($schema)->getTable(PaymentPlanTables::PLAN));
        self::assertCount(2, PaymentPlanTables::configure($schema)->getTables());
    }

    /**
     * @return iterable<string, array{string, string, bool, ?int}>
     */
    public static function columns(): iterable
    {
        yield 'plan order' => [PaymentPlanTables::PLAN, 'order_number', true, 64];
        yield 'terms' => [PaymentPlanTables::PLAN, 'terms', true, 64];
        yield 'currency' => [PaymentPlanTables::PLAN, 'currency', true, 3];
        yield 'paid' => [PaymentPlanTables::PLAN, 'paid', true, null];
        yield 'grace days' => [PaymentPlanTables::PLAN, 'grace_days', true, null];
        yield 'status' => [PaymentPlanTables::PLAN, 'status', true, 16];
        yield 'opened at' => [PaymentPlanTables::PLAN, 'opened_at', true, null];
        yield 'time zone' => [PaymentPlanTables::PLAN, 'time_zone', true, 64];
        yield 'closed at' => [PaymentPlanTables::PLAN, 'closed_at', false, null];
        yield 'next due at' => [PaymentPlanTables::PLAN, 'next_due_at', false, null];
        yield 'correct by' => [PaymentPlanTables::PLAN, 'correct_by', false, null];
        yield 'due again at' => [PaymentPlanTables::PLAN, 'due_again_at', false, null];
        yield 'version' => [PaymentPlanTables::PLAN, 'version', true, null];
        yield 'instalment order' => [PaymentPlanTables::INSTALMENT, 'order_number', true, 64];
        yield 'position' => [PaymentPlanTables::INSTALMENT, 'position', true, null];
        yield 'amount' => [PaymentPlanTables::INSTALMENT, 'amount', true, null];
        yield 'due at' => [PaymentPlanTables::INSTALMENT, 'due_at', true, null];
    }

    #[DataProvider('columns')]
    public function testEachColumnIsRequiredOrNotAndSized(string $table, string $column, bool $required, ?int $length): void
    {
        $definition = PaymentPlanTables::configure(Schema::editor()->create())->getTable($table)->getColumn($column);

        self::assertSame($required, $definition->getNotnull());
        self::assertSame($length, $definition->getLength());
    }

    public function testTheKeysAndIndexes(): void
    {
        $schema = PaymentPlanTables::configure(Schema::editor()->create());
        $plan = $schema->getTable(PaymentPlanTables::PLAN);
        $instalment = $schema->getTable(PaymentPlanTables::INSTALMENT);

        self::assertSame(['order_number'], array_map(static fn (UnqualifiedName $name): string => $name->toString(), $plan->getPrimaryKeyConstraint()?->getColumnNames() ?? []));
        self::assertSame(['order_number', 'position'], array_map(static fn (UnqualifiedName $name): string => $name->toString(), $instalment->getPrimaryKeyConstraint()?->getColumnNames() ?? []));
        self::assertSame(['status', 'next_due_at'], array_map(static fn (IndexedColumn $column): string => $column->getColumnName()->toString(), $plan->getIndex('idx_phil_payment_plan_due')->getIndexedColumns()));
        self::assertSame(['status', 'correct_by'], array_map(static fn (IndexedColumn $column): string => $column->getColumnName()->toString(), $plan->getIndex('idx_phil_payment_plan_correct_by')->getIndexedColumns()));
    }
}
