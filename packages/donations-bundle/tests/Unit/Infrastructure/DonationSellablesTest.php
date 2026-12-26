<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\CommerceBundle\Domain\Exception\InvalidConfiguration;
use Phil\CommerceBundle\Domain\ValueObject\LineConfiguration;
use Phil\CommerceBundle\Domain\ValueObject\OptionChoice;
use Phil\CommerceBundle\Domain\ValueObject\OptionDefinition;
use Phil\CommerceBundle\Domain\ValueObject\OptionSet;
use Phil\CommerceBundle\Domain\ValueObject\OptionValue;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\DonationsBundle\Domain\Donation\Pledge;
use Phil\DonationsBundle\Infrastructure\Commerce\DonationSellables;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(DonationSellables::class)]
final class DonationSellablesTest extends TestCase
{
    public function testTheTypes(): void
    {
        $sellables = new CommerceFixture()->sellables;

        self::assertTrue($sellables->supports('donation'));
        self::assertTrue($sellables->supports('donation_tip'));
        self::assertFalse($sellables->supports('product'));
    }

    public function testAOneTimeGift(): void
    {
        $sellable = new CommerceFixture()->sellables->resolve(SellableReference::of('donation', 'general:one_time'));

        self::assertSame('Donation to General fund', $sellable?->description);
        self::assertTrue($sellable->unitPrice->isZero());
        self::assertSame('CAD', $sellable->unitPrice->currency->code);
        self::assertSame('donation', $sellable->taxCategory);
        self::assertSame('donation:general:one_time', $sellable->reference->value());
    }

    public function testAMonthlyGift(): void
    {
        self::assertSame('Monthly donation to General fund', new CommerceFixture()->sellables->resolve(SellableReference::of('donation', 'general:monthly'))?->description);
    }

    public function testATip(): void
    {
        $sellable = new CommerceFixture()->sellables->resolve(SellableReference::of('donation_tip', 'general'));

        self::assertSame('Tip for the platform, with a donation to General fund', $sellable?->description);
        self::assertTrue($sellable->unitPrice->isZero());
        self::assertSame('platform_tip', $sellable->taxCategory);
    }

    public function testTheWordsInTheLanguageOfTheRequest(): void
    {
        $sellables = new CommerceFixture('fr')->sellables;
        $reference = SellableReference::of('donation', 'general:one_time');

        self::assertSame("Don\u{a0}: General fund", $sellables->resolve($reference)?->description);
        self::assertSame('Montant', $sellables->optionsOf($reference, Currency::of('CAD'))->option('amount')?->label);
    }

    public function testAPledgeGoesOnInAFundClosedToMonthlyGifts(): void
    {
        $fixture = new CommerceFixture();
        $pledge = new Pledge(Pledge::idFor('A-1', 'drive'), 'drive', Money::of(2_500, Currency::of('CAD')), null, new DateTimeImmutable('2026-01-15T10:00:00Z'));
        $fixture->pledges->add($pledge);
        $reference = SellableReference::of('donation', 'drive:monthly:'.$pledge->id);

        self::assertSame('Monthly donation to Spring drive', $fixture->sellables->resolve($reference)?->description);

        $pledge->billThrough('subscription-1');
        $fixture->pledges->add($pledge);
        self::assertNull($fixture->sellables->resolve($reference), 'The subscription charges it.');
    }

    public function testTheOptionsOfAGift(): void
    {
        $options = new CommerceFixture()->sellables->optionsOf(SellableReference::of('donation', 'general:one_time'), Currency::of('USD'));

        self::assertSame(['amount', 'tribute', 'tribute_name', 'tribute_notify', 'message', 'message_visibility', 'anonymous'], $this->codes($options->options()));
        self::assertSame(['Amount', 'Made', 'Name', 'E-mail to tell of the gift', 'Message', 'Message shown', 'Anonymous'], array_map(static fn (OptionDefinition $option): string => $option->label, $options->options()));
        self::assertSame(500, $options->option('amount')?->range?->minimum->minorUnits);
        self::assertSame(100_000, $options->option('amount')->range->maximum->minorUnits);
        self::assertSame('CAD', $options->option('amount')->range->minimum->currency->code);
        self::assertTrue($options->option('amount')->required);
        self::assertFalse($options->option('tribute')?->required);
        self::assertSame(['honour' => 'In honour of', 'memory' => 'In memory of'], $this->choices($options, 'tribute'));
        self::assertSame(['private' => 'To the organization only', 'public' => 'Publicly'], $this->choices($options, 'message_visibility'));
        self::assertSame(['yes' => 'Yes'], $this->choices($options, 'anonymous'));
        self::assertSame(120, $options->option('tribute_name')?->text?->maxLength);
        self::assertSame(254, $options->option('tribute_notify')?->text?->maxLength);
        self::assertSame(280, $options->option('message')?->text?->maxLength);
    }

    public function testAGiftChecked(): void
    {
        $options = new CommerceFixture()->sellables->optionsOf(SellableReference::of('donation', 'general:one_time'), Currency::of('CAD'));
        $configuration = $options->check(LineConfiguration::of([
            'amount' => OptionValue::chosen('2500'),
            'tribute' => OptionValue::chosen('memory'),
            'tribute_name' => OptionValue::chosen('Jeanne Lévesque'),
            'message' => OptionValue::chosen('Merci pour tout ! À bientôt.'),
        ]));

        self::assertSame('2500', $configuration->value('amount')?->value);
        self::assertSame('25.00 CAD', $configuration->value('amount')->display);
    }

