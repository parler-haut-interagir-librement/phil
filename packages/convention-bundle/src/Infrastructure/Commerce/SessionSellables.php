<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Infrastructure\Commerce;

use Override;
use Phil\CommerceBundle\Application\Port\SellableResolver;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\ConventionBundle\Application\Programme;
use Phil\ConventionBundle\Domain\Exception\ConventionException;
use Phil\ConventionBundle\Domain\ValueObject\Fee;
use Phil\Money\Currency;
use Phil\Money\Money;

/**
 * Tells phil/commerce-bundle what a seat at a paid session is: the references of type `convention_session`, whose
 * identifier is the session's, sell a seat at its fee, described by its title, under the tax category of the
 * configuration. A free session, one no longer in the programme, or one whose tables are full is nothing sold: a
 * buyer never pays for a place on the waiting list.
 */
final readonly class SessionSellables implements SellableResolver
{
    public const string TYPE = 'convention_session';

    public function __construct(
        private Programme $programme,
        private string $taxCategory,
    ) {
    }

    #[Override]
    public function supports(string $type): bool
    {
        return self::TYPE === $type;
    }

    #[Override]
    public function resolve(SellableReference $reference): ?Sellable
    {
        try {
            $seats = $this->programme->seats($reference->id);
        } catch (ConventionException) {
            return null;
        }

        $fee = $seats->session->fee;

        if (!$fee instanceof Fee || 0 === $seats->free()) {
            return null;
        }

        return Sellable::of($reference, $seats->session->title, Money::of($fee->minorUnits, Currency::of($fee->currency)), $this->taxCategory);
    }
}
