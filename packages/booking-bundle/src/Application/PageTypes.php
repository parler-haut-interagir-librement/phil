<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Application;

use Phil\BookingBundle\Application\Exception\AppointmentRefused;
use Phil\BookingBundle\Domain\Exception\InvalidDefinition;
use Phil\BookingBundle\Domain\ValueObject\PageType;
use Phil\Money\Currency;
use Phil\Money\Exception\MoneyException;
use Phil\Money\Money;

/**
 * The appointment types that have a page, by identifier.
 */
final readonly class PageTypes
{
    /** @var array<string, PageType> */
    private array $types;

    public function __construct(PageType ...$types)
    {
        $byId = [];

        foreach ($types as $type) {
            $byId[$type->type->id] = $type;
        }

        $this->types = $byId;
    }

    /**
     * The types of `phil_booking.page.types`, each one of `phil_booking.appointment_types`.
     *
     * @param array<array-key, array{label: ?string, description: ?string, deposit: ?string, currency: string, form: ?string, private: bool, cancellable: bool, continue_url: ?string}> $configuration
     *
     * @throws AppointmentRefused when a type is not one of the application's
     * @throws InvalidDefinition  when a page is defined with a value it cannot take
     */
    public static function fromConfiguration(AppointmentTypes $types, array $configuration): self
    {
        $pages = [];

        foreach ($configuration as $id => $page) {
            try {
                $deposit = null === $page['deposit'] ? null : Money::ofDecimal($page['deposit'], Currency::of($page['currency']));
            } catch (MoneyException $exception) {
                throw InvalidDefinition::because(\sprintf('The page of the appointment type "%s" has a deposit that is not one: %s', $id, $exception->getMessage()));
            }

            $pages[] = new PageType($types->get((string) $id), $page['label'], $page['description'], $deposit, $page['form'], $page['private'], $page['cancellable'], $page['continue_url']);
        }

        return new self(...$pages);
    }

    /**
     * @throws AppointmentRefused when no type with a page has the identifier
     */
    public function get(string $id): PageType
    {
        return $this->types[$id] ?? throw AppointmentRefused::unknownType($id);
    }

    public function has(string $id): bool
    {
        return isset($this->types[$id]);
    }

    /**
     * @return list<PageType>
     */
    public function all(): array
    {
        return array_values($this->types);
    }
}
