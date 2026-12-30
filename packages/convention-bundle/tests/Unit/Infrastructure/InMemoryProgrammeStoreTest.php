<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Override;
use Phil\ConventionBundle\Domain\Contract\ProgrammeStore;
use Phil\ConventionBundle\Domain\Role;
use Phil\ConventionBundle\Domain\ValueObject\Room;
use Phil\ConventionBundle\Domain\ValueObject\Session;
use Phil\ConventionBundle\Domain\ValueObject\SignUp;
use Phil\ConventionBundle\Domain\ValueObject\Slot;
use Phil\ConventionBundle\Infrastructure\Memory\InMemoryProgrammeStore;
use Phil\Reservation\Interval;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InMemoryProgrammeStore::class)]
final class InMemoryProgrammeStoreTest extends ProgrammeStoreContract
{
    public function testResetForgetsTheProgramme(): void
    {
        $store = new InMemoryProgrammeStore();
        $store->saveRoom(new Room('r1', 'Hall', 1));
        $store->saveSlot(new Slot('s1', 'Matin', new Interval(new DateTimeImmutable('09:00'), new DateTimeImmutable('10:00'))));
        $store->saveSession(new Session('g1', 'Partie', 's1', 'r1'));
        $store->saveSignUp(new SignUp('u1', 'g1', 'ana', Role::Player, 1, null, new DateTimeImmutable()));
        $store->recordRefund('f1', 'A-1');
        $store->reset();

        self::assertSame([], $store->rooms());
        self::assertSame([], $store->slots());
        self::assertSame([], $store->sessions());
        self::assertNull($store->signUp('u1'));
        self::assertTrue($store->recordRefund('f1', 'A-1'));
    }

    #[Override]
    protected function store(): ProgrammeStore
    {
        return new InMemoryProgrammeStore();
    }
}
