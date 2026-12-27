<?php

declare(strict_types=1);

namespace Phil\SpacesBundle\Tests\Unit\Application;

use Phil\Spaces\SpaceRef;
use Phil\SpacesBundle\Application\SpaceAccess;
use Phil\SpacesBundle\Infrastructure\Security\SpaceVoter;
use Phil\SpacesBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

#[CoversClass(SpaceAccess::class)]
#[CoversClass(SpaceVoter::class)]
final class SpaceAccessTest extends TestCase
{
    public function testWhoManagesASpace(): void
    {
        $world = new World();
        $managers = static fn (SpaceRef $space): array => array_values(array_filter(['ada', 'bob', 'cleo', 'zoe'], static fn (string $name): bool => $world->access->manages(World::user($name), $space)));

        self::assertSame(['ada'], $managers($world->chess));
        self::assertSame(['cleo'], $managers(new SpaceRef('group', 'go')));
        self::assertSame([], $managers(new SpaceRef('group', 'none')));
        self::assertSame([], $managers(new SpaceRef('course', 'chess')));
        self::assertFalse($world->access->manages(null, $world->chess));
    }

    public function testAPermissionNeedsTheModuleAndARole(): void
    {
        $world = new World();
        $allowed = static fn (string $permission): array => array_values(array_filter(['ada', 'bob', 'cleo', ''], static fn (string $name): bool => $world->access->allows('' === $name ? null : World::user($name), $permission, $world->chess)));

        self::assertSame([[], []], [$allowed('forum.post'), $allowed('forum.read')], 'off');
        $world->spaces->enable($world->chess, 'forum');
        // Who manages the space holds none of the permissions of its modules for that.
        self::assertSame([['bob'], ['bob', '']], [$allowed('forum.post'), $allowed('forum.read')]);
        self::assertSame([[], [], []], [$allowed('forum.close_topic'), $allowed('forum.none'), $allowed('none.post')]);
        $world->spaces->setRoles($world->chess, 'forum.post', ['organizer']);
        self::assertSame(['ada'], $allowed('forum.post'));
        $world->spaces->disable($world->chess, 'forum');
        self::assertSame([], $allowed('forum.post'));
        self::assertFalse($world->access->allows(World::user('bob'), 'forum.read', new SpaceRef('course', 'chess')));
    }

    public function testAModuleWhoseDependencyIsOffRefusesItsPermissions(): void
    {
        $world = new World();
        $world->spaces->enable($world->chess, 'forum');
        $world->spaces->enable($world->chess, 'calendar');
        self::assertTrue($world->access->allows(World::user('ada'), 'calendar.manage', $world->chess));

        // The library refuses to turn it off by itself: another version of the application may have.
        $state = $world->state();
        $forum = $state->module('forum');
        self::assertNotNull($forum);
        $world->store->save($state->withModule('forum', $forum->withEnabled(false))->withVersion(3), 2);
        $world->memory->reset();
        self::assertFalse($world->access->allows(World::user('ada'), 'calendar.manage', $world->chess));
    }

    /**
     * @param VoterInterface::ACCESS_* $expected
     */
    #[DataProvider('votes')]
    public function testTheVoter(string $attribute, mixed $subject, string $name, int $expected): void
    {
        $world = new World();
        $world->spaces->enable($world->chess, 'forum');

        $token = '' === $name ? new NullToken() : new UsernamePasswordToken(World::user($name), 'main');

        self::assertSame($expected, new SpaceVoter($world->access)->vote($token, $subject, [$attribute], $vote = new Vote()));
        self::assertSame(VoterInterface::ACCESS_DENIED === $expected ? ['No role of the person in this space gives this right, or its module is not active.'] : [], $vote->reasons);
    }

    /**
     * @return iterable<string, array{string, mixed, string, int}>
     */
    public static function votes(): iterable
    {
        $chess = new SpaceRef('group', 'chess');

        yield 'the manager' => ['PHIL_SPACES_MANAGE', $chess, 'ada', VoterInterface::ACCESS_GRANTED];
        yield 'a member' => ['PHIL_SPACES_MANAGE', $chess, 'bob', VoterInterface::ACCESS_DENIED];
        yield 'the manager of another space' => ['PHIL_SPACES_MANAGE', $chess, 'cleo', VoterInterface::ACCESS_DENIED];
        yield 'a permission held' => ['forum.post', $chess, 'bob', VoterInterface::ACCESS_GRANTED];
        yield 'a permission not held' => ['forum.post', $chess, 'ada', VoterInterface::ACCESS_DENIED];
        yield 'a visitor' => ['forum.read', $chess, '', VoterInterface::ACCESS_GRANTED];
        yield 'a permission nobody declares' => ['forum.none', $chess, 'bob', VoterInterface::ACCESS_DENIED];
        yield 'a role' => ['ROLE_ADMIN', $chess, 'ada', VoterInterface::ACCESS_ABSTAIN];
        yield 'another object' => ['forum.post', new stdClass(), 'bob', VoterInterface::ACCESS_ABSTAIN];
        yield 'no subject' => ['PHIL_SPACES_MANAGE', null, 'ada', VoterInterface::ACCESS_ABSTAIN];
    }

    public function testWhatTheVoterDeclaresToSymfony(): void
    {
        $voter = new SpaceVoter(new World()->access);
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote(new NullToken(), new SpaceRef('group', 'chess'), ['forum.post']));

        self::assertSame([true, true, false, false], array_map($voter->supportsAttribute(...), ['PHIL_SPACES_MANAGE', 'forum.post', 'ROLE_USER', 'forum']));
        self::assertSame([true, false, false], array_map($voter->supportsType(...), [SpaceRef::class, 'null', stdClass::class]));
    }
}
