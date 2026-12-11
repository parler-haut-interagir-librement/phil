<?php

declare(strict_types=1);

namespace Phil\ChatCommunity\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Phil\ChatCommunity\Domain\Events\CommunityEvent;
use Phil\ChatCommunity\Domain\LinkedRoles\MetadataType;
use Phil\ChatCommunity\Domain\LinkedRoles\RoleConnection;
use Phil\ChatCommunity\Domain\LinkedRoles\RoleConnectionSchema;
use Phil\ChatCommunity\Domain\LinkedRoles\RoleMetadata;
use Phil\ChatCommunity\Infrastructure\Discord\DiscordAdapter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\ClientException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(DiscordAdapter::class)]
final class DiscordAdapterTest extends TestCase
{
    private const string API = 'https://discord.com/api/v10';

    public function testRegistersTheSchemaWithTheBotToken(): void
    {
        $response = new MockResponse('[]');
        $this->adapter($response)->registerSchema(new RoleConnectionSchema(
            new RoleMetadata('level', 'Level', 'Trust level', MetadataType::IntegerGreaterThanOrEqual, ['fr' => 'Niveau'], ['fr' => 'Niveau de confiance']),
            new RoleMetadata('organizer', 'Organizer', 'Organizes', MetadataType::BooleanEqual),
        ));

        self::assertSame('PUT', $response->getRequestMethod());
        self::assertSame(self::API.'/applications/100/role-connections/metadata', $response->getRequestUrl());
        self::assertContains('Authorization: Bot bot-token', $this->headers($response));
        self::assertSame(
            '[{"type":2,"key":"level","name":"Level","description":"Trust level","name_localizations":{"fr":"Niveau"},"description_localizations":{"fr":"Niveau de confiance"}},'
            .'{"type":7,"key":"organizer","name":"Organizer","description":"Organizes"}]',
            $response->getRequestOptions()['body'],
        );
    }

    public function testPushesAConnectionWithTheMembersToken(): void
    {
        $response = new MockResponse('{}');
        $this->adapter($response)->pushConnection('member-token', new RoleConnection(
            ['since' => new DateTimeImmutable('2025-01-01 12:00:00', new DateTimeZone('America/Toronto')), 'level' => 3, 'active' => true, 'organizer' => false],
            'Community',
            'ada',
        ));

        self::assertSame('PUT', $response->getRequestMethod());
        self::assertSame(self::API.'/users/@me/applications/100/role-connection', $response->getRequestUrl());
        self::assertContains('Authorization: Bearer member-token', $this->headers($response));
        self::assertSame(
            '{"metadata":{"since":"2025-01-01T17:00:00+00:00","level":"3","active":"1","organizer":"0"},"platform_name":"Community","platform_username":"ada"}',
            $response->getRequestOptions()['body'],
        );
    }

    public function testAnEmptyConnectionIsStillAnObject(): void
    {
        $response = new MockResponse('{}');
        $this->adapter($response)->pushConnection('member-token', new RoleConnection([]));

        self::assertSame('{"metadata":{}}', $response->getRequestOptions()['body']);
    }

    public function testReadsAndChangesTheRolesOfAMemberWithAnAuditReason(): void
    {
        $read = new MockResponse('{"roles":["1","2"]}');
        $add = new MockResponse('', ['http_code' => 204]);
        $remove = new MockResponse('', ['http_code' => 204]);
        $adapter = $this->adapter($read, $add, $remove);

        self::assertSame(['1', '2'], $adapter->rolesOf('7'));
        $adapter->addRole('7', '3', ' Membre vérifié ');
        $adapter->removeRole('7', '1', 'Left the club');

        self::assertSame('GET', $read->getRequestMethod());
        self::assertSame(self::API.'/guilds/200/members/7', $read->getRequestUrl());
        self::assertContains('Authorization: Bot bot-token', $this->headers($read));
        self::assertSame('PUT', $add->getRequestMethod());
        self::assertSame(self::API.'/guilds/200/members/7/roles/3', $add->getRequestUrl());
        self::assertContains('X-Audit-Log-Reason: Membre%20v%C3%A9rifi%C3%A9', $this->headers($add));
        self::assertSame('DELETE', $remove->getRequestMethod());
        self::assertSame(self::API.'/guilds/200/members/7/roles/1', $remove->getRequestUrl());
        self::assertContains('X-Audit-Log-Reason: Left%20the%20club', $this->headers($remove));
    }

    public function testAReadSendsNoAuditReason(): void
    {
        $read = new MockResponse('{"roles":[]}');
        $this->adapter($read)->rolesOf('7');

        foreach ($this->headers($read) as $header) {
            self::assertIsString($header);
            self::assertStringStartsNotWith('X-Audit-Log-Reason', $header);
        }
    }

    public function testAnAuditReasonIsOneTo512Characters(): void
    {
        $this->adapter(new MockResponse('', ['http_code' => 204]))->addRole('7', '3', str_repeat('é', 512));

        try {
            $this->adapter()->addRole('7', '3', str_repeat('é', 513));
            self::fail('A long reason is refused.');
        } catch (InvalidArgumentException) {
        }

        $this->expectException(InvalidArgumentException::class);
        $this->adapter()->removeRole('7', '3', '  ');
    }

