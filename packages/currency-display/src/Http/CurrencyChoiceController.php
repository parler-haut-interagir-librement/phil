<?php

declare(strict_types=1);

namespace Phil\CurrencyDisplay\Http;

use Phil\CurrencyDisplay\VisitorCurrency;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The answer of the currency menu: the visitor's choice kept a year in a cookie, then back to the page they were on.
 *
 * The choice changes nothing but the indicative prices, so the form carries no CSRF token: a forged one changes a
 * display preference at most. An unoffered currency forgets the choice, and the locale's region decides again.
 */
final readonly class CurrencyChoiceController
{
    public const string ROUTE = 'phil_currency_display_choose';

    public const string DEFAULT_COOKIE = 'phil_currency';

    public function __construct(
        private VisitorCurrency $visitors,
        private string $cookie = self::DEFAULT_COOKIE,
    ) {
    }

    public function __invoke(Request $request): RedirectResponse
    {
        $currency = $request->request->getString('currency');
        $response = new RedirectResponse(self::returnPath($request->request->getString('return')), Response::HTTP_SEE_OTHER);

        if ($this->visitors->offers($currency)) {
            $response->headers->setCookie(Cookie::create($this->cookie, $currency, '+1 year', secure: $request->isSecure(), sameSite: Cookie::SAMESITE_LAX));
        } else {
            $response->headers->clearCookie($this->cookie, secure: $request->isSecure(), sameSite: Cookie::SAMESITE_LAX);
        }

        return $response;
    }

    /**
     * The page to go back to: a path of this site, never another one.
     *
     * A browser reads `//host` and `/\host` as another site, and drops tabs and line breaks before reading, so any
     * control character sends the visitor home instead.
     */
    public static function returnPath(string $return): string
    {
        return 1 === preg_match('~^/(?![/\\\\])[^\x00-\x1F\x7F]*$~D', $return) ? $return : '/';
    }
}
