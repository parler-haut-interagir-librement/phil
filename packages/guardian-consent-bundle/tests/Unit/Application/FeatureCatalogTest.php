<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Tests\Unit\Application;

use Phil\GuardianConsent\Exception\InvalidConfiguration;
use Phil\GuardianConsent\Exception\InvalidConsent;
use Phil\GuardianConsent\Feature;
use Phil\GuardianConsentBundle\Application\FeatureCatalog;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FeatureCatalog::class)]
final class FeatureCatalogTest extends TestCase
{
    public function testTheFeaturesKeepTheirLabelsAndTheirOrder(): void
    {
        $catalog = new FeatureCatalog(['public-profile' => 'Public profile', 'messages' => 'Private messages', 7 => 'Seven']);

        self::assertSame(['public-profile' => 'Public profile', 'messages' => 'Private messages', '7' => 'Seven'], $catalog->labels);
        self::assertSame(['public-profile', 'messages', '7'], $this->names($catalog->all()));
    }

    public function testTheFeaturesChosenComeInTheOrderOfTheCatalog(): void
    {
        $catalog = new FeatureCatalog(['public-profile' => 'Public profile', 'messages' => 'Private messages', 'classifieds' => 'Classifieds']);

        self::assertSame(['public-profile', 'classifieds'], $this->names($catalog->pick(['classifieds', 'public-profile'])));
        self::assertSame([], $catalog->pick([]));
    }

    public function testAFeatureTheSiteDoesNotOfferIsRefused(): void
    {
        $this->expectExceptionObject(InvalidConsent::because('A feature chosen is not one the site offers.'));

        new FeatureCatalog(['messages' => 'Private messages'])->pick(['messages', 'classifieds']);
    }

    public function testNoFeatureIsRefused(): void
    {
        $this->expectExceptionObject(InvalidConfiguration::because('The site offers 1 to 64 features to consent to.'));

        new FeatureCatalog([]);
    }

    public function testSixtyFourFeaturesAreTheMost(): void
    {
        $labels = [];

        for ($index = 1; $index <= 64; ++$index) {
            $labels['feature-'.$index] = 'Feature '.$index;
        }

        self::assertCount(64, new FeatureCatalog($labels)->all());

        $labels['feature-65'] = 'Feature 65';
        $this->expectExceptionObject(InvalidConfiguration::because('The site offers 1 to 64 features to consent to.'));

        new FeatureCatalog($labels);
    }

    public function testANameThatIsNotAFeaturesIsRefused(): void
    {
        try {
            new FeatureCatalog(['Messages' => 'Private messages']);
            self::fail('The name was taken.');
        } catch (InvalidConfiguration $invalidConfiguration) {
            self::assertStringStartsWith('A feature is named by 1 to 64 lowercase letters', $invalidConfiguration->getMessage());
        }
    }

    /**
     * @param list<Feature> $features
     *
     * @return list<string>
     */
    private function names(array $features): array
    {
        return array_map(static fn (Feature $feature): string => $feature->name, $features);
    }
}
