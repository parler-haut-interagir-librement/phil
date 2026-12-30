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
 * cookie keeps the twenty latest, for a day, readable by scripts.
 */
final readonly class DoneCookie
{
    public const string ATTRIBUTE = '_phil_forms_autosave_done';

    public const string COOKIE = 'phil_forms_autosave_done';

    /**
     * The start of the name of the cookie holding what was sent with a form, its draft's key after it: the revision held, 0
     * for none, then, after a dot, the name of the save the page had no answer to, if any.
     */
    public const string SENT = 'phil_forms_autosave_sent_';

    /** How many keys the cookie keeps, the latest. */
    public const int KEEP = 20;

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
                // A page opened before the secret changed names its draft by the key of that time.
                foreach ([$draft->key, ...$draft->previousKeys] as $key) {
                    $done[] = $key->value;
                    $this->discardSent($draft->user, $key, $request->cookies->all()[self::SENT.$key->value] ?? null);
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

    private function discardSent(?string $user, DraftKey $key, mixed $sent): void
    {
        if (null === $user || !\is_string($sent) || 1 !== preg_match('/^(?<revision>0|[1-9]\d{0,9})(?:\.(?<save>[A-Za-z0-9_-]{16,64}))?$/D', $sent, $parts)) {
            return;
        }

        $this->drafts?->discardSent($user, $key, (int) $parts['revision'], $parts['save'] ?? null);
    }
}
