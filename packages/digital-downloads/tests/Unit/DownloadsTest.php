<?php

declare(strict_types=1);

namespace Phil\DigitalDownloads\Tests\Unit;

use DateTimeImmutable;
use InvalidArgumentException;
use Override;
use Phil\DigitalDownloads\Delivery;
use Phil\DigitalDownloads\Downloads;
use Phil\DigitalDownloads\Email;
use Phil\DigitalDownloads\Entitlement;
use Phil\DigitalDownloads\Exception\DownloadRefused;
use Phil\DigitalDownloads\Exception\InvalidDownload;
use Phil\DigitalDownloads\File;
use Phil\DigitalDownloads\Format;
use Phil\DigitalDownloads\Holding;
use Phil\DigitalDownloads\Identifier;
use Phil\DigitalDownloads\Memory\InMemoryCatalog;
use Phil\DigitalDownloads\Memory\InMemoryEntitlementStore;
use Phil\DigitalDownloads\Product;
use Phil\DigitalDownloads\Shelf;
use Phil\DigitalDownloads\Tests\Fixtures\Books;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\UriSigner;

#[CoversClass(Downloads::class)]
#[CoversClass(InMemoryCatalog::class)]
#[CoversClass(InMemoryEntitlementStore::class)]
#[CoversClass(Entitlement::class)]
#[CoversClass(Holding::class)]
#[CoversClass(Shelf::class)]
#[CoversClass(Delivery::class)]
#[CoversClass(Email::class)]
#[CoversClass(Identifier::class)]
#[CoversClass(Product::class)]
#[CoversClass(File::class)]
#[CoversClass(Format::class)]
#[CoversClass(DownloadRefused::class)]
#[CoversClass(InvalidDownload::class)]
final class DownloadsTest extends TestCase
{
    private const string URL = 'https://shop.example/downloads';

    private MockClock $clock;

    private InMemoryCatalog $catalog;

    private InMemoryEntitlementStore $store;

    private Downloads $downloads;

