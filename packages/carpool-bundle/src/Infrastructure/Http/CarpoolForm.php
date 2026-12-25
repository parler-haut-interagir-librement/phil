<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Infrastructure\Http;

use DateTimeImmutable;
use DateTimeZone;
use Phil\CarpoolBundle\Domain\Enum\Direction;
use Phil\CarpoolBundle\Domain\Enum\Refusal;
use Phil\CarpoolBundle\Domain\Enum\RideFeature;
use Phil\CarpoolBundle\Domain\Exception\InputRefused;
use Phil\CarpoolBundle\Domain\Model\Area;
use Phil\CarpoolBundle\Domain\Model\Ride;
use Phil\CarpoolBundle\Domain\ValueObject\RideOffer;
use Phil\Money\Currency;
use Phil\Money\Exception\MoneyException;
use Phil\Money\Money;
use Symfony\Component\HttpFoundation\InputBag;

/**
 * Reads the fields of the forms, and fills them again.
 *
 * @internal
 */
final class CarpoolForm
{
    private const string LOCAL = 'Y-m-d\TH:i';

    private const array FIELDS = ['way', 'departs_at', 'area', 'meeting_point', 'seats', 'kilometers', 'contribution', 'return_departs_at', 'return_meeting_point', 'direction'];

    /**
     * What was typed, to fill a form refused.
     *
     * @param InputBag<string|int|float|bool|null> $fields
     *
     * @return array<string, string|list<string>>
     */
    public static function posted(InputBag $fields): array
    {
        $posted = [];

        foreach (self::FIELDS as $field) {
            $posted[$field] = $fields->getString($field);
        }

        return [...$posted, 'features' => array_map(static fn (RideFeature $feature): string => $feature->value, self::features($fields))];
    }

    /**
     * A ride as its form shows it.
     *
     * @return array<string, string|list<string>>
     */
    public static function of(Ride $ride, DateTimeZone $timezone): array
    {
        return [
            'departs_at' => $ride->departsAt($timezone)->format(self::LOCAL),
            'area' => $ride->area()->label(),
            'meeting_point' => $ride->meetingPoint(),
            'seats' => (string) $ride->seats(),
            'kilometers' => (string) $ride->kilometers(),
            'contribution' => $ride->contribution()->isZero() ? '' : $ride->contribution()->toDecimal(),
            'features' => array_map(static fn (RideFeature $feature): string => $feature->value, $ride->features()),
        ];
    }

    /**
     * @param InputBag<string|int|float|bool|null> $fields
     * @param bool                                 $back   whether to read the time and the meeting point of the way back
     *
     * @throws InputRefused
     */
    public static function offer(InputBag $fields, Area $area, DateTimeZone $timezone, Currency $currency, bool $back = false): RideOffer
    {
        $prefix = $back ? 'return_' : '';

        return new RideOffer(
            self::moment($fields->getString($prefix.'departs_at'), $timezone),
            $area,
            $fields->getString($prefix.'meeting_point'),
            self::number($fields->getString('seats')),
            self::number($fields->getString('kilometers')),
            self::amount($fields->getString('contribution'), $currency),
            self::features($fields),
        );
    }

    /**
     * @throws InputRefused
     */
    public static function direction(string $value): Direction
    {
        return Direction::tryFrom($value) ?? throw InputRefused::because(Refusal::Choice);
    }

    /**
     * @throws InputRefused
     */
    public static function number(string $value): int
    {
        $typed = trim($value);

        return 1 === preg_match('/^\d{1,6}$/', $typed) ? (int) $typed : throw InputRefused::because(Refusal::Number);
    }

    /**
     * @param InputBag<string|int|float|bool|null> $fields
     *
     * @return list<RideFeature>
     */
    private static function features(InputBag $fields): array
    {
        $features = array_map(static fn (mixed $value): ?RideFeature => \is_string($value) ? RideFeature::tryFrom($value) : null, $fields->all('features'));

        return array_values(array_filter($features, static fn (?RideFeature $feature): bool => $feature instanceof RideFeature));
    }

    /**
     * @throws InputRefused when it is not a time, or one the clock skips when it changes in that time zone
     */
    private static function moment(string $value, DateTimeZone $timezone): DateTimeImmutable
    {
        $moment = \strlen($value) <= 16 && !str_contains($value, "\0") ? DateTimeImmutable::createFromFormat(self::LOCAL, $value, $timezone) : null;

        return $moment instanceof DateTimeImmutable && $moment->format(self::LOCAL) === $value ? $moment : throw InputRefused::because(Refusal::Moment);
    }

    /**
     * @throws InputRefused
     */
    private static function amount(string $value, Currency $currency): Money
    {
        $decimal = str_replace(',', '.', trim($value));

        if ('' === $decimal) {
            return Money::zero($currency);
        }

        try {
            return \strlen($decimal) <= 12 ? Money::ofDecimal($decimal, $currency) : throw InputRefused::because(Refusal::Amount);
        } catch (MoneyException) {
            throw InputRefused::because(Refusal::Amount);
        }
    }
}
