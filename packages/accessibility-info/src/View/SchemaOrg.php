<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfo\View;

use Phil\AccessibilityInfo\AccessibilityInfo;
use Phil\AccessibilityInfo\Level;
use Phil\AccessibilityInfo\Offer;
use Phil\AccessibilityInfo\Toilet;

/**
 * The information as schema.org `amenityFeature` values of a `Place` or an `Event`'s location, for JSON-LD.
 */
final class SchemaOrg
{
    /**
     * Each offered feature, the wheelchair summary when it is a plain yes or no, and an accessible toilet when there
     * is one; a limited access is left out, since a `LocationFeatureSpecification` value is only true or false.
     *
     * @return list<array{'@type': 'LocationFeatureSpecification', name: string, value: bool}>
     */
    public static function amenityFeatures(AccessibilityInfo $info): array
    {
        $features = [];

        if (Level::Limited !== $info->wheelchair) {
            $features[] = self::feature('Wheelchair accessible', Level::Yes === $info->wheelchair);
        }

        if ([] !== array_filter($info->toilets, static fn (Toilet $toilet): bool => $toilet->wheelchair)) {
            $features[] = self::feature('Wheelchair accessible toilet', true);
        }

        return [...$features, ...array_map(static fn (Offer $offer): array => self::feature($offer->feature->label(), true), $info->offers)];
    }

    /**
     * @return array{'@type': 'LocationFeatureSpecification', name: string, value: bool}
     */
    private static function feature(string $name, bool $value): array
    {
        return ['@type' => 'LocationFeatureSpecification', 'name' => $name, 'value' => $value];
    }
}
