<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Tests\Unit;

use Phil\AvailabilityBundle\Application\Contract\ResourcePeople;
use Phil\AvailabilityBundle\Infrastructure\Security\AvailabilityVoter;
use Phil\AvailabilityBundle\Infrastructure\Security\TokenCurrentPerson;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManager;
use Symfony\Component\Security\Core\Authorization\Voter\RoleVoter;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Symfony\Component\Security\Core\User\InMemoryUser;

#[CoversClass(AvailabilityVoter::class)]
#[CoversClass(TokenCurrentPerson::class)]
final class AvailabilityVoterTest extends TestCase
{
    /**
     * @return iterable<string, array{?string, string, mixed, bool, int}>
     */
    public static function votes(): iterable
    {
        [$manage, $own, $yes, $no] = [AvailabilityVoter::MANAGE, AvailabilityVoter::OWN, VoterInterface::ACCESS_GRANTED, VoterInterface::ACCESS_DENIED];

        yield 'a manager' => ['boss', $manage, null, true, $yes];
        yield 'a manager over a resource' => ['boss', $own, 'room', false, $yes];
        yield 'a person manages nothing' => ['ana', $manage, 'ana-1', true, $no];
        yield 'a person and their resource' => ['ana', $own, 'ana-1', true, $yes];
        yield 'a person and any resource of theirs' => ['ana', $own, null, true, $yes];
        yield 'a person and the resource of another' => ['ana', $own, 'bob-1', true, $no];
        yield 'a person and a resource of nobody' => ['ana', $own, 'room', true, $no];
        yield 'a person who records nothing themselves' => ['ana', $own, 'ana-1', false, $no];
        yield 'a person without a resource' => ['nobody', $own, null, true, $no];
        yield 'a visitor' => [null, $own, null, true, $no];
        yield 'a visitor and a resource of nobody' => [null, $own, 'room', true, $no];
        yield 'a subject of another kind' => ['boss', $own, new stdClass(), true, VoterInterface::ACCESS_ABSTAIN];
        yield 'a right of another package' => ['boss', 'phil_booking.manage', null, true, VoterInterface::ACCESS_ABSTAIN];
    }

    #[DataProvider('votes')]
    public function testWhoMayDoWhat(?string $user, string $right, mixed $subject, bool $selfService, int $expected): void
    {
        $token = $this->token($user);
        $storage = new TokenStorage();
        $storage->setToken($token);

        $people = new class implements ResourcePeople {
            private const array PEOPLE = ['ana-1' => 'ana', 'bob-1' => 'bob'];

            public function resourcesOf(string $person): array
            {
                return array_keys(self::PEOPLE, $person, true);
            }

            public function personOf(string $resourceId): ?string
            {
                return self::PEOPLE[$resourceId] ?? null;
            }
        };
        $voter = new AvailabilityVoter(new AccessDecisionManager([new RoleVoter()]), new TokenCurrentPerson($storage), $people, 'ROLE_MANAGER', $selfService);

        self::assertSame($expected, $voter->vote($token, $subject, [$right]));
    }

    public function testNobodyIsSignedIn(): void
    {
        $storage = new TokenStorage();
        self::assertNull(new TokenCurrentPerson($storage)->current());

        $storage->setToken(new NullToken());
        self::assertNull(new TokenCurrentPerson($storage)->current());
    }

    private function token(?string $user): TokenInterface
    {
        return null === $user ? new NullToken() : new UsernamePasswordToken(new InMemoryUser($user, null), 'main', 'boss' === $user ? ['ROLE_MANAGER'] : ['ROLE_USER']);
    }
}
