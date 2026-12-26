<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Domain\ValueObject;

use Phil\BookingBundle\Domain\Exception\InvalidDefinition;
use Phil\Money\Money;

/**
 * An appointment type as visitors book it on the page: its label, what it asks and what they may do afterwards.
 *
 * A deposit stands for the fees: past the notice, or missed, it is kept; a type that takes one declares no late nor
 * no-show fee, so that nobody pays twice for one appointment.
 */
final readonly class PageType
{
    /**
     * @param ?string $label       its name, translated in the domain `messages`; its identifier when left out
     * @param ?string $description a text under its name, translated too
     * @param ?Money  $deposit     what is paid before the appointment is booked
     * @param ?string $form        the key of the `phil/forms-bundle` form whose questions are asked
     * @param bool    $private     whether only a private link or a proposal opens it
     * @param bool    $cancellable whether the person who booked may cancel on the page
     * @param ?string $continueUrl where the confirmation page leads next
     *
     * @throws InvalidDefinition when the deposit is not above zero or stands beside a fee, or the address is not one
     */
    public function __construct(
        public AppointmentType $type,
        public ?string $label = null,
        public ?string $description = null,
        public ?Money $deposit = null,
        public ?string $form = null,
        public bool $private = false,
        public bool $cancellable = true,
        public ?string $continueUrl = null,
    ) {
        if (1 !== preg_match('/\A[A-Za-z0-9][A-Za-z0-9_-]{0,63}\z/', $type->id)) {
            throw InvalidDefinition::because(\sprintf('The appointment type "%s" has a page: its identifier has from 1 to 64 letters, digits, "-" and "_".', $type->id));
        }

        if ($deposit instanceof Money) {
            if (!$deposit->isPositive()) {
                throw InvalidDefinition::because(\sprintf('A deposit is above zero, not %s.', $deposit->toDecimal()));
            }

            if ($type->cancellation->lateCancellationFee instanceof Money || $type->cancellation->noShowFee instanceof Money) {
                throw InvalidDefinition::because(\sprintf('The appointment type "%s" takes a deposit, which stands for its late and no-show fees: it declares none.', $type->id));
            }
        }

        if (null !== $continueUrl && 1 !== preg_match('~\A(?:https?://|/(?![/\\\\]))[^\s\x00-\x1F\x7F]*\z~', $continueUrl)) {
            throw InvalidDefinition::because('The page continues to an http or https address, or to a path of the application.');
        }
    }

    public function name(): string
    {
        return $this->label ?? $this->type->id;
    }
}
