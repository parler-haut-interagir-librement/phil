<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplayBundle\Tests\Unit\Application;

use DateTimeZone;
use Phil\TimezoneDisplay\DisplayTimeZone;
use Phil\TimezoneDisplay\Exception\InvalidTimeZone;
use Phil\TimezoneDisplayBundle\Application\VisitorTimeZone;
use Phil\TimezoneDisplayBundle\Tests\Unit\Fixture\CountingStore;
use Phil\TimezoneDisplayBundle\Tests\Unit\Fixture\SignedIn;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(VisitorTimeZone::class)]
final class VisitorTimeZoneTest extends TestCase
{
    private CountingStore $store;

    private SignedIn $current;

    private VisitorTimeZone $zones;

    protected function setUp(): void
    {
        $this->store = new CountingStore();
        $this->current = new SignedIn('ada');
        $this->zones = new VisitorTimeZone(new DisplayTimeZone(new DateTimeZone('America/Toronto')), $this->store, $this->current);
    }

    public function testTheAccountsZoneComesFirstThenTheEventsThenTheSites(): void
    {
        $paris = new DateTimeZone('Europe/Paris');

        self::assertSame('America/Toronto', $this->zones->resolve()->getName());
        self::assertSame($paris, $this->zones->resolve($paris));

        $this->zones->reset();
        $this->store->save('ada', new DateTimeZone('Asia/Kolkata'));

        self::assertSame('Asia/Kolkata', $this->zones->resolve($paris)->getName());
    }

    public function testAVisitorWithoutAnAccountGetsTheEventsOrTheSitesZoneAndNoOffer(): void
    {
        $this->current->account = null;
        $this->store->save('ada', new DateTimeZone('Asia/Kolkata'));

        self::assertSame('America/Toronto', $this->zones->resolve()->getName());
        self::assertFalse($this->zones->shouldOffer());
        self::assertFalse($this->zones->accept('Europe/Paris'));
        self::assertFalse($this->zones->decline());
        self::assertSame(0, $this->store->reads);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unkeptIdentifiers(): iterable
    {
        yield 'empty' => [''];
        yield 'longer than 191 bytes' => [str_repeat('é', 96)];
    }

    #[DataProvider('unkeptIdentifiers')]
    public function testAnIdentifierNoStoreKeepsIsAVisitorWithoutAnAccount(string $account): void
    {
        $this->current->account = $account;

        self::assertFalse($this->zones->shouldOffer());
        self::assertFalse($this->zones->decline());
        self::assertSame(0, $this->store->reads);
    }

    public function testAnIdentifierOf191BytesIsAnAccount(): void
    {
        $this->current->account = str_repeat('a', 191);

        self::assertTrue($this->zones->shouldOffer());
    }

    public function testTheOfferGoesOnlyToAnAccountWithoutAZoneThatDidNotDecline(): void
    {
        self::assertTrue($this->zones->shouldOffer());

        self::assertTrue($this->zones->decline());
        self::assertFalse($this->zones->shouldOffer());
        self::assertTrue($this->store->hasDeclined('ada'));

        $this->current->account = 'bob';
        $this->store->save('bob', new DateTimeZone('Europe/Paris'));

        self::assertFalse($this->zones->shouldOffer());
    }

    public function testAcceptingSavesTheZoneAndEndsTheOffer(): void
    {
        self::assertTrue($this->zones->shouldOffer());
        self::assertTrue($this->zones->accept('Asia/Calcutta'));

        self::assertSame('Asia/Calcutta', $this->store->zoneOf('ada')?->getName());
        self::assertSame('Asia/Calcutta', $this->zones->resolve()->getName());
        self::assertFalse($this->zones->shouldOffer());
    }

    public function testAcceptingAfterDecliningClearsTheRefusalInTheRequest(): void
    {
        $this->zones->decline();

        self::assertTrue($this->zones->accept('Europe/Paris'));
        self::assertFalse($this->store->hasDeclined('ada'));
        self::assertSame('Europe/Paris', $this->zones->resolve()->getName());
    }

    public function testDecliningKeepsAZoneAlreadySaved(): void
    {
        $this->store->save('ada', new DateTimeZone('Europe/Paris'));

        self::assertTrue($this->zones->decline());
        self::assertSame('Europe/Paris', $this->zones->resolve()->getName());
    }

    public function testAnAnswerFromASecondTabDoesNotReplaceAZoneChosenSince(): void
    {
        $this->store->save('ada', new DateTimeZone('Europe/Paris'));

        self::assertFalse($this->zones->accept('Asia/Tokyo'));
        self::assertSame('Europe/Paris', $this->store->zoneOf('ada')?->getName());
    }

    public function testAZoneThatIsNotAnIanaNameIsRefusedBeforeAnythingIsRead(): void
    {
        try {
            $this->zones->accept('PST');
            self::fail('An abbreviation was accepted.');
        } catch (InvalidTimeZone) {
        }

        self::assertSame(0, $this->store->reads);
        self::assertNull($this->store->zoneOf('ada'));
    }

    public function testTheAccountIsReadOncePerRequestAndAgainAfterAReset(): void
    {
        $this->zones->resolve();
        $this->zones->resolve();
        $this->zones->shouldOffer();

        self::assertSame(2, $this->store->reads);

        $this->store->inner->save('ada', new DateTimeZone('Europe/Paris'));

        self::assertSame('America/Toronto', $this->zones->resolve()->getName());

        $this->zones->reset();

        self::assertSame('Europe/Paris', $this->zones->resolve()->getName());
    }

    public function testEachAccountIsKeptApartInTheSameProcess(): void
    {
        $this->zones->accept('Europe/Paris');
        $this->current->account = 'bob';

        self::assertSame('America/Toronto', $this->zones->resolve()->getName());
        self::assertTrue($this->zones->shouldOffer());
    }
}
