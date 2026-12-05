<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Tests\Unit\Application;

use ArrayObject;
use Phil\IdentityProviderAppleBundle\Application\Event\AppleNotificationReceived;
use Phil\IdentityProviderAppleBundle\Application\Exception\StateNotKept;
use Phil\IdentityProviderAppleBundle\Application\LinkedSessions;
use Phil\IdentityProviderAppleBundle\Application\NotificationReceipt;
use Phil\IdentityProviderAppleBundle\Application\NotificationReceiver;
use Phil\IdentityProviderAppleBundle\Application\NotificationSettings;
use Phil\IdentityProviderAppleBundle\Application\ReplayGuard;
use Phil\IdentityProviderAppleBundle\Domain\Exception\InvalidNotification;
use Phil\IdentityProviderAppleBundle\Domain\Notification\NotificationType;
use Phil\IdentityProviderAppleBundle\Tests\Fixture\FakeApple;
use Phil\IdentityProviderAppleBundle\Tests\Fixture\NotificationHarness;
use Phil\IdentityProviderAppleBundle\Tests\Fixture\RefusingPool;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

#[CoversClass(NotificationReceiver::class)]
#[CoversClass(NotificationReceipt::class)]
#[CoversClass(AppleNotificationReceived::class)]
final class NotificationReceiverTest extends TestCase
{
    public function testARevokedConsentClosesTheSessionsAndKeepsTheLink(): void
    {
        $harness = new NotificationHarness();
        $events = $this->listen($harness);

        $receipt = $harness->receiver->receive(NotificationHarness::body('consent-revoked', claims: ['jti' => 'n-1']));

        self::assertEquals(new NotificationReceipt(false, 2, false), $receipt);
        self::assertSame([], $harness->openSessions());
        self::assertNotNull($harness->identities->find('apple', FakeApple::SUBJECT));
        self::assertEquals([new AppleNotificationReceived(NotificationType::ConsentRevoked, $harness->account->id(), 2, false, ReplayGuard::notificationId('n-1'))], $events->getArrayCopy());
    }

    public function testARevokedConsentMayUnlink(): void
    {
        $harness = new NotificationHarness(new NotificationSettings([FakeApple::SERVICES_ID], unlinkOnConsentRevoked: true));

        self::assertEquals(new NotificationReceipt(false, 2, true), $harness->receiver->receive(NotificationHarness::body('consent-revoked')));
        self::assertNull($harness->identities->find('apple', FakeApple::SUBJECT));
    }

    public function testADeletedAccountClosesTheSessionsAndUnlinks(): void
    {
        $harness = new NotificationHarness();
        $events = $this->listen($harness);

        self::assertEquals(new NotificationReceipt(false, 2, true), $harness->receiver->receive(NotificationHarness::body('account-deleted', claims: ['jti' => 'n-2'])));
        self::assertNull($harness->identities->find('apple', FakeApple::SUBJECT));
        self::assertNotNull($harness->accounts->get($harness->account->id()));
        self::assertEquals([new AppleNotificationReceived(NotificationType::AccountDeleted, $harness->account->id(), 2, true, ReplayGuard::notificationId('n-2'))], $events->getArrayCopy());
    }

    public function testADeletedAccountSpelledAsTheOldDocumentationClosesTheSessionsToo(): void
    {
        $harness = new NotificationHarness();

        self::assertEquals(new NotificationReceipt(false, 2, true), $harness->receiver->receive(NotificationHarness::body('account-delete')));
        self::assertNull($harness->identities->find('apple', FakeApple::SUBJECT));
    }

    public function testADeletedAccountMayKeepTheLink(): void
    {
        $harness = new NotificationHarness(new NotificationSettings([FakeApple::SERVICES_ID], unlinkOnAccountDeleted: false));

        self::assertEquals(new NotificationReceipt(false, 2, false), $harness->receiver->receive(NotificationHarness::body('account-deleted')));
        self::assertNotNull($harness->identities->find('apple', FakeApple::SUBJECT));
    }

    public function testTheRelayEventsOnlyTellTheApplication(): void
    {
        $harness = new NotificationHarness(new NotificationSettings([FakeApple::SERVICES_ID], unlinkOnConsentRevoked: true));
        $events = $this->listen($harness);

        self::assertEquals(new NotificationReceipt(false), $harness->receiver->receive(NotificationHarness::body('email-disabled', claims: ['jti' => 'a'])));
        self::assertEquals(new NotificationReceipt(false), $harness->receiver->receive(NotificationHarness::body('email-enabled', claims: ['jti' => 'b'])));
        self::assertCount(2, $harness->openSessions());
        self::assertNotNull($harness->identities->find('apple', FakeApple::SUBJECT));
        self::assertEquals([
            new AppleNotificationReceived(NotificationType::EmailDisabled, $harness->account->id(), 0, false, ReplayGuard::notificationId('a')),
            new AppleNotificationReceived(NotificationType::EmailEnabled, $harness->account->id(), 0, false, ReplayGuard::notificationId('b')),
        ], $events->getArrayCopy());
    }

