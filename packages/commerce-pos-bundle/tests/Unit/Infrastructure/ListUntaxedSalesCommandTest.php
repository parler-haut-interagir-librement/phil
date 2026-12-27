<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Tests\Unit\Infrastructure;

use Closure;
use DateTimeImmutable;
use Phil\CommercePosBundle\Application\Contract\UntaxedSales;
use Phil\CommercePosBundle\Application\UntaxedSale;
use Phil\CommercePosBundle\Infrastructure\Console\ListUntaxedSalesCommand;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(ListUntaxedSalesCommand::class)]
#[CoversClass(UntaxedSale::class)]
final class ListUntaxedSalesCommandTest extends TestCase
{
    /** @var list<array{string|null, int}> */
    private array $asked = [];

    public function testAPageListsEachSaleAndSaysHowToReadTheNext(): void
    {
        $tester = $this->list(['--limit' => '2']);

        $tester->assertCommandIsSuccessful();

        $text = $this->text($tester);
        self::assertStringContainsString('Sale Register Rung up Imported Prices Discrepancy', $text);
        self::assertStringContainsString('sale-1 front 2026-11-03T09:30:00+00:00 2026-11-03T10:00:00+00:00 taxes added -180 CAD', $text);
        self::assertStringContainsString('sale-2 front 2026-11-03T09:30:00+00:00 2026-11-03T10:00:00+00:00 taxes included 0 CAD', $text);
        self::assertStringNotContainsString('sale-3', $text);
        self::assertStringContainsString('More sales follow: --after=sale-2', $text);
        self::assertSame([[null, 3]], $this->asked);
    }

    public function testItSaysWhatItCannotTell(): void
    {
        $text = $this->text($this->list([]));

        foreach (['in minor units. Nothing was changed.', 'cannot tell why', 'prices with taxes included', 'really was exempt', 'a sale with a tax zone is never listed'] as $words) {
            self::assertStringContainsString($words, $text);
        }
    }

    public function testTheLastPageAnnouncesNoOther(): void
    {
        $text = $this->text($this->list(['--after' => 'sale-0', '--limit' => '3']));

        self::assertStringContainsString('sale-3', $text);
        self::assertStringNotContainsString('More sales follow', $text);
        self::assertSame([['sale-0', 4]], $this->asked);
    }

    public function testNothingIsLeftToList(): void
    {
        $tester = $this->list(['--after' => 'sale-3']);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('No offline sale without a tax zone is left to list.', $this->text($tester));
        self::assertStringNotContainsString('Discrepancy', $this->text($tester));
        self::assertSame([['sale-3', 51]], $this->asked);
    }

    public function testAPageIsBounded(): void
    {
        $this->list(['--limit' => '500'])->assertCommandIsSuccessful();
        $this->list(['--limit' => '1'])->assertCommandIsSuccessful();

        self::assertSame([[null, 501], [null, 2]], $this->asked);
    }

    #[DataProvider('limitsRefused')]
    public function testALimitOutOfBoundsIsRefused(string $limit): void
    {
        $tester = $this->list(['--limit' => $limit]);

        self::assertSame([Command::INVALID, []], [$tester->getStatusCode(), $this->asked]);
        self::assertStringContainsString('--limit is a whole number from 1 to 500.', $this->text($tester));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function limitsRefused(): iterable
    {
        yield 'zero' => ['0'];
        yield 'too many' => ['501'];
        yield 'a word' => ['all'];
    }

    public function testItsHelpNamesTheBounds(): void
    {
        $definition = new ListUntaxedSalesCommand($this->sales())->getDefinition();

        self::assertSame(['How many sales a page lists, 1 to 500', 'The id of the last sale of the page before'], [$definition->getOption('limit')->getDescription(), $definition->getOption('after')->getDescription()]);
    }

    /**
     * Runs the command over three sales.
     *
     * @param array<string, string> $input
     */
    private function list(array $input): CommandTester
    {
        $tester = new CommandTester(new ListUntaxedSalesCommand($this->sales()));
        $tester->execute($input);

        return $tester;
    }

    private function sales(): UntaxedSales
    {
        $asked = function (?string $after, int $limit): void {
            $this->asked[] = [$after, $limit];
        };

        return new readonly class($asked(...)) implements UntaxedSales {
            /**
             * @param Closure(string|null, int): void $asked
             */
            public function __construct(private Closure $asked)
            {
            }

            public function importedWithoutTax(?string $after, int $limit): array
            {
                ($this->asked)($after, $limit);
                $sales = array_map(static fn (int $number): UntaxedSale => new UntaxedSale('sale-'.$number, 'front', new DateTimeImmutable('2026-11-03T09:30:00Z'), new DateTimeImmutable('2026-11-03T10:00:00Z'), 2 === $number, Money::of(2 === $number ? 0 : -180, Currency::of('CAD'))), [1, 2, 3]);

                return \array_slice(array_values(array_filter($sales, static fn (UntaxedSale $sale): bool => null === $after || $sale->id > $after)), 0, $limit);
            }
        };
    }

    private function text(CommandTester $tester): string
    {
        return (string) preg_replace('/\s+/', ' ', $tester->getDisplay());
    }
}
