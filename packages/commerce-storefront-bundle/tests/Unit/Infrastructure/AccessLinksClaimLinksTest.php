<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\AccessLinks\AccessLinks;
use Phil\AccessLinks\InMemoryInvitationStore;
use Phil\AccessLinks\LinkFormat;
use Phil\AccessLinks\TokenHasher;
use Phil\CommerceStorefrontBundle\Application\ClaimLink;
use Phil\CommerceStorefrontBundle\Infrastructure\AccessLinks\AccessLinksClaimLinks;
use Phil\Url\Url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * The claim links on phil/access-links: one per order, opened without being used, used once, expired with their
 * invitation, and only those of the storefront's campaign.
 */
#[CoversClass(AccessLinksClaimLinks::class)]
final class AccessLinksClaimLinksTest extends TestCase
{
    private MockClock $clock;

    private AccessLinks $links;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-11-21 10:00:00');
        $this->links = new AccessLinks(new InMemoryInvitationStore(), new TokenHasher(str_repeat('k', 32)), new LinkFormat(Url::fromString('https://shop.example/claim')), $this->clock);
    }

    public function testALinkIsIssuedOncePerOrderAndUsedOnce(): void
    {
        $claims = new AccessLinksClaimLinks($this->links, $this->clock);
        $url = (string) $claims->issue('W-1', new DateTimeImmutable('2026-11-28 10:00:00'))?->url;

        self::assertStringStartsWith('https://shop.example/claim?token=', $url);
        self::assertNull($claims->issue('W-1', new DateTimeImmutable('2026-11-28 10:00:00')));
        $token = substr($url, \strlen('https://shop.example/claim?token='));

        self::assertSame('W-1', $claims->orderOf($token));
        self::assertSame('W-1', $claims->orderOf($token), 'Opening uses nothing.');
        self::assertSame('W-1', $claims->consume($token, 'customer-1'));
        self::assertSame('W-1', $claims->orderOf($token), 'A used link names its order until it expires.');
        self::assertNull($claims->consume($token, 'customer-2'));
    }

    public function testAnExpiredOrUnknownLinkOpensNothing(): void
    {
        $claims = new AccessLinksClaimLinks($this->links, $this->clock);
        $url = (string) $claims->issue('W-1', new DateTimeImmutable('2026-11-28 10:00:00'))?->url;
        $token = substr($url, \strlen('https://shop.example/claim?token='));

        self::assertNull($claims->orderOf('not a token'));
        self::assertNull($claims->consume('not a token', 'customer-1'));
        $this->clock->modify('+8 days');
        self::assertNull($claims->orderOf($token));
        self::assertNull($claims->consume($token, 'customer-1'));
    }

    public function testALinkOfAnotherCampaignOpensNothing(): void
    {
        $other = $this->links->invite('other', 'W-1', new DateTimeImmutable('2026-11-28 10:00:00'));
        $claims = new AccessLinksClaimLinks($this->links, $this->clock);

        self::assertNull($claims->orderOf($other->token));
        self::assertNull($claims->consume($other->token, 'customer-1'));
    }

    public function testAnotherLinkOfTheSameClaimOpensTheOrderAndLeavesTheFirstOneGood(): void
    {
        $claims = new AccessLinksClaimLinks($this->links, $this->clock);
        $first = $claims->issue('W-1', new DateTimeImmutable('2026-11-28 10:00:00'));
        self::assertInstanceOf(ClaimLink::class, $first);
        $second = $claims->reissue($first->id);
        self::assertInstanceOf(ClaimLink::class, $second);

        self::assertSame($first->id, $second->id);
        self::assertNotSame($first->url, $second->url);
        self::assertSame('W-1', $claims->orderOf($this->token($second)));
        self::assertSame('W-1', $claims->orderOf($this->token($first)));

        self::assertSame('W-1', $claims->consume($this->token($second), 'customer-1'));
        self::assertNull($claims->reissue($first->id), 'A claim used gets no other link.');
        self::assertNull($claims->consume($this->token($first), 'customer-1'), 'The two links are one claim.');
    }

    public function testNoOtherLinkIsIssuedForAClaimThatIsOver(): void
    {
        $claims = new AccessLinksClaimLinks($this->links, $this->clock);
        self::assertNull($claims->reissue(str_repeat('0', 32)), 'An unknown claim.');
        self::assertNull($claims->reissue($this->links->invite('other', 'W-1', new DateTimeImmutable('2026-11-28 10:00:00'))->invitation->id), 'A link of another campaign.');

        $link = $claims->issue('W-1', new DateTimeImmutable('2026-11-28 10:00:00'));
        self::assertInstanceOf(ClaimLink::class, $link);
        $this->clock->modify('2026-11-28 09:59:59');
        self::assertNotNull($claims->reissue($link->id));
        $this->clock->modify('2026-11-28 10:00:00');
        self::assertNull($claims->reissue($link->id), 'An expired claim.');
    }

    public function testAnOrderNumberThatCannotBeARecipientGetsNoLink(): void
    {
        self::assertNull(new AccessLinksClaimLinks($this->links, $this->clock)->issue('W@1', new DateTimeImmutable('2026-11-28 10:00:00')));
        self::assertNull(new AccessLinksClaimLinks($this->links, $this->clock)->issue('W-2', new DateTimeImmutable('2026-11-20 10:00:00')), 'An invitation that would close before now is refused.');
    }

    private function token(ClaimLink $link): string
    {
        return substr($link->url, \strlen('https://shop.example/claim?token='));
    }
}
