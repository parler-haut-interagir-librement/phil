<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Override;
use Phil\CommerceBundle\Application\ConfiguredTaxRates;
use Phil\CommerceBundle\Application\ManualDiscountProcessor;
use Phil\CommerceBundle\Application\TaxOrderProcessor;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\OrderLine;
use Phil\CommerceBundle\Domain\ValueObject\PricingContext;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommercePosBundle\Application\CashTender;
use Phil\CommercePosBundle\Application\Contract\ReferencePrices;
use Phil\CommercePosBundle\Application\DiscountLabels;
use Phil\CommercePosBundle\Application\ReceiptWording;
use Phil\CommercePosBundle\Application\RegisterCheckout;
use Phil\CommercePosBundle\Application\SaleTaxZones;
use Phil\CommercePosBundle\Application\ThermalReceipt;
use Phil\CommercePosBundle\Domain\Model\RegisterSale;
use Phil\CommercePosBundle\Domain\Receipt\ReceiptWidth;
use Phil\CommercePosBundle\Domain\ValueObject\DiscountLabel;
use Phil\CommercePosBundle\Tests\Unit\Support\Till;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The same sale printed on a 58 mm roll and on an 80 mm one: every amount whole, on its item's first line.
 */
#[CoversClass(ThermalReceipt::class)]
#[CoversClass(ReceiptWording::class)]
#[CoversClass(ReceiptWidth::class)]
final class ThermalReceiptTest extends TestCase
{
    private const array HEADER = ['Boutique du Gnome', '2026-12-12 10:00'];

    private Till $till;

    private DateTimeImmutable $at;

    #[Override]
    protected function setUp(): void
    {
        $this->till = new Till([new ManualDiscountProcessor(), new TaxOrderProcessor(new ConfiguredTaxRates(['standard' => ['QC' => ['TPS' => '5', 'TVQ' => '9.975']]]))]);
        $this->at = new DateTimeImmutable('2026-12-12 10:00:00');
    }

    public function testASaleOnA58MillimetreRollKeepsEachAmountWhole(): void
    {
        [$order, $sale, $tender] = $this->convention();

        self::assertSame([
            '       Boutique du Gnome',
            '        2026-12-12 10:00',
            'Commande A-1',
            '--------------------------------',
            'Les aventuriers du rail — 124,95',
            'édition anniversaire',
            'Product GAME               84,00',
            '  2 x 42,00',
            '  Boîte abîmée            -16,80',
            '  * Emballer en cadeau pour',
            '  Marie, merci beaucoup',
            '--------------------------------',
            'Sous-total                192,15',
            'Pourboire                   5,00',
            'TPS                         9,61',
            'TVQ                        19,16',
            'Total CAD                 225,92',
            '--------------------------------',
            'Espèces                   225,92',
            'Arrondi                    -0,02',
            'Reçu                      300,00',
            'Monnaie                    74,10',
        ], $this->receipt()->lines($order, $sale, ReceiptWidth::Narrow, self::HEADER, $tender));
    }

    public function testTheSameSaleOnAn80MillimetreRoll(): void
    {
        [$order, $sale, $tender] = $this->convention();

        self::assertSame([
            '               Boutique du Gnome',
            '                2026-12-12 10:00',
            'Commande A-1',
            '------------------------------------------------',
            'Les aventuriers du rail — édition         124,95',
            'anniversaire',
            'Product GAME                               84,00',
            '  2 x 42,00',
            '  Boîte abîmée                            -16,80',
            '  * Emballer en cadeau pour Marie, merci',
            '  beaucoup',
            '------------------------------------------------',
            'Sous-total                                192,15',
            'Pourboire                                   5,00',
            'TPS                                         9,61',
            'TVQ                                        19,16',
            'Total CAD                                 225,92',
            '------------------------------------------------',
            'Espèces                                   225,92',
            'Arrondi                                    -0,02',
            'Reçu                                      300,00',
            'Monnaie                                    74,10',
        ], $this->receipt()->lines($order, $sale, ReceiptWidth::Wide, self::HEADER, $tender));
    }

