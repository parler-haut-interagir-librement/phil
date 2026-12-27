<?php

declare(strict_types=1);

namespace Phil\CommercePaymentPlansBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Types\Types;
use LogicException;
use Override;
use Phil\CommercePaymentPlansBundle\Domain\Contract\PaymentPlanRepository;
use Phil\CommercePaymentPlansBundle\Domain\Exception\PaymentPlanChanged;
use Phil\CommercePaymentPlansBundle\Domain\Exception\PaymentPlanRefused;
use Phil\CommercePaymentPlansBundle\Domain\Instalment;
use Phil\CommercePaymentPlansBundle\Domain\PaymentPlan;
use Phil\CommercePaymentPlansBundle\Domain\PlanStatus;
use Phil\Money\Currency;
use Phil\Money\Money;

/**
 * The payment plans in their two tables, through DBAL. The schedule is read back in the time zone it was counted in;
 * the plan row keeps the next due date and the end of its correction period, which the batches search by.
 *
 * A write asks for a transaction: `DeferredSales` waits for the flush, and a plan written before it could be left without
 * its deferred sale, its goods then free to leave.
 */
final readonly class DbalPaymentPlans implements PaymentPlanRepository
{
    private const array MOMENTS = [
        'opened_at' => Types::DATETIME_UTC_IMMUTABLE,
        'closed_at' => Types::DATETIME_UTC_IMMUTABLE,
        'next_due_at' => Types::DATETIME_UTC_IMMUTABLE,
        'correct_by' => Types::DATETIME_UTC_IMMUTABLE,
        'due_again_at' => Types::DATETIME_UTC_IMMUTABLE,
    ];

    /** MySQL's `utf8mb4_bin` ignores the spaces that end a text: without the lengths, `A-1 ` would equal `A-1`. */
    private const string OF_ORDER = 'order_number = ? AND LENGTH(order_number) = LENGTH(?)';

    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function find(string $orderNumber): ?PaymentPlan
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM '.PaymentPlanTables::PLAN.' WHERE '.self::OF_ORDER, [$orderNumber, $orderNumber]);

        return false === $row ? null : $this->plan($row, $this->instalments([$orderNumber])[$orderNumber] ?? []);
    }

    #[Override]
    public function add(PaymentPlan $plan): void
    {
        $this->requireTransaction();

        try {
            $this->connection->insert(PaymentPlanTables::PLAN, [
                'order_number' => $plan->orderNumber,
                'terms' => $plan->terms,
                'currency' => $plan->paid()->currency->code,
                'grace_days' => $plan->graceDays,
                'opened_at' => $plan->openedAt,
                'time_zone' => $plan->openedAt->getTimezone()->getName(),
                'version' => $plan->version(),
            ] + $this->changing($plan), self::MOMENTS);
        } catch (UniqueConstraintViolationException) {
            throw PaymentPlanRefused::alreadyOpen($plan->orderNumber);
        }

        foreach ($plan->instalments as $instalment) {
            $this->connection->insert(PaymentPlanTables::INSTALMENT, [
                'order_number' => $plan->orderNumber,
                'position' => $instalment->position,
                'amount' => $instalment->amount->minorUnits,
                'due_at' => $instalment->dueAt,
            ], ['due_at' => Types::DATETIME_UTC_IMMUTABLE]);
        }
    }

    #[Override]
    public function update(PaymentPlan $plan): void
    {
        $this->requireTransaction();

        $version = $plan->version() + 1;
        $changes = ['version' => $version] + $this->changing($plan);
        $updated = $this->connection->executeStatement(
            'UPDATE '.PaymentPlanTables::PLAN.' SET '.implode(' = ?, ', array_keys($changes)).' = ? WHERE '.self::OF_ORDER.' AND version = ?',
            [...array_values($changes), $plan->orderNumber, $plan->orderNumber, $plan->version()],
            array_map(static fn (string $column): string => self::MOMENTS[$column] ?? Types::STRING, array_keys($changes)),
        );

        if (0 === (int) $updated) {
            throw PaymentPlanChanged::since($plan->orderNumber);
        }

        $plan->stored($version);
    }

    #[Override]
    public function due(DateTimeImmutable $at, int $limit): array
    {
        return $this->plans('next_due_at <= ? ORDER BY next_due_at, order_number', $at, $limit);
    }

    #[Override]
    public function pastCorrection(DateTimeImmutable $at, int $limit): array
    {
        return $this->plans('correct_by < ? ORDER BY correct_by, order_number', $at, $limit);
    }

    /**
     * @return list<PaymentPlan>
     */
    private function plans(string $condition, DateTimeImmutable $at, int $limit): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT * FROM '.PaymentPlanTables::PLAN.' WHERE status = ? AND '.$condition.' LIMIT '.max(0, $limit),
            [PlanStatus::Active->value, $at],
            [Types::STRING, Types::DATETIME_UTC_IMMUTABLE],
        );

        $instalments = $this->instalments(array_map(fn (array $row): string => $this->text($row['order_number']), $rows));

        return array_map(fn (array $row): PaymentPlan => $this->plan($row, $instalments[$this->text($row['order_number'])] ?? []), $rows);
    }

    /**
     * @param list<string> $orderNumbers
     *
     * @return array<array-key, list<array<string, mixed>>> the rows of each schedule, by order number
     */
    private function instalments(array $orderNumbers): array
    {
        if ([] === $orderNumbers) {
            return [];
        }

        $schedules = [];

        foreach ($this->connection->fetchAllAssociative(
            'SELECT * FROM '.PaymentPlanTables::INSTALMENT.' WHERE order_number IN (?) ORDER BY position',
            [$orderNumbers],
            [ArrayParameterType::STRING],
        ) as $row) {
            $schedules[$this->text($row['order_number'])][] = $row;
        }

        return $schedules;
    }

    /**
     * @return array<string, mixed> the columns a plan changes after it opened
     */
    private function changing(PaymentPlan $plan): array
    {
        return [
            'paid' => $plan->paid()->minorUnits,
            'status' => $plan->status()->value,
            'closed_at' => $plan->closedAt(),
            'next_due_at' => $plan->status()->isClosed() ? null : $plan->nextInstalment()?->dueAt,
            'correct_by' => $plan->correctBy(),
            'due_again_at' => $plan->dueAgainAt(),
        ];
    }

    private function requireTransaction(): void
    {
        if (!$this->connection->isTransactionActive()) {
            throw new LogicException('A payment plan is written in the transaction that flushes its deferred sale: wrap the call in EntityManagerInterface::wrapInTransaction().');
        }
    }

    /**
     * @param array<string, mixed>       $row
     * @param list<array<string, mixed>> $schedule
     */
    private function plan(array $row, array $schedule): PaymentPlan
    {
        $orderNumber = $this->text($row['order_number']);
        $zone = new DateTimeZone($this->text($row['time_zone']));
        $currency = Currency::of($this->text($row['currency']));
        // A plan is stored with its schedule, in one transaction: it has one instalment or more.
        /** @var non-empty-list<Instalment> $instalments */
        $instalments = array_map(
            fn (array $instalment): Instalment => new Instalment(
                (int) $this->text($instalment['position']),
                Money::of((int) $this->text($instalment['amount']), $currency),
                $this->moment($instalment['due_at'])->setTimezone($zone),
            ),
            $schedule,
        );

        return PaymentPlan::restore(
            $orderNumber,
            $this->text($row['terms']),
            $instalments,
            (int) $this->text($row['grace_days']),
            $this->moment($row['opened_at'])->setTimezone($zone),
            Money::of((int) $this->text($row['paid']), $currency),
            PlanStatus::from($this->text($row['status'])),
            null === $row['closed_at'] ? null : $this->moment($row['closed_at']),
            null === $row['due_again_at'] ? null : $this->moment($row['due_again_at'])->setTimezone($zone),
            (int) $this->text($row['version']),
        );
    }

    private function moment(mixed $value): DateTimeImmutable
    {
        $moment = $this->connection->getConfiguration()->getTypeProvider()->get(Types::DATETIME_UTC_IMMUTABLE)->convertToPHPValue($value, $this->connection->getDatabasePlatform());

        return $moment instanceof DateTimeImmutable ? $moment : new DateTimeImmutable('@0');
    }

    private function text(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
