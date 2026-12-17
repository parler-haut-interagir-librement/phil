<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Tests\Unit\Application;

use Phil\GuardianConsent\Exception\InvalidConfiguration;
use Phil\GuardianConsent\Jurisdiction;
use Phil\GuardianConsent\LeapDayRule;
use Phil\GuardianConsentBundle\Application\ConfiguredJurisdictions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConfiguredJurisdictions::class)]
final class ConfiguredJurisdictionsTest extends TestCase
{
    public function testNoneConfiguredServesQuebecAlone(): void
    {
        $jurisdictions = ConfiguredJurisdictions::from('CA-QC', []);

        self::assertSame(['CA-QC'], $jurisdictions->codes());
        self::assertSame(['CA-QC', 14, 18, 'America/Toronto', LeapDayRule::FirstOfMarch], $this->rules($jurisdictions->default));
    }

    public function testTheDefaultComesFirstAndTheOthersFollow(): void
    {
        $jurisdictions = ConfiguredJurisdictions::from('FR', [
            'CA-QC' => ['consent_age' => 14, 'majority_age' => 18, 'time_zone' => 'America/Toronto', 'leap_day' => 'march-1'],
            'FR' => ['consent_age' => 15, 'majority_age' => 18, 'time_zone' => 'Europe/Paris', 'leap_day' => 'february-28'],
            'DE' => ['consent_age' => 16, 'majority_age' => 18, 'time_zone' => 'Europe/Berlin', 'leap_day' => 'march-1'],
        ]);

        self::assertSame(['FR', 'CA-QC', 'DE'], $jurisdictions->codes());
        self::assertSame(['FR', 15, 18, 'Europe/Paris', LeapDayRule::TwentyEighthOfFebruary], $this->rules($jurisdictions->default));
        self::assertSame(['DE', 16, 18, 'Europe/Berlin', LeapDayRule::FirstOfMarch], $this->rules($jurisdictions->get('DE')));
    }

    public function testADefaultThatIsNotConfiguredIsRefused(): void
    {
        $this->expectExceptionObject(InvalidConfiguration::because('The default jurisdiction "FR" is not one of those configured.'));

        ConfiguredJurisdictions::from('FR', []);
    }

    public function testAnUnknownTimeZoneIsRefused(): void
    {
        $this->expectExceptionObject(InvalidConfiguration::because('The time zone "Mars/Olympus" of the jurisdiction "FR" is unknown.'));

        ConfiguredJurisdictions::from('FR', ['FR' => ['consent_age' => 15, 'majority_age' => 18, 'time_zone' => 'Mars/Olympus', 'leap_day' => 'march-1']]);
    }

    /**
     * @return array{string, int, int, string, LeapDayRule}
     */
    private function rules(Jurisdiction $jurisdiction): array
    {
        return [$jurisdiction->code, $jurisdiction->consentAge, $jurisdiction->majorityAge, $jurisdiction->timeZone->getName(), $jurisdiction->leapDayRule];
    }
}