    public function testTaxesIncludedAndTheSavingAreShownAfterTheTotal(): void
    {
        $session = $this->till->sessions->open('front', 'ada', $this->cad(0), $this->at, true);
        $other = $this->till->cart(['TEA' => 1], 'A-0');
        $this->till->checkout->start($other, $session);
        $this->till->checkout->ring($other, $session, 'ada', $this->at);
        $this->till->registerPayments->recorded($other, $session, 'debit', $this->cad(499), null, $this->at);

        $order = $this->cart(['MUG' => 1]);
        $this->till->checkout->start($order, $session);
        $sale = $this->withReferencePrices(['MUG' => $this->cad(1_500)])->ring($order, $session, 'ada', $this->at);
        $this->till->registerPayments->recorded($order, $session, 'debit', $this->cad(1_200), '123456', $this->at);

        self::assertSame(
            "Order A-1\n"
            ."--------------------------------\n"
            ."Product MUG                12.00\n"
            ."--------------------------------\n"
            ."Subtotal                   12.00\n"
            ."Total CAD                  12.00\n"
            ."Incl. TPS                   0.52\n"
            ."Incl. TVQ                   1.04\n"
            ."--------------------------------\n"
            ."debit                      12.00\n"
            ."--------------------------------\n"
            ."You save                    3.00\n",
            new ThermalReceipt($this->till->pos, $this->till->lineNotes)->text($order, $sale, ReceiptWidth::Narrow),
        );
    }

    public function testCashWithoutRoundingPrintsNone(): void
    {
        $session = $this->till->sessions->open('front', 'ada', $this->cad(0), $this->at);
        $order = $this->till->cart(['MUG' => 1]);
        $sale = $this->till->checkout->ring($order, $session, 'ada', $this->at);
        $tender = $this->till->registerPayments->cash($order, $session, $this->cad(2_000), 'ada', $this->at);

        self::assertSame([
            'Order A-1',
            '--------------------------------',
            'Product MUG                12.00',
            '--------------------------------',
            'Subtotal                   12.00',
            'Total CAD                  12.00',
            '--------------------------------',
            'cash                       12.00',
            'Tendered                   20.00',
            'Change                      8.00',
        ], new ThermalReceipt($this->till->pos, $this->till->lineNotes)->lines($order, $sale, ReceiptWidth::Narrow, [], $tender));
    }

    public function testAWordWiderThanTheRoomLeftIsCut(): void
    {
        $session = $this->till->sessions->open('front', 'ada', $this->cad(0), $this->at);
        $order = $this->till->cart(['TEA' => 1]);
        $this->till->lineNotes->write($order, SellableReference::of('product', 'TEA'), str_repeat('x', 64));
        $sale = $this->till->checkout->ring($order, $session, 'ada', $this->at);

        $lines = new ThermalReceipt($this->till->pos, $this->till->lineNotes)->lines($order, $sale, ReceiptWidth::Narrow, [str_repeat('0123456789', 4).'  ok ']);

        self::assertSame([
            '01234567890123456789012345678901',
            '          23456789 ok',
            'Order A-1',
            '--------------------------------',
            'Product TEA                 4.99',
            '  *',
            '  '.str_repeat('x', 30),
            '  '.str_repeat('x', 30),
            '  xxxx',
        ], \array_slice($lines, 0, 9));
    }

    public function testATextKeepsASpaceBeforeItsAmountCountedInCharacters(): void
    {
        $session = $this->till->sessions->open('front', 'ada', $this->cad(0), $this->at);
        $order = $this->till->cart(['GAME' => 1, 'TEA' => 1]);
        $labels = new DiscountLabels($this->till->modifier, [DiscountLabel::amount('A', 100, 'Boîte abîmée, coins pliés'), DiscountLabel::amount('B', 100, 'Abîmé élimé écorné ôtée')]);
        $labels->apply($order, 'A', 'ada', SellableReference::of('product', 'GAME'));
        $labels->apply($order, 'B', 'ada', SellableReference::of('product', 'TEA'));

        $sale = $this->till->checkout->ring($order, $session, 'ada', $this->at);
        $this->till->registerPayments->recorded($order, $session, 'debit', $this->cad(1_000), null, $this->at);
        $this->till->registerPayments->recorded($order, $session, 'credit', $this->cad(2_499), null, $this->at);

        self::assertSame([
            str_repeat('x', 32),
            '    '.str_repeat('é', 20).' ok',
            str_repeat('é', 32),
            str_repeat(' ', 12).str_repeat('é', 8),
            'Order A-1',
            '--------------------------------',
            'Product GAME               42.00',
            '  Boîte abîmée, coins      -1.00',
            '  pliés',
            'Product TEA                 4.99',
            '  Abîmé élimé écorné ôtée  -1.00',
            '--------------------------------',
            'Subtotal                   44.99',
            'Total CAD                  44.99',
            '--------------------------------',
            'debit                      10.00',
            'credit                     24.99',
        ], new ThermalReceipt($this->till->pos, $this->till->lineNotes)->lines($order, $sale, ReceiptWidth::Narrow, [str_repeat('x', 32), str_repeat('é', 20).' ok', str_repeat('é', 40)]));
    }

