<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Tests\Unit\Infrastructure;

use Phil\IdentityProviderBundle\Infrastructure\Federation\LinkIntents;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\Services;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

#[CoversClass(LinkIntents::class)]
final class LinkIntentsTest extends TestCase
{
    public function testAnIntentIsTakenOnceForItsAccountAndItsProviderInTime(): void
    {
        $services = new Services();
        $ada = $services->account();
        $bob = $services->account('bob@example.com');
        $intents = new LinkIntents($services->clock, 60);
        $request = new Request();
        $request->setSession(new Session(new MockArraySessionStorage()));

        self::assertFalse($intents->take($request, $ada, 'google', 'state-1'));

        $intents->remember($request, $ada, 'google', 'state-1');
        self::assertTrue($intents->take($request, $ada, 'google', 'state-1'));
        self::assertFalse($intents->take($request, $ada, 'google', 'state-1'), 'Once.');

        $intents->remember($request, $ada, 'google', 'state-1');
        self::assertFalse($intents->take($request, $bob, 'google', 'state-1'));
        self::assertFalse($intents->take($request, $ada, 'google', 'state-1'), 'A wrong account spends it too.');

        $intents->remember($request, $ada, 'google', 'state-1');
        self::assertFalse($intents->take($request, $ada, 'github', 'state-1'));

        $intents->remember($request, $ada, 'google', 'state-1');
        $services->clock->modify('+60 seconds');
        self::assertTrue($intents->take($request, $ada, 'google', 'state-1'), 'Until its last second.');
        $intents->remember($request, $ada, 'google', 'state-1');
        $services->clock->modify('+61 seconds');
        self::assertFalse($intents->take($request, $ada, 'google', 'state-1'));

        $request->getSession()->set('phil_identity_provider.external_link', ['account' => $ada->id(), 'provider' => 'google', 'state' => 'state-1', 'expires' => (string) ($services->clock->now()->getTimestamp() + 60)]);
        self::assertFalse($intents->take($request, $ada, 'google', 'state-1'), 'A malformed intent is none.');
        $request->getSession()->set('phil_identity_provider.external_link', 'intent');
        self::assertFalse($intents->take($request, $ada, 'google', 'state-1'));

        self::assertFalse($intents->take(new Request(), $ada, 'google', 'state-1'), 'No session, no intent.');
    }

    #[TestWith(['state-2'])]
    #[TestWith([''])]
    #[TestWith([null])]
    public function testTheAnswerOfAnotherStartTakesNoIntent(?string $state): void
    {
        $services = new Services();
        $ada = $services->account();
        $intents = new LinkIntents($services->clock);
        $request = new Request();
        $request->setSession(new Session(new MockArraySessionStorage()));

        $intents->remember($request, $ada, 'google', 'state-1');
        self::assertFalse($intents->take($request, $ada, 'google', $state));
        self::assertFalse($intents->take($request, $ada, 'google', 'state-1'), 'It spends the intent.');

        // An intent kept by an earlier version, without its state.
        $request->getSession()->set('phil_identity_provider.external_link', ['account' => $ada->id(), 'provider' => 'google', 'expires' => $services->clock->now()->getTimestamp() + 60]);
        self::assertFalse($intents->take($request, $ada, 'google', $state));
    }

    public function testTheDefaultLifetimeIsTenMinutes(): void
    {
        $services = new Services();
        $ada = $services->account();
        $intents = new LinkIntents($services->clock);
        $request = new Request();
        $request->setSession(new Session(new MockArraySessionStorage()));

        $intents->remember($request, $ada, 'google', 'state-1');
        $services->clock->modify('+600 seconds');
        self::assertTrue($intents->take($request, $ada, 'google', 'state-1'));
        $intents->remember($request, $ada, 'google', 'state-1');
        $services->clock->modify('+601 seconds');
        self::assertFalse($intents->take($request, $ada, 'google', 'state-1'));
    }
}
