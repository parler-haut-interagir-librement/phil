<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Tests\Unit\Infrastructure;

use Phil\EditorialCalendar\AuthorId;
use Phil\EditorialCalendar\ItemState;
use Phil\EditorialCalendar\PlannedItem;
use Phil\EditorialCalendarBundle\Infrastructure\Security\NoAccess;
use Phil\EditorialCalendarBundle\Infrastructure\Security\VotersAccess;
use Phil\Resource\ResourceReference;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Authorization\UserAuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\DisabledException;
use Symfony\Component\Security\Core\Exception\LockedException;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Core\User\InMemoryUserProvider;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[CoversClass(NoAccess::class)]
#[CoversClass(VotersAccess::class)]
final class AccessTest extends TestCase
{
    public function testNobodyWithoutSecurity(): void
    {
        $item = PlannedItem::restore('item', ResourceReference::of('article', '1'), 'One', 'en', new AuthorId('ada'), ItemState::Ready, null);

        foreach ([new NoAccess(), new VotersAccess()] as $access) {
            self::assertSame([false, false, false, false, false, null], [$access->mayView(), $access->mayPlan(), $access->mayPlan($item), $access->mayPublish($item), $access->mayFollow('ada'), $access->person()]);
        }
    }

    public function testTheVotersAreAsked(): void
    {
        $item = PlannedItem::restore('item', ResourceReference::of('article', '1'), 'One', 'en', new AuthorId('ada'), ItemState::Ready, null);
        $asked = [];
        $checker = self::createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturnCallback(static function (string $attribute, mixed $subject = null) use (&$asked): bool {
            $asked[] = [$attribute, $subject];

            return true;
        });
        $tokens = new TokenStorage();
        $access = new VotersAccess($checker, $tokens);
        self::assertNull(new VotersAccess($checker, $tokens)->person());
        $tokens->setToken(new NullToken());
        self::assertNull(new VotersAccess($checker, $tokens)->person());
        $tokens->setToken(new UsernamePasswordToken(new InMemoryUser('ada', null), 'main'));
        self::assertSame([true, true, true, true, 'ada'], [$access->mayView(), $access->mayPlan(), $access->mayPlan($item), $access->mayPublish($item), $access->person()]);
        self::assertSame([['PHIL_EDITORIAL_VIEW', null], ['PHIL_EDITORIAL_PLAN', null], ['PHIL_EDITORIAL_PLAN', $item], ['PHIL_EDITORIAL_PUBLISH', $item]], $asked);
    }

    public function testWhoMayFollow(): void
    {
        $rights = self::createStub(UserAuthorizationCheckerInterface::class);
        $rights->method('isGrantedForUser')->willReturnCallback(static fn (UserInterface $user, mixed $attribute): bool => 'PHIL_EDITORIAL_VIEW' === $attribute && \in_array('ROLE_EDITOR', $user->getRoles(), true));
        $users = new InMemoryUserProvider(array_fill_keys(['ada', 'disabled', 'expired'], ['roles' => ['ROLE_EDITOR']]) + ['bob' => ['roles' => ['ROLE_USER']]]);
        $checker = self::createStub(UserCheckerInterface::class);
        $checker->method('checkPreAuth')->willReturnCallback(static function (UserInterface $user): void {
            if ('disabled' === $user->getUserIdentifier()) {
                throw new DisabledException();
            }
        });
        $checker->method('checkPostAuth')->willReturnCallback(static function (UserInterface $user): void {
            if ('expired' === $user->getUserIdentifier()) {
                throw new LockedException();
            }
        });
        $access = new VotersAccess(null, null, $rights, $users, $checker);

        self::assertSame(['ada' => true, 'bob' => false, 'disabled' => false, 'expired' => false, 'gone' => false], array_combine($people = ['ada', 'bob', 'disabled', 'expired', 'gone'], array_map($access->mayFollow(...), $people)));

        foreach ([new VotersAccess(null, null, null, $users, $checker), new VotersAccess(null, null, $rights, null, $checker), new VotersAccess(null, null, $rights, $users)] as $incomplete) {
            self::assertFalse($incomplete->mayFollow('ada'));
        }
    }
}
