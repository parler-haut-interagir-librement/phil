<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Application;

use Phil\BookingBundle\Application\Exception\AppointmentRefused;
use Phil\BookingBundle\Domain\Exception\InvalidDefinition;
use Phil\BookingBundle\Domain\ValueObject\AppointmentType;
use Phil\BookingBundle\Domain\ValueObject\CancellationPolicy;
use Phil\Money\Currency;
use Phil\Money\Exception\MoneyException;
use Phil\Money\Money;

/**
 * The appointment types the application offers, by identifier.
 */
final readonly class AppointmentTypes
{
    /** @var array<string, AppointmentType> */
    private array $types;

    /**
     * @throws InvalidDefinition when two types share an identifier
     */
    public function __construct(AppointmentType ...$types)
    {
        $byId = [];

        foreach ($types as $type) {
            if (isset($byId[$type->id])) {
                throw InvalidDefinition::because(\sprintf('Two appointment types are named "%s".', $type->id));
            }

            $byId[$type->id] = $type;
        }

        $this->types = $byId;
    }

    /**
     * The types of `phil_booking.appointment_types`, the fees read as decimals of the currency.
     *
     * @param array<array-key, array{resource: string, durations: list<int>, step: ?int, cancellation: array{notice: int, late_fee: ?string, no_show_fee: ?string, currency: string, reschedulable: bool}}> $configuration
     *
     * @throws InvalidDefinition when a type, its policy, a fee or the currency is not one
     */
    public static function fromConfiguration(array $configuration): self
    {
        $types = [];

        foreach ($configuration as $id => $type) {
            $cancellation = $type['cancellation'];

            try {
                $currency = Currency::of($cancellation['currency']);
                $lateFee = null === $cancellation['late_fee'] ? null : Money::ofDecimal($cancellation['late_fee'], $currency);
                $noShowFee = null === $cancellation['no_show_fee'] ? null : Money::ofDecimal($cancellation['no_show_fee'], $currency);
            } catch (MoneyException $exception) {
                throw InvalidDefinition::because(\sprintf('The appointment type "%s" has a fee that is not one: %s', $id, $exception->getMessage()));
            }

            $types[] = new AppointmentType((string) $id, $type['resource'], $type['durations'], new CancellationPolicy($cancellation['notice'], $lateFee, $noShowFee, $cancellation['reschedulable']), $type['step']);
        }

        return new self(...$types);
    }

    /**
     * @throws AppointmentRefused when no type has the identifier
     */
    public function get(string $id): AppointmentType
    {
        return $this->types[$id] ?? throw AppointmentRefused::unknownType($id);
    }

    /**
     * @return list<AppointmentType> in the order given
     */
    public function all(): array
    {
        return array_values($this->types);
    }
}
