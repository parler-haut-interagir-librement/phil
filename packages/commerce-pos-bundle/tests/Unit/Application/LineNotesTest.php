<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommercePosBundle\Application\LineNotes;
use Phil\CommercePosBundle\Domain\Exception\PosRefused;
use Phil\CommercePosBundle\Domain\Model\LineNote;
use Phil\CommercePosBundle\Tests\Unit\Support\Till;
use Phil\DddBundle\Domain\Exception\InvalidValue;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * "Gift wrap", "for Marie": a free note on a line of the cart, for the receipt.
 */
#[CoversClass(LineNotes::class)]
#[CoversClass(LineNote::class)]
#[CoversClass(PosRefused::class)]
final class LineNotesTest extends TestCase
{
    public function testANoteIsWrittenRewrittenAndRemoved(): void
    {
        $till = new Till();
        $order = $till->cart(['GAME' => 1, 'TEA' => 2]);
        $game = SellableReference::of('product', 'GAME');

        $till->lineNotes->write($order, $game, 'Emballer en cadeau');
        self::assertSame(['product:GAME' => 'Emballer en cadeau'], $till->lineNotes->of($order));

        $written = $till->pos->findLineNote('A-1', 'product:GAME');
        $till->lineNotes->write($order, $game, 'Pour Marie');
        self::assertSame(['product:GAME' => 'Pour Marie'], $till->lineNotes->of($order));
        self::assertSame($written, $till->pos->findLineNote('A-1', 'product:GAME'));
        self::assertCount(1, $till->pos->lineNotes);

        $till->lineNotes->write($order, $game, '  ');
        self::assertSame([], $till->lineNotes->of($order));
        self::assertSame([], $till->pos->lineNotes);

        // Removing a note never written changes nothing.
        $till->lineNotes->write($order, $game, '');
        self::assertSame([], $till->pos->lineNotes);
    }

    public function testTheNotesOfAnOrderAreItsOwnInTheOrderOfTheirLines(): void
    {
        $till = new Till();
        $order = $till->cart(['TEA' => 1, 'GAME' => 1]);
        $other = $till->cart(['TEA' => 1], 'A-2');

        $till->lineNotes->write($order, SellableReference::of('product', 'TEA'), 'Sans sucre');
        $till->lineNotes->write($order, SellableReference::of('product', 'GAME'), 'Pour Marie');
        $till->lineNotes->write($other, SellableReference::of('product', 'TEA'), 'Autre');

        self::assertSame(['product:GAME' => 'Pour Marie', 'product:TEA' => 'Sans sucre'], $till->lineNotes->of($order));
        self::assertSame(['product:TEA' => 'Autre'], $till->lineNotes->of($other));
    }

    public function testALineRemovedSinceKeepsItsNoteOffTheReceipt(): void
    {
        $till = new Till();
        $order = $till->cart(['GAME' => 1, 'TEA' => 1]);
        $till->lineNotes->write($order, SellableReference::of('product', 'GAME'), 'Pour Marie');

        $till->modifier->remove($order, SellableReference::of('product', 'GAME'));

        self::assertSame([], $till->lineNotes->of($order));
    }

    public function testANoteIsWrittenOnALineOfTheCartOnly(): void
    {
        $till = new Till();
        $order = $till->cart(['TEA' => 1]);

        try {
            $till->lineNotes->write($order, SellableReference::of('product', 'GAME'), 'Pour Marie');
            self::fail('A line the cart does not hold takes no note.');
        } catch (PosRefused $posRefused) {
            self::assertSame('The order A-1 has no line product:GAME.', $posRefused->getMessage());
        }

        $session = $till->sessions->open('front', 'ada', Money::of(0, Currency::of('CAD')), new DateTimeImmutable('2026-12-12 10:00:00'));
        $till->checkout->ring($order, $session, 'ada', new DateTimeImmutable('2026-12-12 10:00:00'));

        $this->expectExceptionObject(PosRefused::notACart('A-1'));
        $till->lineNotes->write($order, SellableReference::of('product', 'TEA'), 'Trop tard');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedNotes(): iterable
    {
        yield 'a line feed' => ["Pour\nMarie"];
        yield 'an escape' => ["Pour \e@Marie"];
        yield 'a line feed at the end' => ["Pour Marie\n"];
        yield 'a next line, a control of Unicode' => ["Pour\u{85}Marie"];
        yield 'one character too many' => [str_repeat('é', 65)];
    }

    #[DataProvider('refusedNotes')]
    public function testANoteIsOneLineOfAtMost64Characters(string $note): void
    {
        $this->expectExceptionObject(InvalidValue::because('A line note is 1 to 64 characters on one line.'));

        LineNote::of('A-1', 'product:TEA', $note);
    }

    public function testANoteOf64CharactersIsKept(): void
    {
        $note = LineNote::of('A-1', 'product:TEA', str_repeat('é', 64));

        self::assertSame(64, mb_strlen($note->note()));
        self::assertSame('Échange accepté', LineNote::of('A-1', 'product:TEA', 'Échange accepté')->note());
        $this->expectExceptionObject(InvalidValue::because('A line note is 1 to 64 characters on one line.'));
        $note->rewrite(' ');
    }
}