    #[Override]
    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-05 10:00:00', 'UTC');
        $this->catalog = new InMemoryCatalog([Books::guide(), Books::album()]);
        $this->store = new InMemoryEntitlementStore();
        $this->downloads = new Downloads($this->store, $this->catalog, new UriSigner('secret', clock: $this->clock), $this->clock);
    }

    public function testASaleGrantsTheFilesOnSale(): void
    {
        $right = $this->downloads->grant('o1', ' Zoe@Example.org', 'guide', '  Zoé  Côté ');

        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/D', $right->id);
        self::assertSame(['Zoe@example.org', 'o1', 'guide', ['book', 'map'], 'Zoé Côté', null], [$right->email, $right->order, $right->product, $right->files, $right->buyer, $right->revokedAt]);
        self::assertEquals($this->clock->now(), $right->grantedAt);
        self::assertSame($right, $this->store->find($right->id));
        self::assertNull($this->downloads->grant('o2', 'zoe@example.org', 'guide')->buyer);
    }

    public function testAnOrderNotifiedTwiceGrantsOnce(): void
    {
        $first = $this->downloads->grant('o1', 'zoe@example.org', 'guide');

        self::assertSame($first, $this->downloads->grant('o1', 'zoe@example.org', 'guide'));
        self::assertNotSame($first->id, $this->downloads->grant('o1', 'zoe@example.org', 'album')->id);
    }

    public function testAProductTheCatalogueLacksIsRefused(): void
    {
        $this->expectException(InvalidDownload::class);
        $this->expectExceptionMessageIs('The catalogue has no product poster.');

        $this->downloads->grant('o1', 'zoe@example.org', 'poster');
    }

    #[TestWith(['o 1', 'zoe@example.org', 'guide', null])]
    #[TestWith(['o1', 'zoe', 'guide', null])]
    #[TestWith(['o1', 'zoe@example.org', 'gu ide', null])]
    #[TestWith(['o1', 'zoe@example.org', 'guide', ''])]
    public function testMalformedValuesAreRefused(string $order, string $email, string $product, ?string $buyer): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->downloads->grant($order, $email, $product, $buyer);
    }

    public function testARefundRevokesEveryRightOfTheOrderOnce(): void
    {
        $guide = $this->downloads->grant('o1', 'zoe@example.org', 'guide');
        $this->clock->modify('+1 minute');
        $album = $this->downloads->grant('o1', 'zoe@example.org', 'album');
        $other = $this->downloads->grant('o2', 'zoe@example.org', 'album');
        $this->clock->modify('+1 day');

        self::assertSame([$guide->id, $album->id], array_map(static fn (Entitlement $right): string => $right->id, $this->downloads->revokeOrder('o1')));
        self::assertEquals($this->clock->now(), $this->store->find($guide->id)?->revokedAt);
        self::assertSame([], $this->downloads->revokeOrder('o1'));
        self::assertFalse($this->store->find($other->id)?->isRevoked());
    }

    public function testTheRightsRevokedAreGivenAsTheStoreKeepsThem(): void
    {
        $album = $this->downloads->grant('o1', 'zoe@example.org', 'album');
        $guide = $this->downloads->grant('o1', 'zoe@example.org', 'guide');
        $this->store->revoke($album->id, new DateTimeImmutable('2026-01-01 UTC'));

        $revoked = $this->downloads->revokeOrder('o1');

        self::assertEquals([$this->store->find($guide->id)], $revoked);
        self::assertEquals($this->clock->now(), $revoked[0]->revokedAt);
        self::assertSame([], $this->downloads->revokeOrder('o1'));
    }

    public function testTheRightsOfAnOrderAreGivenBackWhenItsRefundFails(): void
    {
        $right = $this->downloads->grant('o1', 'zoe@example.org', 'guide');
        $other = $this->downloads->grant('o2', 'zoe@example.org', 'guide');
        self::assertSame([], $this->downloads->restoreOrder('o1'), 'Nothing was revoked.');

        $this->downloads->revokeOrder('o1');
        $this->downloads->revokeOrder('o2');

        self::assertEquals([$right], $this->downloads->restoreOrder('o1'));
        self::assertEquals([$right], array_column($this->downloads->shelf($this->pageOf('zoe@example.org'))->holdings ?? [], 'entitlement'));
        self::assertTrue($this->store->find($other->id)?->isRevoked());
        self::assertSame([], $this->downloads->restoreOrder('o9'));
        self::assertCount(1, $this->downloads->revokeOrder('o1'), 'A right given back is revoked again.');
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function buyers(): iterable
    {
        yield 'spaces' => ["  Zoé \n Côté ", 'Zoé Côté'];
        yield 'the longest beside o1' => [str_repeat('é', 195), str_repeat('é', 195)];
        yield 'one more' => [str_repeat('é', 196), null];
        yield 'nothing' => ['  ', null];
        yield 'an invisible character' => ["Zoé\u{200C}Côté", null];
        yield 'no UTF-8' => ["Zo\xE9", null];
    }

    #[DataProvider('buyers')]
    public function testTheNameOfTheBuyerFitsTheMarkBesideTheOrder(string $name, ?string $stamped): void
    {
        if (null === $stamped) {
            $this->expectException(InvalidDownload::class);
            $this->expectExceptionMessageIsOrContains('The name of the buyer cannot be stamped: The text of a mark ');
        }

        self::assertSame($stamped, Downloads::stampedName($name, 'o1'));
        self::assertSame($stamped, $this->downloads->grant('o1', 'zoe@example.org', 'guide', $name)->buyer);
    }

    public function testANameThatCannotBeStampedIsAnInvalidDownload(): void
    {
        $this->expectException(InvalidDownload::class);

        $this->downloads->grant('o1', 'zoe@example.org', 'guide', '');
    }

    public function testAPurchaseWhoseMarkDoesNotHoldIsStampedWithItsOrderAlone(): void
    {
        $this->catalog->put(Books::guide(watermark: true));
        $email = str_repeat('a', 60).'@'.implode('.', array_fill(0, 3, str_repeat('b', 45))).'.org';
        $long = $this->downloads->grant('o1', $email, 'guide');
        $old = $this->store->add(new Entitlement('old', 'zoe@example.org', 'o2', 'guide', ['book'], "Zoé\u{200C}", $this->clock->now()));

        self::assertSame('o1', $this->deliver($this->downloads->link($this->pageOf($email), $long->id, 'book', 'pdf', self::URL))->mark?->text);
        self::assertSame('o2', $this->deliver($this->downloads->link($this->pageOf('zoe@example.org'), $old->id, 'book', 'pdf', self::URL))->mark?->text);
    }

    public function testASecretDrawnOpensNoPageUntilItIsGivenToTheAddress(): void
    {
        $previous = $this->pageOf('zoe@example.org');
        $secret = Downloads::drawSecret();

        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/D', $secret);
        self::assertNotSame($secret, Downloads::drawSecret());
        self::assertNull($this->downloads->shelf($secret));
        self::assertNotNull($this->downloads->shelf($previous));

        $this->downloads->openPage(' zoe@EXAMPLE.org', $secret);
        self::assertSame('zoe@example.org', $this->downloads->shelf($secret)?->email);
        self::assertNull($this->downloads->shelf($previous));
    }

    public function testTheDownloadPageListsThePurchasesOfItsAddress(): void
    {
        $guide = $this->downloads->grant('o1', 'zoe@example.org', 'guide');
        $this->clock->modify('+1 hour');
        $album = $this->downloads->grant('o2', 'zoe@EXAMPLE.org', 'album');
        $this->downloads->grant('o3', 'other@example.org', 'album');
        $secret = $this->downloads->issuePage('zoe@Example.org');

        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/D', $secret);

        $shelf = $this->downloads->shelf($secret);

        self::assertInstanceOf(Shelf::class, $shelf);
        self::assertSame('zoe@example.org', $shelf->email);
        self::assertSame([$album->id, $guide->id], array_map(static fn (Holding $holding): string => $holding->entitlement->id, $shelf->holdings));
        self::assertSame('guide', $shelf->holdings[1]->product->id);
        self::assertSame(['book', 'map'], array_map(static fn (File $file): string => $file->id, $shelf->holdings[1]->files));
    }

    public function testTwoMailboxesThatDifferInCaseOnlyKeepTheirOwnPage(): void
    {
        $upper = $this->downloads->grant('o1', 'Zoe@example.org', 'guide');
        $lower = $this->downloads->grant('o2', 'zoe@example.org', 'album');
        $secret = $this->downloads->issuePage('zoe@example.org');

        self::assertSame([$lower->id], array_map(static fn (Holding $holding): string => $holding->entitlement->id, $this->downloads->shelf($secret)->holdings ?? []));
        self::assertSame([$upper->id], array_map(static fn (Holding $holding): string => $holding->entitlement->id, $this->downloads->shelf($this->downloads->issuePage('Zoe@EXAMPLE.org'))->holdings ?? []));

        $this->expectException(DownloadRefused::class);

        $this->downloads->link($secret, $upper->id, 'book', 'pdf', 'https://shop.example/download');
    }

    public function testANewPageEndsThePreviousOne(): void
    {
        $first = $this->downloads->issuePage('zoe@example.org');
        $second = $this->downloads->issuePage('zoe@example.org');

        self::assertNotSame($first, $second);
        self::assertNull($this->downloads->shelf($first));
        self::assertInstanceOf(Shelf::class, $this->downloads->shelf($second));
        self::assertSame([], $this->downloads->shelf($second)->holdings);
        self::assertNull($this->downloads->shelf('nothing'));
    }

    public function testThePageLeavesOutRevokedPurchasesAndProductsNoLongerInTheCatalogue(): void
    {
        $this->downloads->grant('o1', 'zoe@example.org', 'guide');
        $album = $this->downloads->grant('o2', 'zoe@example.org', 'album');
        $this->store->add(new Entitlement('gone', 'zoe@example.org', 'o3', 'poster', ['p'], null, $this->clock->now()));
        $this->downloads->revokeOrder('o1');
        $shelf = $this->downloads->shelf($this->downloads->issuePage('zoe@example.org'));

        self::assertSame([$album->id], array_map(static fn (Holding $holding): string => $holding->entitlement->id, $shelf->holdings ?? []));
    }

    public function testTheRightIsFixedAtPurchase(): void
    {
        $right = $this->downloads->grant('o1', 'zoe@example.org', 'guide');
        $guide = Books::guide();
        $this->catalog->put(new Product('guide', [
            $guide->files[0]->withdraw()->revised('2.0', [Books::pdf('books/guide-2.pdf')]),
            $guide->files[1],
            new File('bonus', 'Bonus', '1', [Books::pdf('books/bonus.pdf')]),
            new File('addon', 'Add-on', '1', [Books::pdf('books/addon.pdf')], forEarlierBuyers: false),
        ]));
        $shelf = $this->downloads->shelf($this->downloads->issuePage('zoe@example.org'));

        self::assertSame(['book', 'map', 'bonus'], array_map(static fn (File $file): string => $file->id, $shelf->holdings[0]->files ?? []));
        self::assertSame('books/guide-2.pdf', $this->deliver($this->downloads->link($this->pageOf('zoe@example.org'), $right->id, 'book', 'pdf', self::URL))->format->key);

        $later = $this->downloads->grant('o2', 'ada@example.org', 'guide');

        self::assertSame(['map', 'bonus', 'addon'], $later->files);
    }

    public function testALinkIsSignedForItsLifetime(): void
    {
        $right = $this->downloads->grant('o1', 'zoe@example.org', 'guide');
        $link = $this->downloads->link($this->downloads->issuePage('zoe@example.org'), $right->id, 'book', 'epub', self::URL);

        self::assertStringStartsWith(self::URL.'?_expiration='.new DateTimeImmutable('2026-12-05 10:15:00 UTC')->getTimestamp().'&_hash=', $link);
        self::assertStringContainsString('&entitlement='.$right->id.'&file=book&format=epub', $link);

        $delivery = $this->deliver($link);

        self::assertSame([$right->id, 'book', 'epub', null], [$delivery->entitlement->id, $delivery->file->id, $delivery->format->name, $delivery->mark]);

        $this->clock->modify('+14 minutes 59 seconds');
        self::assertSame('book', $this->deliver($link)->file->id);

        $this->clock->modify('+1 second');
        $this->expectException(DownloadRefused::class);
        $this->expectExceptionMessageIs('The download link has expired.');

        $this->deliver($link);
    }

    public function testALinkKeepsTheQueryOfTheRoute(): void
    {
        $right = $this->downloads->grant('o1', 'zoe@example.org', 'guide');
        $link = $this->downloads->link($this->downloads->issuePage('zoe@example.org'), $right->id, 'book', 'pdf', self::URL.'?lang=fr');

        self::assertStringContainsString('lang=fr', $link);
        self::assertSame('pdf', $this->deliver($link)->format->name);
    }

    #[TestWith([60])]
    #[TestWith([86_400])]
    public function testTheLifetimeOfALinkIsChosen(int $lifetime): void
    {
        $downloads = new Downloads($this->store, $this->catalog, new UriSigner('secret', clock: $this->clock), $this->clock, $lifetime);
        $right = $downloads->grant('o1', 'zoe@example.org', 'guide');
        $link = $downloads->link($downloads->issuePage('zoe@example.org'), $right->id, 'book', 'pdf', self::URL);

        self::assertStringContainsString('_expiration='.($this->clock->now()->getTimestamp() + $lifetime).'&', $link);
    }

    #[TestWith([59])]
    #[TestWith([86_401])]
    public function testALifetimeOutOfBoundsIsRefused(int $lifetime): void
    {
        $this->expectException(InvalidDownload::class);
        $this->expectExceptionMessageIs('A download link works for 60 to 86400 seconds.');

        new Downloads($this->store, $this->catalog, new UriSigner('secret'), $this->clock, $lifetime);
    }

    public function testAnAlteredLinkIsRefused(): void
    {
        $right = $this->downloads->grant('o1', 'zoe@example.org', 'guide');
        $link = $this->downloads->link($this->downloads->issuePage('zoe@example.org'), $right->id, 'book', 'pdf', self::URL);

        $this->expectException(DownloadRefused::class);
        $this->expectExceptionMessageIs('The download link is not signed by this application.');

        $this->deliver(str_replace('format=pdf', 'format=epub', $link));
    }

    public function testAnUnsignedLinkIsRefused(): void
    {
        $this->expectException(DownloadRefused::class);
        $this->expectExceptionMessageIs('The download link is not signed by this application.');

        $this->deliver(self::URL.'?entitlement=a&file=book&format=pdf');
    }

    public function testALinkToAPurchaseRevokedSinceIsRefused(): void
    {
        $right = $this->downloads->grant('o1', 'zoe@example.org', 'guide');
        $link = $this->downloads->link($this->downloads->issuePage('zoe@example.org'), $right->id, 'book', 'pdf', self::URL);
        $this->downloads->revokeOrder('o1');

        $this->expectException(DownloadRefused::class);
        $this->expectExceptionMessageIs('The purchase was revoked.');

        $this->deliver($link);
    }

    public function testALinkToAPurchaseNoLongerKeptIsRefused(): void
    {
        $right = $this->downloads->grant('o1', 'zoe@example.org', 'guide');
        $link = $this->downloads->link($this->downloads->issuePage('zoe@example.org'), $right->id, 'book', 'pdf', self::URL);
        $this->store->reset();

        $this->expectException(DownloadRefused::class);
        $this->expectExceptionMessageIs('The download link names no purchase.');

        $this->deliver($link);
    }

    public function testALinkToAFileNoLongerOfferedIsRefused(): void
    {
        $right = $this->downloads->grant('o1', 'zoe@example.org', 'guide');
        $link = $this->downloads->link($this->downloads->issuePage('zoe@example.org'), $right->id, 'book', 'epub', self::URL);
        $this->catalog->put(new Product('guide', [Books::guide()->files[0]->revised('2', [Books::pdf()])]));

        $this->expectException(DownloadRefused::class);
        $this->expectExceptionMessageIs('The purchase holds no such file in this format.');

        $this->deliver($link);
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function refusedLinks(): iterable
    {
        yield 'another page' => ['other', 'mine', 'book', 'pdf'];
        yield 'an unknown purchase' => ['mine', 'unknown', 'book', 'pdf'];
        yield 'a purchase of another address' => ['mine', 'theirs', 'book', 'pdf'];
        yield 'an unknown page' => ['none', 'mine', 'book', 'pdf'];
        yield 'an unknown file' => ['mine', 'mine', 'poster', 'pdf'];
        yield 'an unknown format' => ['mine', 'mine', 'book', 'mp3'];
        yield 'a file kept for later buyers' => ['mine', 'mine', 'addon', 'pdf'];
        yield 'a product gone from the catalogue' => ['mine', 'gone', 'book', 'pdf'];
        yield 'a revoked purchase' => ['mine', 'revoked', 'book', 'pdf'];
    }

    #[DataProvider('refusedLinks')]
    public function testALinkIsSignedOnlyForAFileOfAPurchaseOnThePage(string $page, string $purchase, string $file, string $format): void
    {
        $this->catalog->put(new Product('guide', [...Books::guide()->files, new File('addon', 'Add-on', '1', [Books::pdf()], forEarlierBuyers: false)]));
        $rights = [
            'mine' => new Entitlement('mine', 'zoe@example.org', 'o1', 'guide', ['book', 'map'], null, $this->clock->now()),
            'theirs' => $this->downloads->grant('o2', 'ada@example.org', 'guide'),
            'gone' => new Entitlement('gone', 'zoe@example.org', 'o3', 'poster', ['book'], null, $this->clock->now()),
            'revoked' => new Entitlement('revoked', 'zoe@example.org', 'o4', 'guide', ['book'], null, $this->clock->now(), $this->clock->now()),
        ];

        foreach ($rights as $right) {
            $this->store->add($right);
        }

        $pages = ['mine' => $this->downloads->issuePage('zoe@example.org'), 'other' => $this->downloads->issuePage('ada@example.org'), 'none' => 'none'];

        $this->expectException(DownloadRefused::class);

        $this->downloads->link($pages[$page], $rights[$purchase]->id ?? $purchase, $file, $format, self::URL);
    }

    public function testThePdfOfAStampedProductCarryTheBuyersMark(): void
    {
        $this->catalog->put(Books::guide(watermark: true));
        $named = $this->downloads->grant('o1', 'zoe@example.org', 'guide', 'Zoé Côté');
        $unnamed = $this->downloads->grant('o2', 'ada@example.org', 'guide');

        self::assertSame('Zoé Côté · o1', $this->deliver($this->downloads->link($this->pageOf('zoe@example.org'), $named->id, 'book', 'pdf', self::URL))->mark?->text);
        self::assertNull($this->deliver($this->downloads->link($this->pageOf('zoe@example.org'), $named->id, 'book', 'epub', self::URL))->mark);
        self::assertSame('ada@example.org · o2', $this->deliver($this->downloads->link($this->pageOf('ada@example.org'), $unnamed->id, 'book', 'pdf', self::URL))->mark?->text);
    }

    public function testThePdfOfAProductNotStampedCarryNoMark(): void
    {
        $right = $this->downloads->grant('o1', 'zoe@example.org', 'guide', 'Zoé');

        self::assertNull($this->deliver($this->downloads->link($this->pageOf('zoe@example.org'), $right->id, 'book', 'pdf', self::URL))->mark);
    }

    public function testTheOwnersOfAProductAreFound(): void
    {
        $this->downloads->grant('o1', 'zoe@example.org', 'guide');
        $this->downloads->grant('o2', 'ada@example.org', 'album');

        self::assertSame(['zoe@example.org'], $this->downloads->owners('guide'));
    }

    private function pageOf(string $email): string
    {
        return $this->downloads->issuePage($email);
    }

    private function deliver(string $link): Delivery
    {
        return $this->downloads->deliver(Request::create($link));
    }
}
