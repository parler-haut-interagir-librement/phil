<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements\Tests\Unit\GitHubSponsors;

/**
 * Sponsorship payloads shaped as GitHub sends them, and pages of its GraphQL listing.
 */
final class Sponsorships
{
    public const string TIER = 'MDEyOlNwb25zb3JzVGllcjE=';

    /**
     * @param array<string, mixed> $tier
     * @param array<string, mixed> $sponsorship
     * @param array<string, mixed> $payload
     */
    public static function payload(string $action = 'created', array $tier = [], array $sponsorship = [], array $payload = []): string
    {
        return json_encode($payload + [
            'action' => $action,
            'sponsorship' => $sponsorship + [
                'node_id' => 'MDExOlNwb25zb3JzaGlwMQ==',
                'created_at' => '2026-12-20T19:24:46+00:00',
                'sponsorable' => ['login' => 'ph-il', 'id' => 1, 'type' => 'User'],
                'sponsor' => ['login' => 'monalisa', 'id' => 2, 'type' => 'User'],
                'privacy_level' => 'public',
                'tier' => $tier + [
                    'node_id' => self::TIER,
                    'created_at' => '2026-11-01T00:00:00+00:00',
                    'description' => 'A coffee a month',
                    'monthly_price_in_cents' => 500,
                    'monthly_price_in_dollars' => 5,
                    'name' => '$5 a month',
                    'is_one_time' => false,
                    'is_custom_amount' => false,
                ],
            ],
            'sender' => ['login' => 'monalisa', 'id' => 2],
        ], \JSON_THROW_ON_ERROR);
    }

    /**
     * @param list<mixed> $nodes
     *
     * @return array<string, mixed>
     */
    public static function page(array $nodes, ?string $endCursor = null): array
    {
        return ['data' => ['repositoryOwner' => ['sponsorshipsAsMaintainer' => [
            'pageInfo' => ['hasNextPage' => null !== $endCursor, 'endCursor' => $endCursor],
            'nodes' => $nodes,
        ]]]];
    }

    /**
     * @return array<string, mixed>
     */
    public static function node(int $sponsor = 2, string $tier = self::TIER, bool $oneTime = false, string $type = 'User'): array
    {
        return [
            'isOneTimePayment' => $oneTime,
            'tier' => ['id' => $tier],
            'sponsorEntity' => ['__typename' => $type, 'databaseId' => $sponsor],
        ];
    }
}
