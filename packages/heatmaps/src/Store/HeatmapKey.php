<?php

declare(strict_types=1);

namespace Phil\Heatmaps\Store;

use Phil\Heatmaps\DeviceClass;
use Phil\Heatmaps\Exception\InvalidHeatmapValue;
use Phil\Heatmaps\Period\HeatmapPeriod;

/**
 * The map a count belongs to: site, declared route, device class and period, and nothing that could tell a visitor.
 *
 * The site is the application's opaque reference (a slug, a UUID), never a person.
 */
final readonly class HeatmapKey
{
    public const int MAX_SITE_BYTES = 255;

    public function __construct(
        public string $site,
        public string $route,
        public DeviceClass $device,
        public HeatmapPeriod $period,
    ) {
        if ('' === $site || \strlen($site) > self::MAX_SITE_BYTES || 1 === preg_match('/[\x00-\x20\x7F]/', $site)) {
            throw InvalidHeatmapValue::because(\sprintf('A site reference is 1 to %d bytes, without space or control character.', self::MAX_SITE_BYTES));
        }
    }

    public function toString(): string
    {
        return implode("\0", [$this->site, $this->route, $this->device->value, $this->period->value]);
    }
}
