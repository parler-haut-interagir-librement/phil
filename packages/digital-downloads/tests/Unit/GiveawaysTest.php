<?php

declare(strict_types=1);

namespace Phil\DigitalDownloads\Tests\Unit;

use Override;
use Phil\DigitalDownloads\Claim;
use Phil\DigitalDownloads\Downloads;
use Phil\DigitalDownloads\Email;
use Phil\DigitalDownloads\Entitlement;
use Phil\DigitalDownloads\Exception\InvalidDownload;
use Phil\DigitalDownloads\Giveaways;
use Phil\DigitalDownloads\Identifier;
use Phil\DigitalDownloads\Memory\InMemoryCatalog;
use Phil\DigitalDownloads\Memory\InMemoryClaimStore;
use Phil\DigitalDownloads\Memory\InMemoryEntitlementStore;
use Phil\DigitalDownloads\Product;
use Phil\DigitalDownloads\Tests\Fixtures\Books;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\UriSigner;

#[CoversClass(Giveaways::class)]
#[CoversClass(Claim::class)]
#[CoversClass(InMemoryClaimStore::class)]
#[CoversClass(Downloads::class)]
#[CoversClass(Product::class)]
#[CoversClass(Email::class)]
#[CoversClass(Identifier::class)]
#[CoversClass(InvalidDownload::class)]
final class GiveawaysTest extends TestCase
{
    private MockClock $clock;

    private InMemoryCatalog $catalog;

    private InMemoryClaimStore $claims;

    private InMemoryEntitlementStore $store;

    private Downloads $downloads;

    private Giveaways $giveaways;

