<?php

declare(strict_types=1);

namespace Phil\IdentityProviderMicrosoftBundle\Application;

use InvalidArgumentException;

/**
 * What the application registered at Microsoft, and whom it lets in: any account, a work or school account, a personal
 * account, or the accounts of one organization.
 */
final readonly class MicrosoftSettings
{
    /** The name of the provider: the path of its routes and the key of its identities in the bundle. */
    public const string NAME = 'microsoft';

    public const string LABEL = 'Microsoft';

    /** Any Microsoft account: work, school or personal. */
    public const string COMMON = 'common';

    /** Any work or school account. */
    public const string ORGANIZATIONS = 'organizations';

    /** Personal accounts only. */
    public const string CONSUMERS = 'consumers';

    /** The tenant every personal account belongs to. */
    public const string CONSUMER_TENANT = '9188040d-6c67-4c5b-b112-36a304b66dad';

    /** `profile` is not a wish for the name: Microsoft gives the `oid` claim with it only. */
    public const string SCOPE = 'openid profile email';

    private const string GUID = '/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D';

    /**
     * @param string $tenant one of the constants above, or the ID of a tenant, a lowercase GUID
     */
    public function __construct(
        public string $clientId,
        public string $tenant = self::COMMON,
        public bool $requestProfile = false,
        public ?string $prompt = 'select_account',
        public int $attemptLifetime = 600,
        public int $clockSkew = 60,
    ) {
        if ('' === $clientId || \strlen($clientId) > 255) {
            throw new InvalidArgumentException('The client ID is 1 to 255 bytes.');
        }

        if (!\in_array($tenant, [self::COMMON, self::ORGANIZATIONS, self::CONSUMERS], true) && !self::isTenantId($tenant)) {
            throw new InvalidArgumentException('The tenant is "common", "organizations", "consumers" or the ID of a tenant, a lowercase GUID.');
        }

        if (!\in_array($prompt, [null, 'login', 'consent', 'select_account'], true)) {
            throw new InvalidArgumentException('The prompt is "login", "consent", "select_account" or none.');
        }

        if ($attemptLifetime < 60 || $attemptLifetime > 3600) {
            throw new InvalidArgumentException('A sign-in waits 60 to 3600 seconds for its answer.');
        }

        if ($clockSkew < 0 || $clockSkew > 300) {
            throw new InvalidArgumentException('The clock skew is 0 to 300 seconds.');
        }
    }

    public static function isTenantId(string $tenant): bool
    {
        return 1 === preg_match(self::GUID, $tenant);
    }

    public static function issuerOf(string $tenant): string
    {
        return 'https://login.microsoftonline.com/'.$tenant.'/v2.0';
    }

    /**
     * The issuer the discovery document announces: a template for the tenants-independent ones, `{tenantid}` standing
     * for the tenant of each token.
     */
    public function announcedIssuer(): string
    {
        return self::issuerOf(match ($this->tenant) {
            self::COMMON, self::ORGANIZATIONS => '{tenantid}',
            self::CONSUMERS => self::CONSUMER_TENANT,
            default => $this->tenant,
        });
    }

    public function discoveryUrl(): string
    {
        return self::issuerOf($this->tenant).'/.well-known/openid-configuration';
    }

    public function accepts(string $tenantId): bool
    {
        return self::isTenantId($tenantId) && match ($this->tenant) {
            self::COMMON => true,
            self::ORGANIZATIONS => self::CONSUMER_TENANT !== $tenantId,
            self::CONSUMERS => self::CONSUMER_TENANT === $tenantId,
            default => $this->tenant === $tenantId,
        };
    }
}
