<?php

declare(strict_types=1);

namespace Phil\ChatCommunity\Infrastructure\Discord;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;
use Phil\ChatCommunity\Application\Port\LinkedRolesGateway;
use Phil\ChatCommunity\Application\Port\ScheduledEventsGateway;
use Phil\ChatCommunity\Application\Port\ServerMembersGateway;
use Phil\ChatCommunity\Application\Port\ServerRolesGateway;
use Phil\ChatCommunity\Domain\Events\CommunityEvent;
use Phil\ChatCommunity\Domain\LinkedRoles\RoleConnection;
use Phil\ChatCommunity\Domain\LinkedRoles\RoleConnectionSchema;
use Phil\ChatCommunity\Domain\LinkedRoles\RoleMetadata;
use Phil\ChatCommunity\Domain\Server\ServerWidget;
use SensitiveParameter;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * One Discord server and the site's application, over the HTTP API alone: no gateway connection is kept open.
 * The bot needs Manage Roles, under the roles it manages, and Manage Events; never Administrator.
 */
final readonly class DiscordAdapter implements LinkedRolesGateway, ServerRolesGateway, ScheduledEventsGateway, ServerMembersGateway
{
    private const int PRIVACY_GUILD_ONLY = 2;

    private const int ENTITY_EXTERNAL = 3;

    private const int STATUS_CANCELED = 4;

    public function __construct(
        private HttpClientInterface $httpClient,
        private string $applicationId,
        private string $guildId,
        #[SensitiveParameter]
        private string $botToken,
        private string $apiBase = 'https://discord.com/api/v10',
    ) {
        Snowflake::assert($applicationId, 'application');
        Snowflake::assert($guildId, 'server');
    }

    public function registerSchema(RoleConnectionSchema $schema): void
    {
        $records = array_map(static function (RoleMetadata $metadata): array {
            $record = ['type' => $metadata->type->value, 'key' => $metadata->key, 'name' => $metadata->name, 'description' => $metadata->description];

            if ([] !== $metadata->nameLocalizations) {
                $record['name_localizations'] = $metadata->nameLocalizations;
            }

            if ([] !== $metadata->descriptionLocalizations) {
                $record['description_localizations'] = $metadata->descriptionLocalizations;
            }

            return $record;
        }, array_values($schema->metadata));

        $this->send('PUT', \sprintf('/applications/%s/role-connections/metadata', $this->applicationId), ['json' => $records]);
    }

    public function pushConnection(#[SensitiveParameter] string $accessToken, RoleConnection $connection): void
    {
        $body = ['metadata' => (object) array_map($this->metadataValue(...), $connection->values)];

        if (null !== $connection->platformName) {
            $body['platform_name'] = $connection->platformName;
        }

        if (null !== $connection->platformUsername) {
            $body['platform_username'] = $connection->platformUsername;
        }

        $this->send('PUT', \sprintf('/users/@me/applications/%s/role-connection', $this->applicationId), ['json' => $body], 'Bearer '.$accessToken);
    }

    public function rolesOf(string $memberId): array
    {
        return DiscordPayloads::memberRoles($this->send('GET', $this->memberPath($memberId))->getContent());
    }

    public function addRole(string $memberId, string $roleId, string $reason): void
    {
        $this->send('PUT', $this->memberPath($memberId).'/roles/'.Snowflake::assert($roleId, 'role'), reason: $reason);
    }

    public function removeRole(string $memberId, string $roleId, string $reason): void
    {
        $this->send('DELETE', $this->memberPath($memberId).'/roles/'.Snowflake::assert($roleId, 'role'), reason: $reason);
    }

    public function create(CommunityEvent $event): string
    {
        return DiscordPayloads::id($this->send('POST', \sprintf('/guilds/%s/scheduled-events', $this->guildId), ['json' => $this->eventBody($event)])->getContent());
    }

    public function update(string $remoteId, CommunityEvent $event): void
    {
        $this->send('PATCH', $this->eventPath($remoteId), ['json' => $this->eventBody($event)]);
    }

    public function cancel(string $remoteId, string $reason): void
    {
        $this->send('PATCH', $this->eventPath($remoteId), ['json' => ['status' => self::STATUS_CANCELED]], reason: $reason);
    }

    public function interestedCount(string $remoteId): int
    {
        return DiscordPayloads::userCount($this->send('GET', $this->eventPath($remoteId), ['query' => ['with_user_count' => 'true']])->getContent());
    }

    public function join(string $memberId, #[SensitiveParameter] string $accessToken, array $roleIds): void
    {
        foreach ($roleIds as $roleId) {
            Snowflake::assert($roleId, 'role');
        }

        $this->send('PUT', $this->memberPath($memberId), ['json' => ['access_token' => $accessToken, 'roles' => $roleIds]]);
    }

    public function sanctionsOf(string $memberId): array
    {
        return DiscordPayloads::sanctions($this->send('GET', $this->memberPath($memberId))->getContent(), $memberId);
    }

    public function widget(): ServerWidget
    {
        return DiscordPayloads::widget($this->send('GET', \sprintf('/guilds/%s/widget.json', $this->guildId))->getContent());
    }

    /**
     * @param array<string, mixed> $options
     */
    private function send(string $method, string $path, array $options = [], ?string $authorization = null, ?string $reason = null): ResponseInterface
    {
        $headers = ['Authorization' => $authorization ?? 'Bot '.$this->botToken];

        if (null !== $reason) {
            $headers['X-Audit-Log-Reason'] = $this->auditReason($reason);
        }

        $response = $this->httpClient->request($method, $this->apiBase.$path, ['headers' => $headers] + $options);
        // Reading the headers waits for the answer and throws on an error status, a 429 included: the caller retries.
        $response->getHeaders();

        return $response;
    }

    private function memberPath(string $memberId): string
    {
        return \sprintf('/guilds/%s/members/%s', $this->guildId, Snowflake::assert($memberId, 'member'));
    }

    private function eventPath(string $remoteId): string
    {
        return \sprintf('/guilds/%s/scheduled-events/%s', $this->guildId, Snowflake::assert($remoteId, 'event'));
    }

    /**
     * Discord reads the header URL-encoded, which keeps accents and non-Latin scripts intact.
     */
    private function auditReason(string $reason): string
    {
        $length = mb_strlen(trim($reason));

        if (0 === $length || $length > 512) {
            throw new InvalidArgumentException('An audit log reason is 1 to 512 characters long.');
        }

        return rawurlencode(trim($reason));
    }

    /**
     * @return array<string, mixed>
     */
    private function eventBody(CommunityEvent $event): array
    {
        return [
            'name' => $event->name,
            'description' => $event->description,
            'privacy_level' => self::PRIVACY_GUILD_ONLY,
            'entity_type' => self::ENTITY_EXTERNAL,
            'entity_metadata' => ['location' => $event->location],
            'scheduled_start_time' => $this->time($event->startsAt),
            'scheduled_end_time' => $this->time($event->endsAt),
        ];
    }

    private function metadataValue(bool|int|DateTimeImmutable $value): string
    {
        return match (true) {
            \is_bool($value) => $value ? '1' : '0',
            \is_int($value) => (string) $value,
            default => $this->time($value),
        };
    }

    private function time(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format(DateTimeInterface::ATOM);
    }
}
