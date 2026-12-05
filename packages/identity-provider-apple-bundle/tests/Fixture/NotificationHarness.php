<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Tests\Fixture;

use Phil\IdentityProviderAppleBundle\Application\AppleKeys;
use Phil\IdentityProviderAppleBundle\Application\AppleSettings;
use Phil\IdentityProviderAppleBundle\Application\AppleTokenVerifier;
use Phil\IdentityProviderAppleBundle\Application\LinkedSessions;
use Phil\IdentityProviderAppleBundle\Application\NotificationReader;
use Phil\IdentityProviderAppleBundle\Application\NotificationReceiver;
use Phil\IdentityProviderAppleBundle\Application\NotificationSettings;
use Phil\IdentityProviderAppleBundle\Application\ReplayGuard;
use Phil\IdentityProviderBundle\Application\Journal;
use Phil\IdentityProviderBundle\Application\Sessions;
use Phil\IdentityProviderBundle\Domain\Model\Account\Account;
use Phil\IdentityProviderBundle\Domain\Model\External\LinkedIdentity;
use Phil\IdentityProviderBundle\Domain\Model\Session\AccountSession;
use Phil\IdentityProviderBundle\Infrastructure\Audit\NullAuditRecorder;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemoryAccountRepository;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemoryAccountSessionRepository;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemoryLinkedIdentityRepository;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

/**
 * A receiver of the local Apple's notifications, as the bundle's services build it, over the identity bundle's stores
 * in memory: an account linked to `FakeApple::SUBJECT` with two open sessions.
 */
final readonly class NotificationHarness
{
    public FakeApple $apple;

    public MockClock $clock;

    public ArrayAdapter $cache;

    public NotificationReader $reader;

    public InMemoryAccountRepository $accounts;

    public InMemoryLinkedIdentityRepository $identities;

    public InMemoryAccountSessionRepository $sessions;

    public EventDispatcher $dispatcher;

    public LockFactory $locks;

    public NotificationReceiver $receiver;

    public Account $account;

    public function __construct(NotificationSettings $settings = new NotificationSettings([FakeApple::SERVICES_ID]), bool $withSessions = true)
    {
        $this->apple = new FakeApple();
        $this->clock = new MockClock('@'.FakeApple::NOW);
        $this->cache = new ArrayAdapter(clock: $this->clock);
        $this->dispatcher = new EventDispatcher();
        $this->reader = new NotificationReader(new AppleTokenVerifier(new AppleKeys($this->apple->transport(), $this->cache, $this->clock)), $settings, $this->clock);

        $this->accounts = new InMemoryAccountRepository();
        $this->identities = new InMemoryLinkedIdentityRepository();
        $this->sessions = new InMemoryAccountSessionRepository();
        $this->account = Account::register('01JDTESTACCOUNT00000000000', 'ada@example.com', $this->clock->now());
        $this->accounts->save($this->account);
        $this->identities->save(LinkedIdentity::link($this->account->id(), AppleSettings::NAME, FakeApple::SUBJECT, $this->clock->now()));
        $this->sessions->save(
            AccountSession::open('session-1', $this->account->id(), 'device-1', ['pwd'], false, $this->clock->now()),
            AccountSession::open('session-2', $this->account->id(), 'device-2', ['pwd'], false, $this->clock->now()),
        );

        $this->locks = new LockFactory(new InMemoryStore());
        $this->receiver = new NotificationReceiver(
            $this->reader,
            new ReplayGuard($this->cache, $this->locks),
            new LinkedSessions($this->identities, $this->accounts, $withSessions ? new Sessions($this->sessions, new Journal(new NullAuditRecorder()), $this->clock) : null),
            $settings,
            $this->dispatcher,
        );
    }

    /**
     * The body Apple posts for a notification of this type about the subject.
     *
     * @param array<string, mixed> $event  more of the event
     * @param array<string, mixed> $claims more of the token; a null value removes a claim
     */
    public static function body(string $type, array $event = [], array $claims = [], string $subject = FakeApple::SUBJECT): string
    {
        return json_encode(['payload' => self::token($type, $event, $claims, $subject)], \JSON_THROW_ON_ERROR);
    }

    /**
     * A notification token, as Apple signs it.
     *
     * @param array<string, mixed> $event
     * @param array<string, mixed> $claims
     */
    public static function token(string $type, array $event = [], array $claims = [], string $subject = FakeApple::SUBJECT): string
    {
        $events = json_encode(array_replace(['type' => $type, 'sub' => $subject, 'event_time' => (FakeApple::NOW - 5) * 1000], $event), \JSON_THROW_ON_ERROR);

        return FakeApple::sign(array_filter(array_replace([
            'iss' => AppleSettings::ISSUER,
            'aud' => FakeApple::SERVICES_ID,
            'iat' => FakeApple::NOW,
            'jti' => bin2hex(random_bytes(8)),
            'events' => $events,
        ], $claims), static fn (mixed $value): bool => null !== $value));
    }

    /**
     * @return list<string> the identifiers of the open sessions of the account
     */
    public function openSessions(): array
    {
        return array_map(static fn (AccountSession $session): string => $session->id(), $this->sessions->openFor($this->account->id()));
    }
}
