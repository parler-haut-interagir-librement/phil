<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Application;

use DateTimeZone;
use Exception;
use Phil\GuardianConsent\Exception\InvalidConfiguration;
use Phil\GuardianConsent\Jurisdiction;
use Phil\GuardianConsent\Jurisdictions;
use Phil\GuardianConsent\LeapDayRule;

/**
 * The jurisdictions of `phil_guardian_consent.jurisdictions`, read when the container is built, so that a rule the
 * configuration gets wrong stops it from building. None configured serves Québec alone, as the library does.
 */
final class ConfiguredJurisdictions
{
    /**
     * @param array<string, array{consent_age: int, majority_age: int, time_zone: string, leap_day: string}> $rules
     *
     * @throws InvalidConfiguration when a rule is wrong, or the default jurisdiction is not one of them
     */
    public static function from(string $default, array $rules): Jurisdictions
    {
        if ([] === $rules) {
            $rules = [Jurisdiction::QUEBEC => ['consent_age' => 14, 'majority_age' => 18, 'time_zone' => 'America/Toronto', 'leap_day' => LeapDayRule::FirstOfMarch->value]];
        }

        $chosen = null;
        $others = [];

        foreach ($rules as $code => $rule) {
            $jurisdiction = self::jurisdiction($code, $rule);

            if ($code === $default) {
                $chosen = $jurisdiction;
            } else {
                $others[] = $jurisdiction;
            }
        }

        return new Jurisdictions($chosen ?? throw InvalidConfiguration::because(\sprintf('The default jurisdiction "%s" is not one of those configured.', $default)), ...$others);
    }

    /**
     * @param array{consent_age: int, majority_age: int, time_zone: string, leap_day: string} $rule
     *
     * @throws InvalidConfiguration
     */
    private static function jurisdiction(string $code, array $rule): Jurisdiction
    {
        try {
            $timeZone = new DateTimeZone($rule['time_zone']);
        } catch (Exception) {
            throw InvalidConfiguration::because(\sprintf('The time zone "%s" of the jurisdiction "%s" is unknown.', $rule['time_zone'], $code));
        }

        // The configuration tree allows only the rules' values.
        return new Jurisdiction($code, $rule['consent_age'], $rule['majority_age'], $timeZone, LeapDayRule::from($rule['leap_day']));
    }
}
