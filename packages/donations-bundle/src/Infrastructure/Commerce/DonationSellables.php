<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Infrastructure\Commerce;

use Override;
use Phil\CommerceBundle\Application\Port\SellableOptions;
use Phil\CommerceBundle\Application\Port\SellableResolver;
use Phil\CommerceBundle\Domain\ValueObject\AmountRange;
use Phil\CommerceBundle\Domain\ValueObject\OptionChoice;
use Phil\CommerceBundle\Domain\ValueObject\OptionDefinition;
use Phil\CommerceBundle\Domain\ValueObject\OptionSet;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceBundle\Domain\ValueObject\TextConstraints;
use Phil\DonationsBundle\Domain\Contract\FundRepository;
use Phil\DonationsBundle\Domain\Contract\PledgeRepository;
use Phil\DonationsBundle\Domain\Donation\Donation;
use Phil\DonationsBundle\Domain\Donation\DonationLine;
use Phil\DonationsBundle\Domain\Donation\Pledge;
use Phil\DonationsBundle\Domain\Donation\PledgeStatus;
use Phil\DonationsBundle\Domain\Donation\Tribute;
use Phil\DonationsBundle\Domain\Donation\TributeKind;
use Phil\DonationsBundle\Domain\Frequency;
use Phil\DonationsBundle\Domain\Fund\Fund;
use Phil\Money\Currency;
use Phil\Money\Money;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Tells phil/commerce-bundle what a gift is. A line of type `donation` names its fund and frequency
 * (`DonationLine`), sells at zero, and carries the amount the donor chooses as its `amount` option, within the fund's
 * bounds — commerce's pay-what-you-want —, with the name it is made in, a message and anonymity as optional options.
 * A line of type `donation_tip`, its identifier the fund's, is the tip to the platform, a line of its own under its own
 * tax category, and exists only when the fund offers tips and the donor adds one.
 *
 * An unknown fund, a frequency the fund refuses, or a later charge of a pledge that is not active or that a
 * subscription bills, is nothing sold.
 *
 * The words come from the translation domain `phil_donations`, in the language of the request that adds the line.
 */
