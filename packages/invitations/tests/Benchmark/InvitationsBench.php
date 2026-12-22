<?php

declare(strict_types=1);

namespace Phil\Invitations\Tests\Benchmark;

use Phil\AccessLinks\LinkFormat;
use Phil\AccessLinks\TokenHasher;
use Phil\Bench\Attribute\Groups;
use Phil\Bench\Attribute\Iterations;
use Phil\Bench\Attribute\Revs;
use Phil\Invitations\Acceptor;
use Phil\Invitations\EmailAddress;
use Phil\Invitations\InMemoryInvitationStore;
use Phil\Invitations\InvitationPolicy;
use Phil\Invitations\Invitations;
use Phil\Url\Url;
use Symfony\Component\Clock\MockClock;

/**
 * The paths a request takes: an address read, an invitation sent, and a shared link opened and accepted.
 */
#[Groups('invitations')]
final class InvitationsBench
{
    private readonly Invitations $invitations;

    private readonly string $token;

    private int $member = 0;

    public function __construct()
    {
        $this->invitations = new Invitations(
            new InMemoryInvitationStore(),
            new TokenHasher(str_repeat('k', 32), str_repeat('o', 32)),
            new LinkFormat(Url::fromString('https://club.example/join')),
            new MockClock('2026-12-01 10:00:00'),
            new InvitationPolicy(maxPending: 10_000, maxPerWindow: 10_000, defaultSharedUses: 10_000),
        );
        $this->token = $this->invitations->share('course:intro', 'member-0')->token;
    }

    #[Revs(1000)]
    #[Iterations(5)]
    public function benchReadAnAddress(): void
    {
        EmailAddress::of('Élise.Martin+club@Bücher.example');
    }

    #[Revs(1000)]
    #[Iterations(5)]
    public function benchOpenALink(): void
    {
        $this->invitations->open($this->token);
    }

    #[Revs(1000)]
    #[Iterations(1)]
    public function benchAcceptASharedLink(): void
    {
        $this->invitations->accept($this->token, new Acceptor('member-'.++$this->member));
    }
}
