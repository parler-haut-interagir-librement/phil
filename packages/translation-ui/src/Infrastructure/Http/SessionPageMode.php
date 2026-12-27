<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Infrastructure\Http;

use Override;
use Phil\TranslationUi\Application\Contract\PageMode;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The page mode a person turned on for their session. It holds for the pages read in a browser only: never for a form
 * being sent, whose texts may leave in an email or be stored, nor for the answer to a script, nor for the pages of this
 * package, nor for a route declared stateless.
 */
final readonly class SessionPageMode implements PageMode
{
    public const string SESSION_KEY = '_phil_translation_ui_page_mode';

    public function __construct(
        private RequestStack $requests,
    ) {
    }

    #[Override]
    public function isOn(): bool
    {
        $request = $this->requests->getMainRequest();

        return $request instanceof Request
            && $request->isMethod(Request::METHOD_GET)
            && !$request->isXmlHttpRequest()
            && \in_array('text/html', $request->getAcceptableContentTypes(), true)
            && true !== $request->attributes->get('_stateless')
            && !str_starts_with($request->attributes->getString('_route'), 'phil_translation')
            && $this->isKnownOn($request);
    }

    public function isTurnedOn(Request $request): bool
    {
        // A visitor without a session does not get one for this.
        return $request->hasSession() && $request->hasPreviousSession() && true === $request->getSession()->get(self::SESSION_KEY);
    }

    public function turn(Request $request, bool $on): void
    {
        if ($on) {
            $request->getSession()->set(self::SESSION_KEY, true);
        } else {
            $request->getSession()->remove(self::SESSION_KEY);
        }
    }

    /**
     * The session is read once per request: a streamed answer draws its texts after the session was closed and the headers
     * sent, when opening it again fails.
     */
    private function isKnownOn(Request $request): bool
    {
        if (!$request->hasSession()) {
            return false;
        }

        if (!$request->attributes->has(self::SESSION_KEY)) {
            $request->attributes->set(self::SESSION_KEY, $this->isTurnedOn($request));
        }

        return true === $request->attributes->get(self::SESSION_KEY);
    }
}
