<?php

declare(strict_types=1);

namespace Phil\AgeGateBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\AgeGate\AgeBracket;
use Phil\AgeGate\AgeSignal;
use Phil\AgeGate\AssuranceMethod;
use Phil\AgeGateBundle\Infrastructure\Session\SessionAgeSignalStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Exception\SessionNotFoundException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

#[CoversClass(SessionAgeSignalStore::class)]
final class SessionAgeSignalStoreTest extends TestCase
{
    public function testTheSignalIsKeptAsTheLibraryWritesIt(): void
    {
        [$store, $session] = $this->store();
        $signal = $this->signal();
        $store->save($signal);

        self::assertSame(['bracket' => '18+', 'method' => 'self-declaration', 'observedAt' => '2026-12-11T19:30:00Z'], $session->get('phil_age_gate.signal'));
        self::assertEquals($signal, $store->load());
    }

    public function testASessionWithoutASignalGivesNone(): void
    {
        [$store, $session] = $this->store();
        $session->set('other', 'value');

        self::assertNull($store->load());
    }

    public function testASignalItCannotReadIsDroppedAndTheVisitorAskedAgain(): void
    {
        [$store, $session] = $this->store();
        $session->set(SessionAgeSignalStore::KEY, ['bracket' => '18+', 'method' => 'face-scan', 'observedAt' => '2026-12-11T19:30:00Z']);

        self::assertNull($store->load());
        self::assertFalse($session->has(SessionAgeSignalStore::KEY));
    }

    public function testASessionTheVisitorNeverOpenedIsNotStarted(): void
    {
        $session = new Session(new MockArraySessionStorage());
        $request = Request::create('/tables/7');
        $request->setSession($session);

        self::assertNull(new SessionAgeSignalStore(new RequestStack([$request]))->load());
        self::assertFalse($session->isStarted());
    }

    public function testTheSessionOfAPreviousRequestIsRead(): void
    {
        $storage = new MockArraySessionStorage();
        $storage->setSessionData(['_sf2_attributes' => [SessionAgeSignalStore::KEY => $this->signal()->toArray()]]);

        $session = new Session($storage);
        $request = Request::create('/tables/7', cookies: [$session->getName() => 'visit']);
        $request->setSession($session);

        self::assertSame('18+', new SessionAgeSignalStore(new RequestStack([$request]))->load()?->bracket->key());
    }

    public function testTheMainRequestsSessionIsRead(): void
    {
        [$store, $session, $requests] = $this->store();
        $store->save($this->signal());
        $requests->push(Request::create('/_fragment'));

        self::assertSame('18+', $store->load()?->bracket->key());
        self::assertTrue($session->isStarted());
    }

    public function testWithoutARequestOrASessionThereIsNoSignal(): void
    {
        self::assertNull(new SessionAgeSignalStore(new RequestStack())->load());
        self::assertNull(new SessionAgeSignalStore(new RequestStack([Request::create('/')]))->load());
    }

    public function testSavingWithoutASessionFails(): void
    {
        $this->expectException(SessionNotFoundException::class);

        new SessionAgeSignalStore(new RequestStack([Request::create('/')]))->save($this->signal());
    }

    /**
     * @return array{SessionAgeSignalStore, Session, RequestStack}
     */
    private function store(): array
    {
        $session = new Session(new MockArraySessionStorage());
        $request = Request::create('/tables/7');
        $request->setSession($session);

        $requests = new RequestStack([$request]);

        return [new SessionAgeSignalStore($requests), $session, $requests];
    }

    private function signal(): AgeSignal
    {
        return new AgeSignal(AgeBracket::between(18, null), AssuranceMethod::SelfDeclaration, new DateTimeImmutable('2026-12-11T19:30:00Z'));
    }
}