final readonly class DonationSellables implements SellableResolver, SellableOptions
{
    public const string AMOUNT = 'amount';

    public const string TRIBUTE = 'tribute';

    public const string TRIBUTE_NAME = 'tribute_name';

    public const string TRIBUTE_NOTIFY = 'tribute_notify';

    public const string MESSAGE = 'message';

    public const string MESSAGE_VISIBILITY = 'message_visibility';

    public const string ANONYMOUS = 'anonymous';

    /** The translation domain of the lines and their options, which a receipt shows. */
    public const string DOMAIN = 'phil_donations';

    /** Any character but a control character: a commerce text option's character class, without its brackets. */
    private const string PRINTABLE = '^\p{Cc}';

    /** A tribute's name goes to a third party: the characters every web or e-mail address needs are refused at the cart. */
    private const string NAME = self::PRINTABLE.'\/@';

    public function __construct(
        private FundRepository $funds,
        private PledgeRepository $pledges,
        private string $taxCategory,
        private string $tipTaxCategory,
        private TranslatorInterface $translator,
    ) {
    }

    #[Override]
    public function supports(string $type): bool
    {
        return DonationLine::TYPE === $type || DonationLine::TIP_TYPE === $type;
    }

    #[Override]
    public function resolve(SellableReference $reference): ?Sellable
    {
        if (DonationLine::TIP_TYPE === $reference->type) {
            $fund = $this->funds->find($reference->id);

            return $fund instanceof Fund && $fund->tips->isOffered()
                ? Sellable::of($reference, $this->words('line.tip', $fund), Money::zero($fund->currency), $this->tipTaxCategory)
                : null;
        }

        $open = $this->open($reference);

        if (null === $open) {
            return null;
        }

        [$fund, $line] = $open;

        return Sellable::of($reference, $this->words(Frequency::Monthly === $line->frequency ? 'line.monthly' : 'line.one_time', $fund), Money::zero($fund->currency), $this->taxCategory);
    }

    /**
     * The options in the fund's currency, whatever the order's: an order in another currency refuses the line. A later
     * charge of a pledge takes the pledge's amount only, and nothing else.
     */
    #[Override]
    public function optionsOf(SellableReference $reference, Currency $currency): OptionSet
    {
        if (DonationLine::TIP_TYPE === $reference->type) {
            $fund = $this->funds->find($reference->id);

            return $fund instanceof Fund && $fund->tips->isOffered()
                ? OptionSet::of(OptionDefinition::amount(self::AMOUNT, $this->words('option.amount'), AmountRange::of(Money::of(1, $fund->currency), $fund->maximum)))
                : OptionSet::none();
        }

        $open = $this->open($reference);

        if (null === $open) {
            return OptionSet::none();
        }

        [$fund, , $pledge] = $open;

        if ($pledge instanceof Pledge) {
            return OptionSet::of(OptionDefinition::amount(self::AMOUNT, $this->words('option.amount'), AmountRange::of($pledge->amount, $pledge->amount)));
        }

        return OptionSet::of(
            OptionDefinition::amount(self::AMOUNT, $this->words('option.amount'), AmountRange::of($fund->minimum, $fund->maximum)),
            OptionDefinition::choice(self::TRIBUTE, $this->words('option.tribute'), [
                OptionChoice::of(TributeKind::Honour->value, $this->words('option.honour')),
                OptionChoice::of(TributeKind::Memory->value, $this->words('option.memory')),
            ]),
            OptionDefinition::text(self::TRIBUTE_NAME, $this->words('option.tribute_name'), TextConstraints::of(Tribute::MAX_NAME, characters: self::NAME)),
            OptionDefinition::text(self::TRIBUTE_NOTIFY, $this->words('option.tribute_notify'), TextConstraints::of(254, characters: self::PRINTABLE)),
            OptionDefinition::text(self::MESSAGE, $this->words('option.message'), TextConstraints::of(Donation::MAX_MESSAGE, characters: self::PRINTABLE)),
            OptionDefinition::choice(self::MESSAGE_VISIBILITY, $this->words('option.message_visibility'), [
                OptionChoice::of('private', $this->words('option.private')),
                OptionChoice::of('public', $this->words('option.public')),
            ]),
            OptionDefinition::choice(self::ANONYMOUS, $this->words('option.anonymous'), [OptionChoice::of('yes', $this->words('option.yes'))]),
        );
    }

    /**
     * The fund a gift's line gives to, the line, and the pledge it charges, when the fund is open to that line: known,
     * taking its frequency, and, for a later charge, the pledge active, of that fund and billed by no subscription. A
     * fund closed to monthly gifts still takes the charges of the pledges opened before.
     *
     * @return array{Fund, DonationLine, ?Pledge}|null
     */
    private function open(SellableReference $reference): ?array
    {
        $line = DonationLine::parse($reference->id);
        $fund = $line instanceof DonationLine ? $this->funds->find($line->fund) : null;

        if (!$line instanceof DonationLine || !$fund instanceof Fund) {
            return null;
        }

        if (null === $line->pledge) {
            return $fund->allows($line->frequency) ? [$fund, $line, null] : null;
        }

        $pledge = $this->pledges->find($line->pledge);

        if (!$pledge instanceof Pledge || $pledge->fund !== $fund->id || PledgeStatus::Active !== $pledge->status() || null !== $pledge->subscription()) {
            return null;
        }

        return [$fund, $line, $pledge];
    }

    private function words(string $message, ?Fund $fund = null): string
    {
        return $this->translator->trans($message, $fund instanceof Fund ? ['%fund%' => $fund->title] : [], self::DOMAIN);
    }
}