    #[Override]
    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-05 10:00:00', 'UTC');
        $this->catalog = new InMemoryCatalog([Books::guide(), Books::sample()]);
        $this->claims = new InMemoryClaimStore();
        $this->store = new InMemoryEntitlementStore();
        $this->downloads = new Downloads($this->store, $this->catalog, new UriSigner('secret', clock: $this->clock), $this->clock);
        $this->giveaways = new Giveaways($this->downloads, $this->catalog, $this->claims, $this->clock);
    }

    public function testARequestKeepsOnlyTheHashOfItsSecret(): void
    {
        $secret = $this->giveaways->request(' zoe@Example.org ', 'sample');

        self::assertIsString($secret);
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/D', $secret);
        self::assertEquals(new Claim('zoe@example.org', 'sample', hash('sha256', $secret), $this->clock->now()), $this->claims->pending('zoe@example.org', 'sample'));
        self::assertEquals($this->claims->pending('zoe@example.org', 'sample'), $this->giveaways->claim($secret));
        self::assertSame([], $this->store->forEmail('zoe@example.org'));
    }

    public function testTheConfirmationGrantsTheProductOnce(): void
    {
        $secret = (string) $this->giveaways->request('zoe@example.org', 'sample');
        $right = $this->giveaways->confirm($secret, 'Zoé Côté');

        self::assertInstanceOf(Entitlement::class, $right);
        self::assertSame(['zoe@example.org', Giveaways::orderOf('zoe@example.org'), 'sample', ['chapter'], 'Zoé Côté'], [$right->email, $right->order, $right->product, $right->files, $right->buyer]);
        self::assertNull($this->giveaways->confirm($secret));
        self::assertNull($this->giveaways->claim($secret));

        $this->clock->sleep(Giveaways::RESEND_AFTER);
        self::assertSame($right, $this->giveaways->confirm((string) $this->giveaways->request('zoe@example.org', 'sample')));
    }

    public function testTheOrderOfAnAddressIsItsOwn(): void
    {
        self::assertSame('free:'.substr(hash('sha256', 'zoe@example.org'), 0, 32), Giveaways::orderOf(' zoe@EXAMPLE.org'));
        self::assertNotSame(Giveaways::orderOf('zoe@example.org'), Giveaways::orderOf('ada@example.org'));
        self::assertNotSame(Giveaways::orderOf('zoe@example.org'), Giveaways::orderOf('Zoe@example.org'));
        self::assertSame(Giveaways::orderOf('zoe@example.org'), Identifier::check(Giveaways::orderOf('zoe@example.org'), 'an order'));
    }

    public function testTheFreePdfCarryTheMarkOfTheirHolder(): void
    {
        $right = $this->giveaways->confirm((string) $this->giveaways->request('zoe@example.org', 'sample'));
        self::assertInstanceOf(Entitlement::class, $right);
        $link = $this->downloads->link($this->downloads->issuePage('zoe@example.org'), $right->id, 'chapter', 'pdf', 'https://shop.example/file');

        self::assertSame('zoe@example.org · '.Giveaways::orderOf('zoe@example.org'), $this->downloads->deliver(Request::create($link))->mark?->text);
    }

    public function testAFreeProductMayBeLeftUnstamped(): void
    {
        $this->catalog->put(Books::sample(false));
        $right = $this->giveaways->confirm((string) $this->giveaways->request('zoe@example.org', 'sample'));
        self::assertInstanceOf(Entitlement::class, $right);
        $link = $this->downloads->link($this->downloads->issuePage('zoe@example.org'), $right->id, 'chapter', 'pdf', 'https://shop.example/file');

        self::assertNull($this->downloads->deliver(Request::create($link))->mark);
    }

    public function testARequestWhoseLinkWasNotSentIsForgotten(): void
    {
        $secret = (string) $this->giveaways->request('zoe@example.org', 'sample');
        $other = (string) $this->giveaways->request('ada@example.org', 'sample');

        $this->giveaways->withdraw($secret);
        $this->giveaways->withdraw('unknown');

        self::assertNull($this->giveaways->claim($secret));
        self::assertNotNull($this->giveaways->claim($other));
        self::assertIsString($this->giveaways->request('zoe@example.org', 'sample'), 'The address asks again without waiting a minute.');
    }

    public function testTheSameRequestWithinAMinuteSendsNothing(): void
    {
        $first = $this->giveaways->request('zoe@example.org', 'sample');
        $this->clock->sleep(Giveaways::RESEND_AFTER - 1);

        self::assertNull($this->giveaways->request('zoe@example.org', 'sample'));
        self::assertIsString($this->giveaways->request('ada@example.org', 'sample'));
        self::assertIsString($first);
        self::assertNotNull($this->giveaways->claim($first));

        $this->clock->sleep(1);
        $second = $this->giveaways->request('zoe@example.org', 'sample');

        self::assertIsString($second);
        self::assertNull($this->giveaways->claim($first));
        self::assertNull($this->giveaways->confirm($first));
        self::assertInstanceOf(Entitlement::class, $this->giveaways->confirm($second));
    }

    public function testAnExpiredLinkGrantsNothing(): void
    {
        $secret = (string) $this->giveaways->request('zoe@example.org', 'sample');
        $this->clock->sleep(86_400);

        self::assertNotNull($this->giveaways->claim($secret));

        $this->clock->sleep(1);

        self::assertNull($this->giveaways->claim($secret));
        self::assertNull($this->giveaways->confirm($secret));
        self::assertSame([], $this->store->forEmail('zoe@example.org'));
    }

    public function testAProductNoLongerGivenGrantsNothing(): void
    {
        $secret = (string) $this->giveaways->request('zoe@example.org', 'sample');
        $this->catalog->put(new Product('sample', Books::sample()->files));

        self::assertNull($this->giveaways->confirm($secret));
        self::assertSame([], $this->store->forEmail('zoe@example.org'));
    }

    public function testAnUnknownLinkGrantsNothing(): void
    {
        self::assertNull($this->giveaways->claim('unknown'));
        self::assertNull($this->giveaways->confirm('unknown'));
    }

    public function testOnlyAFreeProductIsGiven(): void
    {
        self::assertEquals(Books::sample()->files, $this->giveaways->product('sample')?->files);
        self::assertNull($this->giveaways->product('guide'));
        self::assertNull($this->giveaways->product('poster'));

        $this->expectException(InvalidDownload::class);
        $this->expectExceptionMessageIs('The catalogue gives no free product guide.');

        $this->giveaways->request('zoe@example.org', 'guide');
    }

    #[TestWith(['zoe', 'sample'])]
    #[TestWith(['zoe@example.org', 'a b'])]
    public function testMalformedValuesAreRefused(string $email, string $product): void
    {
        $this->expectException(InvalidDownload::class);

        $this->giveaways->request($email, $product);
    }

    public function testTheExpiredRequestsArePurged(): void
    {
        $this->giveaways->request('zoe@example.org', 'sample');
        $this->clock->sleep(3_600);
        $kept = (string) $this->giveaways->request('ada@example.org', 'sample');
        $this->clock->sleep(86_400 - 3_600);

        self::assertSame(0, $this->giveaways->purge());

        $this->clock->sleep(1);

        self::assertSame(1, $this->giveaways->purge());
        self::assertNull($this->claims->pending('zoe@example.org', 'sample'));
        self::assertNotNull($this->giveaways->claim($kept));
    }

    #[TestWith([600])]
    #[TestWith([604_800])]
    public function testTheLifetimeOfALinkIsChosen(int $lifetime): void
    {
        $giveaways = new Giveaways($this->downloads, $this->catalog, $this->claims, $this->clock, $lifetime);
        $secret = (string) $giveaways->request('zoe@example.org', 'sample');
        $this->clock->sleep($lifetime);

        self::assertNotNull($giveaways->claim($secret));

        $this->clock->sleep(1);

        self::assertNull($giveaways->claim($secret));
    }

    #[TestWith([599])]
    #[TestWith([604_801])]
    public function testALifetimeOutOfBoundsIsRefused(int $lifetime): void
    {
        $this->expectException(InvalidDownload::class);
        $this->expectExceptionMessageIs('A confirmation link works for 600 to 604800 seconds.');

        new Giveaways($this->downloads, $this->catalog, $this->claims, $this->clock, $lifetime);
    }
}
