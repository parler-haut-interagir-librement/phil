<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Infrastructure\Http;

use Phil\NotificationsBundle\Application\Contract\DigestUnsubscriber;
use Phil\NotificationsBundle\Application\NotificationType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * The signed link of a digest, imported outside the login firewall: the signature is the authentication.
 *
 * A `POST` — the one-click unsubscription of RFC 8058 a mail client sends with `List-Unsubscribe=One-Click`, or the
 * button of the page — stops the recipient's digest at once, without a CSRF token or a confirmation, and answers
 * `200`. A `GET` changes nothing: a link scanner or a preview may follow it; it shows the page with that button. A link
 * not signed, altered or expired gets a `403`.
 *
 * The page is `@PhilNotifications/digest/unsubscribe.html.twig`, given `state` (`confirm`, `done` or `refused`) and
 * `action`, the signed address the button posts to; without Twig, the same form in plain HTML, and a
 * line of text once it is posted or refused.
 */
final readonly class DigestUnsubscribeController
{
    public const string TEMPLATE = '@PhilNotifications/digest/unsubscribe.html.twig';

    public function __construct(
        private UriSigner $signer,
        private DigestUnsubscriber $unsubscriber,
        private TranslatorInterface $translator,
        private ?Environment $twig = null,
        private string $template = self::TEMPLATE,
    ) {
    }

    public function __invoke(Request $request, string $recipient): Response
    {
        if (!$this->signer->checkRequest($request)) {
            return $this->page($request, 'refused', '', Response::HTTP_FORBIDDEN);
        }

        if (!$request->isMethod(Request::METHOD_POST)) {
            return $this->page($request, 'confirm', $request->getUri(), Response::HTTP_OK);
        }

        $this->unsubscriber->unsubscribe($recipient);

        return $this->page($request, 'done', '', Response::HTTP_OK);
    }

    private function page(Request $request, string $state, string $action, int $status): Response
    {
        $response = match (true) {
            $this->twig instanceof Environment => new Response($this->twig->render($this->template, ['state' => $state, 'action' => $action]), $status),
            'confirm' === $state => new Response($this->form($request->getLocale(), $action), $status, ['Content-Type' => 'text/html; charset=UTF-8']),
            default => new Response($this->label($state), $status, ['Content-Type' => 'text/plain; charset=UTF-8']),
        };
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }

    private function form(string $locale, string $action): string
    {
        return vsprintf(
            '<!DOCTYPE html><html lang="%1$s"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>%2$s</title></head><body><main><h1>%2$s</h1><p>%3$s</p><form method="post" action="%4$s"><button type="submit">%5$s</button></form></main></body></html>',
            array_map(
                static fn (string $text): string => htmlspecialchars($text, \ENT_QUOTES | \ENT_SUBSTITUTE),
                [str_replace('_', '-', $locale), $this->label('title'), $this->label('confirm'), $action, $this->label('button')],
            ),
        );
    }

    private function label(string $key): string
    {
        return $this->translator->trans('digest.unsubscribe.'.$key, [], NotificationType::DOMAIN);
    }
}
