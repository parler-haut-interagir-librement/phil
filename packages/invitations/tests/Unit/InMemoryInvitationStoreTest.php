<?php

declare(strict_types=1);

namespace Phil\Invitations\Tests\Unit;

use LogicException;
use Override;
use Phil\Invitations\Contract\InvitationStoreInterface;
use Phil\Invitations\InMemoryInvitationStore;
use Phil\Invitations\Tests\Unit\Fixture\Invitations;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InMemoryInvitationStore::class)]
final class InMemoryInvitationStoreTest extends InvitationStoreTestCase
{
    public function testAnInvitationIsAddedOnce(): void
    {
        $store = new InMemoryInvitationStore();
        $store->add(Invitations::make(id: self::ID_A), 'link-a');

        $this->expectException(LogicException::class);

        $store->add(Invitations::make(id: self::ID_A), 'link-b');
    }

    public function testALinkIsAddedOnce(): void
    {
        $store = new InMemoryInvitationStore();
        $store->add(Invitations::make(id: self::ID_A), 'link-a');

        $this->expectException(LogicException::class);

        $store->add(Invitations::make(id: self::ID_B), 'link-a');
    }

    #[Override]
    protected function store(): InvitationStoreInterface
    {
        return new InMemoryInvitationStore();
    }
}
