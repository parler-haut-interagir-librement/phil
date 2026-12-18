<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Tests\Unit\Infrastructure\Security;

use Override;
use Phil\ContentBundle\Application\Contract\ContentOwners;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\ContentBundle\Infrastructure\Security\ContentPermission;
use Phil\ContentBundle\Infrastructure\Security\ContentVoter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AccessDecision;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManager;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\RoleVoter;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Symfony\Component\Security\Core\User\InMemoryUser;

#[CoversClass(ContentVoter::class)]
#[CoversClass(ContentPermission::class)]
final class ContentVoterTest extends TestCase
{
    /**
     * @return iterable<string, array{ContentPermission}>
     */
    public static function permissions(): iterable
    {
        foreach (ContentPermission::cases() as $permission) {
            yield $permission->key() => [$permission];
        }
    }

    #[DataProvider('permissions')]
    public function testEachRightIsRefusedWithoutItsRole(ContentPermission $permission): void
    {
        $role = 'ROLE_'.strtoupper($permission->key());
        $voter = $this->voter([$permission->key() => $role]);
        $mine = ContentReference::of('news', '1');
        $vote = new Vote();

        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($this->user('alice', 'ROLE_EDITOR'), $mine, [$permission->value], $vote));
        self::assertSame([\sprintf('The right "%s" of "news" asks "%s".', $permission->key(), $role)], $vote->reasons);
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($this->user('alice', 'ROLE_EDITOR'), 'news', [$permission->value]));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($this->user('alice', 'ROLE_EDITOR', $role), $mine, [$permission->value]));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($this->user('alice', 'ROLE_EDITOR', $role), 'news', [$permission->value]));
    }

    public function testTheContentOfOthersAsksTheRightOthersAsWell(): void
    {
        $voter = $this->voter(['others' => 'ROLE_CHIEF']);
        $alices = ContentReference::of('news', '1');
        $nobodys = ContentReference::of('news', '2');
        $vote = new Vote();

        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($this->user('alice', 'ROLE_EDITOR'), $alices, [ContentPermission::Save->value]));
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($this->user('bob', 'ROLE_EDITOR'), $alices, [ContentPermission::Save->value], $vote));
        self::assertSame(['The right "others" of "news" asks "ROLE_CHIEF".'], $vote->reasons);
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($this->user('alice', 'ROLE_EDITOR'), $nobodys, [ContentPermission::View->value]), "A content nobody owns is someone else's.");
        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($this->user('bob', 'ROLE_EDITOR', 'ROLE_CHIEF'), $alices, [ContentPermission::Save->value]));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($this->user('bob', 'ROLE_EDITOR'), 'news', [ContentPermission::Save->value]), 'A kind has no owner.');
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter(['others' => 'ROLE_CHIEF'], owners: false)->vote($this->user('alice', 'ROLE_EDITOR'), $alices, [ContentPermission::Save->value]), "Without owners, every content is someone else's.");
    }

    public function testAnAnonymousTokenOwnsNothing(): void
    {
        // Grants ROLE_EDITOR to any token, so that the anonymous token reaches the check of the owner.
        $decisions = new class implements AccessDecisionManagerInterface {
            /**
             * @param array<mixed> $attributes
             */
            #[Override]
            public function decide(TokenInterface $token, array $attributes, mixed $object = null, ?AccessDecision $accessDecision = null): bool
            {
                return ['ROLE_EDITOR'] === $attributes;
            }
        };
        $voter = new ContentVoter($decisions, $this->roles(['others' => 'ROLE_CHIEF']), new class implements ContentOwners {
            #[Override]
            public function ownerOf(ContentReference $content): string
            {
                return '';
            }
        });

        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote(new NullToken(), ContentReference::of('news', '1'), [ContentPermission::Save->value]));
    }

    public function testOtherAttributesAndKindsAreNotDecided(): void
    {
        $voter = $this->voter([]);
        $alice = $this->user('alice', 'ROLE_EDITOR');

        self::assertTrue($voter->supportsAttribute(ContentPermission::Publish->value));
        self::assertFalse($voter->supportsAttribute('ROLE_EDITOR'));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($alice, ContentReference::of('news', '1'), ['phil_content.erase']));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($alice, ContentReference::of('event', '1'), [ContentPermission::View->value]));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($alice, 'event', [ContentPermission::View->value]));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($alice, null, [ContentPermission::View->value]));
    }

    public function testThePermissionsAreNamedByTheirKeys(): void
    {
        self::assertSame(['view', 'create', 'save', 'delete', 'publish', 'history', 'others'], ContentPermission::keys());
        self::assertSame('publish', ContentPermission::Publish->key());
    }

    /**
     * @param array<string, string> $roles
     */
    private function voter(array $roles, bool $owners = true): ContentVoter
    {
        return new ContentVoter(new AccessDecisionManager([new RoleVoter()]), $this->roles($roles), $owners ? new class implements ContentOwners {
            #[Override]
            public function ownerOf(ContentReference $content): ?string
            {
                return '1' === $content->resourceId ? 'alice' : null;
            }
        } : null);
    }

    /**
     * The roles of the kind `news`: `ROLE_EDITOR` for each right `$roles` leaves out.
     *
     * @param array<string, string> $roles
     *
     * @return array<string, array<string, string>>
     */
    private function roles(array $roles): array
    {
        return ['news' => [...array_fill_keys(ContentPermission::keys(), 'ROLE_EDITOR'), ...$roles]];
    }

    private function user(string $name, string ...$roles): TokenInterface
    {
        return new UsernamePasswordToken(new InMemoryUser($name, null, array_values($roles)), 'main', array_values($roles));
    }
}
