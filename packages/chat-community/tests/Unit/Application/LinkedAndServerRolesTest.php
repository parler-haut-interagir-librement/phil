<?php

declare(strict_types=1);

namespace Phil\ChatCommunity\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\ChatCommunity\Application\Port\MemberMetadata;
use Phil\ChatCommunity\Application\RoleConnectionUpdater;
use Phil\ChatCommunity\Application\RoleSynchronizer;
use Phil\ChatCommunity\Application\ServerJoiner;
use Phil\ChatCommunity\Domain\LinkedRoles\RoleConnection;
use Phil\ChatCommunity\Domain\LinkedRoles\RoleConnectionSchema;
use Phil\ChatCommunity\Domain\Roles\RoleChanges;
use Phil\ChatCommunity\Domain\Roles\RoleMapping;
use Phil\ChatCommunity\Domain\Server\JoinConsent;
use Phil\ChatCommunity\Tests\Unit\Support\FakeChatService;
use Phil\ChatCommunity\Tests\Unit\Support\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RoleConnectionUpdater::class)]
#[CoversClass(RoleSynchronizer::class)]
#[CoversClass(ServerJoiner::class)]
final class LinkedAndServerRolesTest extends TestCase
{
    public function testTheSchemaIsRegisteredAsDeclared(): void
    {
        $service = new FakeChatService();
        $schema = RoleConnectionSchema::defaults();

        new RoleConnectionUpdater($schema, $this->metadata([]), $service)->registerSchema();

        self::assertSame([['registerSchema', $schema]], $service->calls);
    }

    public function testAMemberConnectionCarriesTheApplicationsValues(): void
    {
        $service = new FakeChatService();
        $since = new DateTimeImmutable('2024-05-01');

        new RoleConnectionUpdater(RoleConnectionSchema::defaults(), $this->metadata(['member_since' => $since, 'trust_level' => 3]), $service, 'Community')
            ->update('7', 'member-token', 'ada');

        self::assertSame('pushConnection', $service->calls[0][0]);
        self::assertSame('member-token', $service->calls[0][1]);
        $connection = $service->calls[0][2];
        self::assertInstanceOf(RoleConnection::class, $connection);
        self::assertSame(['member_since' => $since, 'trust_level' => 3], $connection->values);
        self::assertSame('Community', $connection->platformName);
        self::assertSame('ada', $connection->platformUsername);
    }

    public function testSynchronizingAppliesAndLogsEveryChange(): void
    {
        $service = new FakeChatService();
        $service->heldRoles = ['3', '99'];

        $logger = new RecordingLogger();

        $changes = new RoleSynchronizer($this->mapping(), $service, $logger)->synchronize('7', ['member']);

        self::assertSame(['1'], $changes->added);
        self::assertSame(['3'], $changes->removed);
        self::assertSame([
            ['rolesOf', '7'],
            ['addRole', '7', '1', 'Roles synchronized from the site'],
            ['removeRole', '7', '3', 'Roles synchronized from the site'],
        ], $service->calls);
        self::assertSame([
            ['level' => 'info', 'message' => 'Chat role added', 'context' => ['member_id' => '7', 'role_id' => '1', 'reason' => 'Roles synchronized from the site']],
            ['level' => 'info', 'message' => 'Chat role removed', 'context' => ['member_id' => '7', 'role_id' => '3', 'reason' => 'Roles synchronized from the site']],
        ], $logger->records);
    }

    public function testASynchronizationIsUndoneByApplyingItsReverse(): void
    {
        $service = new FakeChatService();

        new RoleSynchronizer($this->mapping(), $service, new RecordingLogger())->apply('7', new RoleChanges(['1'], ['3'])->reversed(), 'Undone by a moderator');

        self::assertSame([['addRole', '7', '3', 'Undone by a moderator'], ['removeRole', '7', '1', 'Undone by a moderator']], $service->calls);
    }

    public function testAMemberWhoConsentedJoinsWithTheirMappedRoles(): void
    {
        $service = new FakeChatService();

        new ServerJoiner($service, $this->mapping())->join(new JoinConsent('7', new DateTimeImmutable()), 'member-token', ['organizer']);

        self::assertSame([['join', '7', 'member-token', ['2', '3']]], $service->calls);
    }

    private function mapping(): RoleMapping
    {
        return new RoleMapping(['member' => ['1'], 'organizer' => ['2', '3']]);
    }

    /**
     * @param array<string, bool|int|DateTimeImmutable|null> $values
     */
    private function metadata(array $values): MemberMetadata
    {
        return new readonly class($values) implements MemberMetadata {
            /**
             * @param array<string, bool|int|DateTimeImmutable|null> $values
             */
            public function __construct(private array $values)
            {
            }

            public function valuesFor(string $memberId): array
            {
                return '7' === $memberId ? $this->values : [];
            }
        };
    }
}