    #[DataProvider('refusedValues')]
    public function testAValueRefused(string $option, string $value): void
    {
        $options = new CommerceFixture()->sellables->optionsOf(SellableReference::of('donation', 'general:one_time'), Currency::of('CAD'));

        $this->expectException(InvalidConfiguration::class);

        $options->check(LineConfiguration::of(['amount' => OptionValue::chosen('2500'), $option => OptionValue::chosen($value)]));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refusedValues(): iterable
    {
        yield 'below the minimum' => ['amount', '499'];
        yield 'above the maximum' => ['amount', '100001'];
        yield 'an unknown tribute' => ['tribute', 'birthday'];
        yield 'a name too long' => ['tribute_name', str_repeat('a', 121)];
        yield 'a control character in a name' => ['tribute_name', "Jea\x07nne"];
        yield 'a link as a name' => ['tribute_name', 'https:Jeanne/x'];
        yield 'an e-mail address as a name' => ['tribute_name', 'jeanne@example'];
        yield 'a message too long' => ['message', str_repeat('a', 281)];
        yield 'a tab in a message' => ['message', "Merci\tbeaucoup"];
        yield 'a control character in an address' => ['tribute_notify', "a@b.c\x00"];
    }

    public function testTheAmountIsRequired(): void
    {
        $this->expectException(InvalidConfiguration::class);

        new CommerceFixture()->sellables->optionsOf(SellableReference::of('donation', 'general:one_time'), Currency::of('CAD'))->check(LineConfiguration::none());
    }

    public function testTheOptionsOfATip(): void
    {
        $options = new CommerceFixture()->sellables->optionsOf(SellableReference::of('donation_tip', 'general'), Currency::of('CAD'));

        self::assertSame(['amount'], $this->codes($options->options()));
        self::assertSame(1, $options->option('amount')?->range?->minimum->minorUnits);
        self::assertSame(100_000, $options->option('amount')->range->maximum->minorUnits);
    }

    public function testALaterChargeTakesThePledgesAmountOnly(): void
    {
        $fixture = new CommerceFixture();
        $pledge = new Pledge(Pledge::idFor('A-1', 'general'), 'general', Money::of(2_500, Currency::of('CAD')), null, new DateTimeImmutable('2026-01-15T10:00:00Z'));
        $fixture->pledges->add($pledge);
        $reference = SellableReference::of('donation', 'general:monthly:'.$pledge->id);

        self::assertSame('Monthly donation to General fund', $fixture->sellables->resolve($reference)?->description);
        $options = $fixture->sellables->optionsOf($reference, Currency::of('CAD'));
        self::assertSame(['amount'], $this->codes($options->options()));
        self::assertSame(2_500, $options->option('amount')?->range?->minimum->minorUnits);
        self::assertSame(2_500, $options->option('amount')->range->maximum->minorUnits);
    }

    public function testALaterChargeOfAPledgeNoLongerActiveIsNothingSold(): void
    {
        $fixture = new CommerceFixture();
        $pledge = new Pledge(Pledge::idFor('A-1', 'general'), 'general', Money::of(2_500, Currency::of('CAD')), null, new DateTimeImmutable('2026-01-15T10:00:00Z'));
        $pledge->pause();

        $fixture->pledges->add($pledge);
        $reference = SellableReference::of('donation', 'general:monthly:'.$pledge->id);

        self::assertNull($fixture->sellables->resolve($reference));
        self::assertTrue($fixture->sellables->optionsOf($reference, Currency::of('CAD'))->isEmpty());
    }

    #[DataProvider('nothingSold')]
    public function testNothingSold(string $type, string $id): void
    {
        $fixture = new CommerceFixture();
        $other = new Pledge(Pledge::idFor('A-1', 'drive'), 'drive', Money::of(2_500, Currency::of('CAD')), null, new DateTimeImmutable('2026-01-15T10:00:00Z'));
        $fixture->pledges->add($other);
        $reference = SellableReference::of($type, str_replace('{other}', $other->id, $id));

        self::assertNull($fixture->sellables->resolve($reference));
        self::assertTrue($fixture->sellables->optionsOf($reference, Currency::of('CAD'))->isEmpty());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function nothingSold(): iterable
    {
        yield 'a line that names nothing' => ['donation', 'general'];
        yield 'an unknown fund' => ['donation', 'other:one_time'];
        yield 'monthly to a fund that takes no monthly gift' => ['donation', 'drive:monthly'];
        yield 'an unknown pledge' => ['donation', 'general:monthly:p0123456789abcdef01234567'];
        yield "another fund's pledge" => ['donation', 'general:monthly:{other}'];
        yield 'a tip to an unknown fund' => ['donation_tip', 'other'];
        yield 'a tip to a fund that offers none' => ['donation_tip', 'drive'];
    }

    /**
     * @param list<OptionDefinition> $options
     *
     * @return list<string>
     */
    private function codes(array $options): array
    {
        return array_map(static fn (OptionDefinition $option): string => $option->code, $options);
    }

    /**
     * @return array<string, string> the labels of the option's choices, by code
     */
    private function choices(OptionSet $options, string $code): array
    {
        return array_map(static fn (OptionChoice $choice): string => $choice->label, $options->option($code)->choices ?? []);
    }
}
