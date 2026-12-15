<?php

declare(strict_types=1);

namespace Phil\DelegatedAccounts\Tests\Unit;

use DateTimeImmutable;
use Phil\DelegatedAccounts\Delegation;
use Phil\DelegatedAccounts\DelegationKind;
use Phil\DelegatedAccounts\InMemoryDelegationStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InMemoryDelegationStore::class)]
final class InMemoryDelegationStoreTest extends TestCase
{
    public function testItListsByActorAndBySubject(): void
    {
        $store = new InMemoryDelegationStore();
        $first = $this->delegation('d1', 'alex', 'desk', null);
        $second = $this->delegation('d2', 'sam', 'bar', null);
        $store->save($first);
        $store->save($second);

        self::assertSame([$second], $store->ofActor('sam'));
        self::assertSame([$second], $store->ofSubject('bar'));
        self::assertSame([], $store->ofActor('nobody'));
        self::assertSame($first, $store->get('d1'));
        self::assertNull($store->get('d3'));
    }

    public function testItListsTheDelegationsEndingInAHalfOpenRange(): void
    {
        $store = new InMemoryDelegationStore();

        foreach (['15:59', '16:00', '19:59', '20:00'] as $index => $end) {
            $store->save($this->delegation('d'.$index, 'alex', 'desk', $end));
        }

        $store->save($this->delegation('open', 'alex', 'desk', null));
        $store->save($this->delegation('revoked', 'alex', 'desk', null)->revoked('m', $this->at('17:00')));

        $ids = array_map(static fn (Delegation $delegation): string => $delegation->id, $store->endingBetween($this->at('16:00'), $this->at('20:00')));

        self::assertSame(['d1', 'd2', 'revoked'], $ids);
    }

    private function delegation(string $id, string $actor, string $subject, ?string $end): Delegation
    {
        return Delegation::until($id, DelegationKind::Assistant, $actor, $subject, [], $this->at('09:00'), null === $end ? null : $this->at($end), 'm', $this->at('08:00'));
    }

    private function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-12T'.$time.':00Z');
    }
}
