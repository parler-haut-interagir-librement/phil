<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\LocaleBundle\Application\AccountPreference;
use Phil\LocaleBundle\Application\ReturnAddress;
use Phil\LocaleBundle\Application\SiteLocales;
use Phil\LocaleBundle\Domain\Event\LocaleChosen;
use Phil\LocaleBundle\Infrastructure\Http\ChoiceCookie;
use Phil\LocaleBundle\Infrastructure\Http\ChooseLocaleController;
use Phil\LocaleBundle\Infrastructure\Http\SameOriginGuard;
use Phil\LocaleBundle\Tests\Unit\Fixture\MemoryAccounts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\AbstractLogger;
use RuntimeException;
use Stringable;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

#[CoversClass(ChooseLocaleController::class)]
#[CoversClass(LocaleChosen::class)]
#[CoversClass(SameOriginGuard::class)]
final class ChooseLocaleControllerTest extends TestCase
{
    public function testTheChoiceIsKeptAndAnnounced(): void
    {
        $accounts = new MemoryAccounts('ada');
        $events = new EventDispatcher();
        $chosen = [];
        $events->addListener(LocaleChosen::class, static function (LocaleChosen $event) use (&$chosen): void {
            $chosen[] = [$event->locale->value, $event->account];
        });
        $response = $this->controller($events, $accounts)($this->choice('fr'));

        self::assertSame([303, '/plain'], [$response->getStatusCode(), $response->getTargetUrl()]);
        self::assertSame(['lang' => 'fr'], array_column(array_map(static fn (Cookie $cookie): array => [$cookie->getName(), $cookie->getValue()], $response->headers->getCookies()), 1, 0));
        self::assertSame(['ada' => 'fr'], $accounts->kept);
        self::assertSame([['fr', 'ada']], $chosen);
    }

    public function testAListenerThatFailsIsLogged(): void
    {
        $events = new EventDispatcher();
        $failure = new RuntimeException('Out of order.');
        $events->addListener(LocaleChosen::class, static fn (): never => throw $failure);
        $logger = new class extends AbstractLogger {
            /** @var list<array{mixed, string, array<array-key, mixed>}> */
            public array $records = [];

            #[Override]
            public function log(mixed $level, string|Stringable $message, array $context = []): void
            {
                $this->records[] = [$level, (string) $message, $context];
            }
        };

        self::assertCount(1, $this->controller($events, logger: $logger)($this->choice('fr'))->headers->getCookies());
        self::assertSame([['error', 'A listener of the event {event} failed.', ['event' => LocaleChosen::class, 'exception' => $failure]]], $logger->records);
        self::assertSame(303, $this->controller($events)($this->choice('fr'))->getStatusCode());
    }

    public function testALanguageTheSiteDoesNotServeIsRefused(): void
    {
        $accounts = new MemoryAccounts('ada');

        try {
            $this->controller(new EventDispatcher(), $accounts)($this->choice('de'));
            self::fail('A language the site does not serve was kept.');
        } catch (UnprocessableEntityHttpException $unprocessableEntityHttpException) {
            self::assertSame('The site is not translated into the language asked for.', $unprocessableEntityHttpException->getMessage());
        }

        self::assertSame([], $accounts->kept);
    }

    /**
     * @param array<string, string> $headers
     */
    #[DataProvider('origins')]
    public function testOnlyTheSiteItselfChooses(array $headers, bool $isTrusted): void
    {
        $request = $this->choice('fr');
        $request->headers->remove('Sec-Fetch-Site');
        $request->headers->add($headers);

        if (!$isTrusted) {
            $this->expectException(AccessDeniedHttpException::class);
            $this->expectExceptionMessageIs('The language was not chosen from this site.');
        }

        self::assertSame(303, $this->controller(new EventDispatcher())($request)->getStatusCode());
    }

    /**
     * @return iterable<string, array{array<string, string>, bool}>
     */
    public static function origins(): iterable
    {
        yield 'the same origin' => [['Sec-Fetch-Site' => 'same-origin'], true];
        yield 'another subdomain' => [['Sec-Fetch-Site' => 'same-site', 'Origin' => 'http://a.example'], false];
        yield 'another site' => [['Sec-Fetch-Site' => 'cross-site'], false];
        yield 'typed' => [['Sec-Fetch-Site' => 'none'], false];
        yield 'an older browser' => [['Origin' => 'http://a.example'], true];
        yield 'an older browser, another site' => [['Origin' => 'http://b.example'], false];
        yield 'an opaque origin' => [['Origin' => 'null'], false];
        yield 'neither header' => [[], false];
    }

    private function choice(string $locale): Request
    {
        return Request::create('http://a.example/locale/choose', 'POST', ['locale' => $locale, '_target' => '/plain'], server: ['HTTP_SEC_FETCH_SITE' => 'same-origin']);
    }

    private function controller(EventDispatcherInterface $events, MemoryAccounts $accounts = new MemoryAccounts(), ?AbstractLogger $logger = null): ChooseLocaleController
    {
        $locales = new SiteLocales(['en' => [], 'fr' => []]);

        return new ChooseLocaleController($locales, new AccountPreference($accounts, $accounts), new ChoiceCookie('lang', 1), new ReturnAddress($locales), $events, $logger);
    }
}
