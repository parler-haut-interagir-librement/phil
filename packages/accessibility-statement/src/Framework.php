<?php

declare(strict_types=1);

namespace Phil\AccessibilityStatement;

use Phil\AccessibilityCheck\ConformanceLevel;

/**
 * The standard a law or a policy imposes on web content, by its edition, and the WCAG target it requires: a statement
 * made under one claims that target or a stronger one.
 *
 * EN 301 549 V3.2.1 is the edition cited in the Official Journal of the EU (decision 2021/1339), so the one that gives
 * a presumption of conformity; V4.1.1, published by ETSI on 2 September 2026, is not cited yet. CAN/ASC-EN 301 549:2024
 * adopts the 2021 edition. SGQRI 008 3.0 adds some criteria of WCAG 2.2 to WCAG 2.1 AA, which stays its floor.
 */
enum Framework: string
{
    case En301549V321 = 'en-301-549-v3.2.1';

    case En301549V411 = 'en-301-549-v4.1.1';

    case CanAscEn301549 = 'can-asc-en-301-549-2024';

    case Sgqri008 = 'sgqri-008-3.0';

    /**
     * The name of the standard with its edition, such as `EN 301 549 V3.2.1`.
     */
    public function title(): string
    {
        return match ($this) {
            self::En301549V321 => 'EN 301 549 V3.2.1',
            self::En301549V411 => 'EN 301 549 V4.1.1',
            self::CanAscEn301549 => 'CAN/ASC-EN 301 549:2024',
            self::Sgqri008 => 'SGQRI 008 3.0',
        };
    }

    /**
     * The page of the standard at the body that publishes it.
     */
    public function url(): string
    {
        return match ($this) {
            self::En301549V321 => 'https://www.etsi.org/deliver/etsi_en/301500_301599/301549/03.02.01_60/en_301549v030201p.pdf',
            self::En301549V411 => 'https://www.etsi.org/deliver/etsi_en/301500_301599/301549/04.01.01_60/en_301549v040101p.pdf',
            self::CanAscEn301549 => 'https://accessible.canada.ca/en-301-549-accessibility-requirements-ict-products-and-services',
            self::Sgqri008 => 'https://www.quebec.ca/gouvernement/ministeres-organismes/cybersecurite-numerique/publications/standard-accessibilite-sites-web',
        };
    }

    /**
     * The language of that page, for the `hreflang` of a link to it.
     */
    public function language(): string
    {
        return self::Sgqri008 === $this ? 'fr' : 'en';
    }

    /**
     * The weakest target a statement under the standard may claim.
     */
    public function requiredTarget(): ConformanceTarget
    {
        return match ($this) {
            self::En301549V411 => new ConformanceTarget(Standard::Wcag22, ConformanceLevel::AA),
            self::En301549V321, self::CanAscEn301549, self::Sgqri008 => new ConformanceTarget(Standard::Wcag21, ConformanceLevel::AA),
        };
    }
}
