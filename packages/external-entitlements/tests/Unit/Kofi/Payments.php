<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements\Tests\Unit\Kofi;

/**
 * Payments shaped as Ko-fi posts them in the `data` field of its webhook.
 */
final class Payments
{
    public const string TOKEN = 'kofi-token-for-tests';

    /**
     * @param array<string, mixed> $fields
     *
     * @return array<string, mixed>
     */
    public static function payment(array $fields = []): array
    {
        return $fields + [
            'verification_token' => self::TOKEN,
            'message_id' => '3a1fac0c-f960-4506-a60e-824979a74e74',
            'timestamp' => '2027-01-31T10:00:00Z',
            'type' => 'Subscription',
            'is_public' => true,
            'from_name' => 'Ko-fi Team',
            'message' => 'Good luck with the integration!',
            'amount' => '3.00',
            'url' => 'https://ko-fi.com/Home/CoffeeShop?txid=00000000-1111-2222-3333-444444444444',
            'email' => 'Fan@Example.com',
            'currency' => 'CAD',
            'is_subscription_payment' => true,
            'is_first_subscription_payment' => false,
            'kofi_transaction_id' => '00000000-1111-2222-3333-444444444444',
            'shop_items' => null,
            'tier_name' => 'Gold Tier',
            'shipping' => null,
        ];
    }

    /**
     * @param array<string, mixed> $fields
     */
    public static function json(array $fields = []): string
    {
        return json_encode(self::payment($fields), \JSON_THROW_ON_ERROR);
    }
}
