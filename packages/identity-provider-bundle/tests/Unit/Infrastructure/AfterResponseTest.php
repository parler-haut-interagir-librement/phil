<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Tests\Unit\Infrastructure;

use ArrayObject;
use Override;
use Phil\IdentityProviderBundle\Domain\Model\Session\AccountSession;
use Phil\IdentityProviderBundle\Infrastructure\Http\TerminateAfterResponse;
use Phil\IdentityProviderBundle\Infrastructure\Mailer\AfterResponseAccountMailer;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\RecordingMailer;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\Services;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Contracts\Translation\LocaleAwareInterface;

#[CoversClass(TerminateAfterResponse::class)]
#[CoversClass(AfterResponseAccountMailer::class)]
final class AfterResponseTest extends TestCase
{
    public function testTheWorkWaitsUntilRunThenRunsInOrderWithTheWorkItKeeps(): void
    {
        $afterResponse = new TerminateAfterResponse();
        $done = new ArrayObject();
        $afterResponse->defer(static function () use ($afterResponse, $done): void {
            $done[] = 'first';
            $afterResponse->defer(static function () use ($done): void {
                $done[] = 'kept by the first';
            });
        });
        $afterResponse->defer(static function () use ($done): void {
            $done[] = 'second';
        });

        self::assertCount(0, $done);

        $afterResponse->run();
        self::assertSame(['first', 'second', 'kept by the first'], $done->getArrayCopy());

        $afterResponse->run();
        self::assertCount(3, $done, 'each work runs once');
    }

    public function testTheResetOfTheServicesRunsWhatIsLeft(): void
    {
        $afterResponse = new TerminateAfterResponse();
        $done = false;
        $afterResponse->defer(static function () use (&$done): void {
            $done = true;
        });

        $afterResponse->reset();

        self::assertTrue($done);
    }

    public function testAWorkThatFailsStopsNoOtherAndTheFirstErrorIsThrownAtTheEnd(): void
    {
        $afterResponse = new TerminateAfterResponse();
        $first = new RuntimeException('first');
        $done = false;
        $afterResponse->defer(static fn (): never => throw $first);
        $afterResponse->defer(static fn (): never => throw new RuntimeException('second'));
        $afterResponse->defer(static function () use (&$done): void {
            $done = true;
        });

        try {
            $afterResponse->run();
            self::fail('The error is thrown again.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame($first, $runtimeException);
        }

        self::assertTrue($done);
    }

    public function testEachWorkRunsInTheLocaleOfTheRequestThatKeptIt(): void
    {
        $locales = new class implements LocaleAwareInterface {
            public string $locale = 'fr';

            #[Override]
            public function setLocale(string $locale): void
            {
                $this->locale = $locale;
            }

            #[Override]
            public function getLocale(): string
            {
                return $this->locale;
            }
        };
        $afterResponse = new TerminateAfterResponse($locales);
        $seen = [];
        $afterResponse->defer(static function () use ($locales, &$seen): void {
            $seen[] = $locales->getLocale();
        });
        $locales->locale = 'de';
        $afterResponse->defer(static fn (): never => throw new RuntimeException('failed'));

        // The main request finished: `LocaleAwareListener` put the default locale back.
        $locales->locale = 'en';

        try {
            $afterResponse->run();
        } catch (RuntimeException) {
        }

        self::assertSame(['fr'], $seen);
        self::assertSame('en', $locales->locale, 'the locale is given back, even after a failure');
    }

    public function testEveryMessageLeavesOnceTheResponseIsOut(): void
    {
        $services = new Services();
        $account = $services->account();
        $inner = new RecordingMailer();
        $afterResponse = new TerminateAfterResponse();
        $mailer = new AfterResponseAccountMailer($inner, $afterResponse);
        $session = AccountSession::open(str_repeat('s', 43), $account->id(), 'Firefox on Linux', ['pwd'], true, $services->clock->now());

        $mailer->sendVerification($account, 'https://id.example/verify');
        $mailer->sendEmailChange($account, 'https://id.example/change');
        $mailer->sendEmailChanged($account, 'former@example.com');
        $mailer->sendPasswordReset($account, 'https://id.example/reset');
        $mailer->sendLoginLink($account, 'https://id.example/login');
        $mailer->sendRiskySignIn($account, $session);
        self::assertSame([], $inner->sent);

        $afterResponse->run();
        self::assertSame([
            ['verify', $account->id(), 'https://id.example/verify'],
            ['change', $account->id(), 'https://id.example/change'],
            ['changed', $account->id(), 'former@example.com'],
            ['reset', $account->id(), 'https://id.example/reset'],
            ['login', $account->id(), 'https://id.example/login'],
            ['risky', $account->id(), 'Firefox on Linux'],
        ], $inner->sent);
    }
}