    public function testAnAppleIdLinkedToNoAccountIsOnlyAcknowledged(): void
    {
        $harness = new NotificationHarness();
        $events = $this->listen($harness);

        self::assertEquals(new NotificationReceipt(false), $harness->receiver->receive(NotificationHarness::body('account-deleted', claims: ['jti' => 'c'], subject: 'another')));
        self::assertCount(2, $harness->openSessions());
        self::assertNotNull($harness->identities->find('apple', FakeApple::SUBJECT));
        self::assertEquals([new AppleNotificationReceived(NotificationType::AccountDeleted, null, 0, false, ReplayGuard::notificationId('c'))], $events->getArrayCopy());
    }

    public function testAnUnknownTypeIsAcknowledgedAndLeftAlone(): void
    {
        $harness = new NotificationHarness();
        $events = $this->listen($harness);
        $body = NotificationHarness::body('transfer', claims: ['jti' => 'd']);

        self::assertEquals(new NotificationReceipt(false), $harness->receiver->receive($body));
        self::assertCount(2, $harness->openSessions());
        self::assertSame([], $events->getArrayCopy());
        self::assertEquals(new NotificationReceipt(true), $harness->receiver->receive($body));
    }

    public function testANotificationSentAgainIsAcknowledgedWithoutBeingActedOn(): void
    {
        $harness = new NotificationHarness();
        $events = $this->listen($harness);
        $body = NotificationHarness::body('consent-revoked', claims: ['jti' => 'e']);
        $harness->receiver->receive($body);

        self::assertEquals(new NotificationReceipt(true), $harness->receiver->receive(NotificationHarness::body('consent-revoked', claims: ['jti' => 'e'])));
        self::assertCount(1, $events);
    }

    public function testAFailureHalfwayGivesTheNotificationBack(): void
    {
        $harness = new NotificationHarness();
        $harness->dispatcher->addListener(AppleNotificationReceived::class, static function (): never {
            throw new RuntimeException('A listener failed.');
        });
        $body = NotificationHarness::body('consent-revoked', claims: ['jti' => 'f']);

        try {
            $harness->receiver->receive($body);
            self::fail('The failure was swallowed.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('A listener failed.', $runtimeException->getMessage());
        }

        $harness->dispatcher->removeListener(AppleNotificationReceived::class, $harness->dispatcher->getListeners(AppleNotificationReceived::class)[0]);
        self::assertFalse(new ReplayGuard($harness->cache, $harness->locks)->isKnown('f'));
        self::assertEquals(new NotificationReceipt(false), $harness->receiver->receive($body));
    }

    public function testAMarkNotSavedIsThrownAndGivesTheNotificationBack(): void
    {
        $harness = new NotificationHarness();
        $pool = new RefusingPool(1, true);
        $receiver = new NotificationReceiver($harness->reader, new ReplayGuard($pool, new LockFactory(new InMemoryStore())), new LinkedSessions($harness->identities, $harness->accounts), new NotificationSettings([FakeApple::SERVICES_ID]));

        try {
            $receiver->receive(NotificationHarness::body('email-disabled', claims: ['jti' => 'g']));
            self::fail('The mark was not saved, yet acknowledged.');
        } catch (StateNotKept $stateNotKept) {
            self::assertSame('The notification could not be marked as received.', $stateNotKept->getMessage());
        }

        self::assertSame([], $pool->getValues());
    }

    public function testARefusedNotificationIsThrownBeforeAnythingIsReserved(): void
    {
        $harness = new NotificationHarness();

        try {
            $harness->receiver->receive('{"a":1}');
            self::fail('The notification was accepted.');
        } catch (InvalidNotification $invalidNotification) {
            self::assertSame('The body carries no payload.', $invalidNotification->getMessage());
        }

        self::assertSame([], array_filter(array_keys($harness->cache->getValues()), static fn (string $key): bool => str_starts_with($key, 'phil_idp_apple.notification.')));
    }

    public function testWithoutADispatcherTheNotificationIsStillActedOn(): void
    {
        $harness = new NotificationHarness();
        $receiver = new NotificationReceiver($harness->reader, new ReplayGuard($harness->cache, $harness->locks), new LinkedSessions($harness->identities, $harness->accounts), new NotificationSettings([FakeApple::SERVICES_ID]));

        self::assertEquals(new NotificationReceipt(false, 0, true), $receiver->receive(NotificationHarness::body('account-deleted')));
    }

    /**
     * @return ArrayObject<int, object>
     */
    private function listen(NotificationHarness $harness): ArrayObject
    {
        $events = new ArrayObject();
        $harness->dispatcher->addListener(AppleNotificationReceived::class, static function (object $event) use ($events): void {
            $events[] = $event;
        });

        return $events;
    }
}
