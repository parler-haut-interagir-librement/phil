<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle\Tests\Unit\Event;

use DateTimeImmutable;
use Phil\AccountLifecycle\EraseMode;
use Phil\AccountLifecycle\Event\AccountDeactivated;
use Phil\AccountLifecycle\Event\AccountErased;
use Phil\AccountLifecycle\Event\AccountReactivated;
use Phil\AccountLifecycle\Event\AccountWarned;
use Phil\AccountLifecycle\Event\ReminderSent;
use Phil\Ddd\Event\DomainEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(AccountWarned::class)]
#[CoversClass(ReminderSent::class)]
#[CoversClass(AccountDeactivated::class)]
#[CoversClass(AccountReactivated::class)]
#[CoversClass(AccountErased::class)]
final class DomainEventsTest extends TestCase
{
    private const string OCCURRED_AT = '2026-12-18T10:00:00+00:00';

    /**
     * @return iterable<string, array{DomainEvent}>
     */
    public static function events(): iterable
    {
        $at = new DateTimeImmutable(self::OCCURRED_AT);
        $eraseAt = $at->modify('+30 days');

        yield 'warned' => [new AccountWarned('account', $eraseAt, false, $at)];
        yield 'reminded' => [new ReminderSent('account', 1, $eraseAt, $at)];
        yield 'deactivated' => [new AccountDeactivated('account', $eraseAt, $at)];
        yield 'reactivated' => [new AccountReactivated('account', true, false, $at)];
        yield 'erased' => [new AccountErased('account', EraseMode::Anonymize, $at)];
    }

    #[DataProvider('events')]
    public function testAnEventOfTheLifecycleIsADomainEventDatedWhenItHappened(DomainEvent $event): void
    {
        self::assertEquals(new DateTimeImmutable(self::OCCURRED_AT), $event->occurredAt());
    }
}
