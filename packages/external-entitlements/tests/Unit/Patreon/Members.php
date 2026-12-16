<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements\Tests\Unit\Patreon;

/**
 * Member resources shaped as Patreon's API v2 sends them.
 */
final class Members
{
    /**
     * @param array<string, mixed> $attributes
     * @param list<string>         $tiers
     *
     * @return array<string, mixed>
     */
    public static function resource(string $id = '0f1e2d3c-aaaa-bbbb-cccc-000000000001', array $attributes = [], array $tiers = ['101']): array
    {
        return [
            'type' => 'member',
            'id' => $id,
            'attributes' => $attributes + [
                'patron_status' => 'active_patron',
                'last_charge_date' => '2026-12-01T08:00:00.000+00:00',
                'last_charge_status' => 'Paid',
                'next_charge_date' => '2027-01-01T08:00:00.000+00:00',
                'pledge_cadence' => 1,
            ],
            'relationships' => [
                'currently_entitled_tiers' => [
                    'data' => array_map(static fn (string $tier): array => ['type' => 'tier', 'id' => $tier], $tiers),
                ],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $attributes
     * @param list<string>         $tiers
     */
    public static function document(array $attributes = [], array $tiers = ['101']): string
    {
        return json_encode(['data' => self::resource(attributes: $attributes, tiers: $tiers), 'included' => []], \JSON_THROW_ON_ERROR);
    }
}