    public function testNoControlCharacterReachesThePrinter(): void
    {
        $session = $this->till->sessions->open('front', 'ada', $this->cad(0), $this->at);
        $order = $this->till->cart(['TEA' => 1]);
        $sale = $this->till->checkout->ring($order, $session, 'ada', $this->at);

        // ESC p opens the cash drawer, GS V cuts the roll; a byte that is not UTF-8 is printed as a question mark.
        $lines = new ThermalReceipt($this->till->pos, $this->till->lineNotes)->lines($order, $sale, ReceiptWidth::Narrow, ["Gnome\x1Bp\x00\x19\u{FA}", "Caisse\n2\x1DV\x00\xFF"]);

        self::assertSame([str_repeat(' ', 11)."Gnome p \u{FA}", str_repeat(' ', 10).'Caisse 2 V ?', 'Order A-1'], \array_slice($lines, 0, 3));
    }

    public function testAMethodNamedByTheStoreReadsItsWay(): void
    {
        $wording = new ReceiptWording(methods: ['debit' => 'Débit']);

        self::assertSame(['Débit', 'credit'], [$wording->method('debit'), $wording->method('credit')]);
        self::assertSame([32, 48], [ReceiptWidth::Narrow->value, ReceiptWidth::Wide->value]);
    }

    /**
     * Two copies of a game on a damaged box with a note, a long French name, a tip, the taxes added, paid in cash.
     *
     * @return array{Order, RegisterSale, CashTender}
     */
    private function convention(): array
    {
        $session = $this->till->sessions->open('front', 'ada', $this->cad(0), $this->at);
        $order = $this->cart(['RAIL' => 1, 'GAME' => 2]);
        $game = SellableReference::of('product', 'GAME');
        new DiscountLabels($this->till->modifier, [DiscountLabel::share('DMG-20', 2_000, 'Boîte abîmée')])->apply($order, 'DMG-20', 'ada', $game);
        $this->till->lineNotes->write($order, $game, 'Emballer en cadeau pour Marie, merci beaucoup');
        $this->till->checkout->tip($order, $this->cad(500));

        $sale = $this->till->checkout->ring($order, $session, 'ada', $this->at);

        return [$order, $sale, $this->till->registerPayments->cash($order, $session, $this->cad(30_000), 'ada', $this->at)];
    }

    private function receipt(): ThermalReceipt
    {
        return new ThermalReceipt($this->till->pos, $this->till->lineNotes, new ReceiptWording('Commande', 'Sous-total', 'Total', 'Incl.', 'Arrondi', 'Reçu', 'Monnaie', 'Vous économisez', ',', ['cash' => 'Espèces']));
    }

    /**
     * @param array<string, int> $lines
     */
    private function cart(array $lines): Order
    {
        $order = Order::open('A-1', Currency::of('CAD'));
        $order->changeTaxZone('QC');

        foreach ($lines as $product => $quantity) {
            $this->till->modifier->add($order, SellableReference::of('product', $product), $quantity, PricingContext::of($quantity, $this->at));
        }

        $this->till->orders->add($order);

        return $order;
    }

    /**
     * @param array<string, Money> $references
     */
    private function withReferencePrices(array $references): RegisterCheckout
    {
        return new RegisterCheckout($this->till->modifier, $this->till->orders, $this->till->registers, $this->till->pos, new SaleTaxZones($this->till->pos, $this->till->channels), 'Pourboire', new readonly class($references) implements ReferencePrices {
            /**
             * @param array<string, Money> $references
             */
            public function __construct(
                private array $references,
            ) {
            }

            #[Override]
            public function referenceUnitPrice(OrderLine $line, Order $order): ?Money
            {
                return $this->references[$line->reference->id] ?? null;
            }
        });
    }

    private function cad(int $minorUnits): Money
    {
        return Money::of($minorUnits, Currency::of('CAD'));
    }
}
