<?php

declare(strict_types=1);

namespace Phil\FormsAutosaveBundle\Infrastructure\Http;

use DateTimeInterface;
use JsonException;
use Phil\ApiContract\Problem\ProblemDetails;
use Phil\ApiContractBundle\Infrastructure\Http\ProblemDetailsResponse;
use Phil\FormsAutosaveBundle\Application\Contract\DraftOwner;
use Phil\FormsAutosaveBundle\Application\DraftCopy;
use Phil\FormsAutosaveBundle\Application\Drafts;
use Phil\FormsAutosaveBundle\Application\Exception\DraftTooLarge;
use Phil\FormsAutosaveBundle\Application\Exception\RevisionConflict;
use Phil\FormsAutosaveBundle\Domain\Exception\InvalidDraft;
use Phil\FormsAutosaveBundle\Domain\ValueObject\DraftContent;
use Phil\FormsAutosaveBundle\Domain\ValueObject\DraftKey;
use Phil\SafeHttp\Exception\RequestBodyTooLarge;
use Phil\SafeHttp\RequestBody;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The endpoints of the server's drafts, one path per key: `GET` answers `{"revision", "savedAt", "version", "fields"}`
 * or `204` when none is kept; `PUT` takes `{"revision", "version", "fields"}`, the revision the browser read or null,
 * and answers `{"revision"}`, or `409` with the revision kept when another was saved meanwhile; `DELETE` answers `204`.
 * Each answers only a request of the controller, from a signed-in user — `403` otherwise —, and never caches. The body
 * of a `PUT` is read to twice the largest draft and no further: a longer one is `413`, unread when its `Content-Length`
 * says so. Each error is a problem of RFC 9457, its words fixed; that of a `409` holds the `revision` kept.
 */
final readonly class DraftController
{
    /** The start of the `type` of every error. */
    public const string PROBLEM = 'urn:phil:problem:draft:';

    public function __construct(
        private Drafts $drafts,
        private DraftRequest $requests,
        private DraftOwner $owner,
        private int $maxBytes = Drafts::MAX_BYTES,
    ) {
    }

    public function read(Request $request, string $key): Response
    {
        return $this->handle($request, $key, function (string $user, DraftKey $draft): Response {
            $copy = $this->drafts->read($user, $draft);

            return $copy instanceof DraftCopy ? new JsonResponse([
                'revision' => $copy->revision,
                'savedAt' => $copy->savedAt->format(DateTimeInterface::ATOM),
                'version' => $copy->content->version,
                'fields' => (object) $copy->content->fields,
            ]) : new Response(null, Response::HTTP_NO_CONTENT);
        });
    }

    public function save(Request $request, string $key): Response
    {
        return $this->handle($request, $key, function (string $user, DraftKey $draft) use ($request): Response {
            // The JSON of a draft can escape its fields: twice the bound leaves room for it, never more.
            try {
                $body = RequestBody::read($request, 2 * $this->maxBytes);
            } catch (RequestBodyTooLarge) {
                throw DraftTooLarge::above($this->maxBytes);
            }

            try {
                $json = json_decode($body, true, 4, \JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw InvalidDraft::because('The body is a JSON object.');
            }

            if (!\is_array($json)) {
                throw InvalidDraft::because('The body is a JSON object.');
            }

            $revision = $json['revision'] ?? null;

            if (null !== $revision && !\is_int($revision)) {
                throw InvalidDraft::because('The revision read is a number or null.');
            }

            $saved = $this->drafts->save($user, $draft, $revision, DraftContent::of($json['version'] ?? null, $json['fields'] ?? null));

            return new JsonResponse(['revision' => $saved]);
        });
    }

    public function discard(Request $request, string $key): Response
    {
        return $this->handle($request, $key, function (string $user, DraftKey $draft): Response {
            $this->drafts->discard($user, $draft);

            return new Response(null, Response::HTTP_NO_CONTENT);
        });
    }

    /**
     * @param callable(string, DraftKey): Response $answer
     */
    private function handle(Request $request, string $key, callable $answer): Response
    {
        $user = $this->owner->current();

        if (null === $user || !$this->requests->isTrusted($request)) {
            return $this->private($this->problem(Response::HTTP_FORBIDDEN, 'forbidden', 'Request not allowed', 'Drafts are kept for a signed-in user, from a form of this site.'));
        }

        try {
            return $this->private($answer($user, DraftKey::of($key)));
        } catch (RevisionConflict $conflict) {
            return $this->private($this->problem(Response::HTTP_CONFLICT, 'conflict', 'Draft saved elsewhere', 'Another revision of the draft was saved meanwhile.', ['revision' => $conflict->current]));
        } catch (DraftTooLarge) {
            return $this->private($this->problem(Response::HTTP_REQUEST_ENTITY_TOO_LARGE, 'too-large', 'Draft too large', 'The draft is larger than the server keeps.'));
        } catch (InvalidDraft) {
            return $this->private($this->problem(Response::HTTP_BAD_REQUEST, 'invalid', 'Invalid draft', 'The key or the body is not one of a draft.'));
        }
    }

    /**
     * @param array<string, int|null> $extensions
     */
    private function problem(int $status, string $type, string $title, string $detail, array $extensions = []): ProblemDetailsResponse
    {
        return new ProblemDetailsResponse(ProblemDetails::create($status, self::PROBLEM.$type, $title, $detail, extensions: $extensions));
    }

    private function private(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
