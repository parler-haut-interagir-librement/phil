<?php

declare(strict_types=1);

namespace Phil\FormsAutosaveBundle\Infrastructure\Http;

use Phil\FormsAutosaveBundle\Application\Drafts;
use Phil\FormsAutosaveBundle\Domain\ValueObject\DraftKey;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * Forgets the drafts of the forms submitted in the request and still valid when the response leaves, unless it is an
 * error, after which the input may have been handled nowhere: their copies on the server are deleted, each only at the
 * revision the controller says left with the form, and their keys are set in a cookie on the response — a redirection, usually — that the
 * controller reads on the next page it runs on, then deletes. The keys tell nothing of the forms or the user; the
 * cookie keeps the ten latest, for a day, readable by scripts.
 */
final readonly class DoneCookie
{
    public const string ATTRIBUTE = '_phil_forms_autosave_done';

    public const string COOKIE = 'phil_forms_autosave_done';

    /** The start of the name of the cookie holding the revision sent with a form, its draft's key after it. */
    public const string SENT = 'phil_forms_autosave_sent_';

    /** How many keys the cookie keeps, the latest. */
    public const int KEEP = 10;

    /** The separator of keys, a character no key has. */
    public const string SEPARATOR = '.';

    public function __construct(
        private ClockInterface $clock,
        private ?Drafts $drafts = null,
    ) {
    }

    public function __invoke(ResponseEvent $event): void
    {
        if ($event->getResponse()->getStatusCode() >= Response::HTTP_BAD_REQUEST) {
            return;
        }

        $request = $event->getRequest();
        $submitted = $request->attributes->get(self::ATTRIBUTE);
        $done = [];

        foreach (\is_array($submitted) ? $submitted : [] as $draft) {
            if ($draft instanceof SubmittedDraft && $draft->form->isValid()) {
                $done[] = $draft->key->value;

                $revision = $request->cookies->all()[self::SENT.$draft->key->value] ?? null;

                if (null !== $draft->user && \is_string($revision) && 1 === preg_match('/^[1-9]\d{0,9}$/D', $revision)) {
                    $this->drafts?->discardSent($draft->user, $draft->key, (int) $revision);
                }
            }
        }

        if ([] === $done) {
            return;
        }

        $previous = $request->cookies->getString(self::COOKIE);
        $keys = array_filter([...explode(self::SEPARATOR, $previous), ...$done], static fn (string $key): bool => 1 === preg_match(DraftKey::PATTERN, $key));
        // A key sent again moves to the end, among the latest.
        $keys = \array_slice(array_reverse(array_unique(array_reverse($keys))), -self::KEEP);

        $event->getResponse()->headers->setCookie(Cookie::create(self::COOKIE)
            ->withValue(implode(self::SEPARATOR, $keys))
            ->withExpires($this->clock->now()->modify('+1 day'))
            ->withPath('/')
            ->withSecure($request->isSecure())
            ->withHttpOnly(false)
            ->withSameSite(Cookie::SAMESITE_LAX));
    }
}
