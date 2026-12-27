<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Infrastructure\Http;

use Phil\LocaleBundle\Application\AccountPreference;
use Phil\LocaleBundle\Application\ReturnAddress;
use Phil\LocaleBundle\Application\ServedLocale;
use Phil\LocaleBundle\Application\SiteLocales;
use Phil\LocaleBundle\Domain\Event\LocaleChosen;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Keeps the language a visitor chose with the switcher, in their browser and on their account, and sends them back to the
 * page they were reading.
 */
final readonly class ChooseLocaleController
{
    public const string ROUTE = 'phil_locale_choose';

    public const string LOCALE = 'locale';

    public const string TARGET = '_target';

    public function __construct(
        private SiteLocales $locales,
        private AccountPreference $preference,
        private ChoiceCookie $cookie,
        private ReturnAddress $addresses,
        private EventDispatcherInterface $events,
    ) {
    }

    public function __invoke(Request $request): RedirectResponse
    {
        SameOriginGuard::assert($request);
        $served = $this->locales->find($request->request->getString(self::LOCALE));

        if (!$served instanceof ServedLocale) {
            throw new UnprocessableEntityHttpException('The site is not translated into the language asked for.');
        }

        $account = $this->preference->keep($served->locale);
        $this->events->dispatch(new LocaleChosen($served->locale, $account));

        $response = new RedirectResponse($this->addresses->of($request->request->getString(self::TARGET), $request), Response::HTTP_SEE_OTHER);
        $response->headers->setCookie($this->cookie->write($served->locale, $request));

        return $response;
    }
}