    public function testCreatesUpdatesAndCancelsAnExternalEvent(): void
    {
        $create = new MockResponse('{"id":"900"}');
        $update = new MockResponse('{}');
        $cancel = new MockResponse('{}');
        $count = new MockResponse('{"user_count":4}');
        $adapter = $this->adapter($create, $update, $cancel, $count);
        $event = new CommunityEvent('42', 'Game night', 'Library', new DateTimeImmutable('2026-12-12 19:00:00-05:00'), new DateTimeImmutable('2026-12-12 22:00:00-05:00'));

        self::assertSame('900', $adapter->create($event));
        $adapter->update('900', $event);
        $adapter->cancel('900', 'Venue closed');
        self::assertSame(4, $adapter->interestedCount('900'));

        $body = '{"name":"Game night","description":null,"privacy_level":2,"entity_type":3,"entity_metadata":{"location":"Library"},'
            .'"scheduled_start_time":"2026-12-13T00:00:00+00:00","scheduled_end_time":"2026-12-13T03:00:00+00:00"}';
        self::assertSame('POST', $create->getRequestMethod());
        self::assertSame(self::API.'/guilds/200/scheduled-events', $create->getRequestUrl());
        self::assertSame($body, $create->getRequestOptions()['body']);
        self::assertSame('PATCH', $update->getRequestMethod());
        self::assertSame(self::API.'/guilds/200/scheduled-events/900', $update->getRequestUrl());
        self::assertSame($body, $update->getRequestOptions()['body']);
        self::assertSame('PATCH', $cancel->getRequestMethod());
        self::assertSame('{"status":4}', $cancel->getRequestOptions()['body']);
        self::assertContains('X-Audit-Log-Reason: Venue%20closed', $this->headers($cancel));
        self::assertSame('GET', $count->getRequestMethod());
        self::assertSame(self::API.'/guilds/200/scheduled-events/900?with_user_count=true', $count->getRequestUrl());
    }

    public function testAddsAMemberWithTheirRoles(): void
    {
        $response = new MockResponse('{}', ['http_code' => 201]);
        $this->adapter($response)->join('7', 'member-token', ['1', '2']);

        self::assertSame('PUT', $response->getRequestMethod());
        self::assertSame(self::API.'/guilds/200/members/7', $response->getRequestUrl());
        self::assertContains('Authorization: Bot bot-token', $this->headers($response));
        self::assertSame('{"access_token":"member-token","roles":["1","2"]}', $response->getRequestOptions()['body']);
    }

    public function testARoleOnArrivalMustBeADiscordId(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->adapter()->join('7', 'member-token', ['1', 'admin']);
    }

    public function testReadsSanctionsAndTheWidget(): void
    {
        $member = new MockResponse('{"communication_disabled_until":"2026-12-09T15:30:00+00:00"}');
        $widget = new MockResponse('{"name":"Club","presence_count":5,"instant_invite":null}');
        $adapter = $this->adapter($member, $widget);

        $sanctions = $adapter->sanctionsOf('7');
        self::assertSame('7', $sanctions[0]->memberId);
        self::assertSame(5, $adapter->widget()->presenceCount);
        self::assertSame(self::API.'/guilds/200/members/7', $member->getRequestUrl());
        self::assertSame(self::API.'/guilds/200/widget.json', $widget->getRequestUrl());
    }

    public function testAnErrorStatusSurfaces(): void
    {
        $this->expectException(ClientException::class);

        $this->adapter(new MockResponse('{"retry_after":1}', ['http_code' => 429]))->addRole('7', '3', 'Sync');
    }

    public function testAnotherApiBaseIsUsed(): void
    {
        $response = new MockResponse('{"roles":[]}');
        new DiscordAdapter(new MockHttpClient($response), '100', '200', 'bot-token', 'https://example.test/api')->rolesOf('7');

        self::assertSame('https://example.test/api/guilds/200/members/7', $response->getRequestUrl());
    }

    public function testIdsAreCheckedBeforeTheyGoIntoAPath(): void
    {
        foreach ([
            static fn (): mixed => new DiscordAdapter(new MockHttpClient(), '../1', '200', 'bot-token'),
            static fn (): mixed => new DiscordAdapter(new MockHttpClient(), '100', '2/0', 'bot-token'),
            fn (): mixed => $this->adapter()->rolesOf('7/roles'),
            function (): void {
                $this->adapter()->addRole('7', '3?x', 'Sync');
            },
            function (): void {
                $this->adapter()->removeRole('7', '', 'Sync');
            },
            fn (): mixed => $this->adapter()->interestedCount('9/0'),
        ] as $call) {
            try {
                $call();
                self::fail('An id that is not a Discord id is refused.');
            } catch (InvalidArgumentException $exception) {
                self::assertStringContainsString('is not a Discord id', $exception->getMessage());
            }
        }
    }

    /**
     * @return array<mixed>
     */
    private function headers(MockResponse $response): array
    {
        $headers = $response->getRequestOptions()['headers'];
        self::assertIsArray($headers);

        return $headers;
    }

    private function adapter(MockResponse ...$responses): DiscordAdapter
    {
        return new DiscordAdapter(new MockHttpClient($responses), '100', '200', 'bot-token');
    }
}
