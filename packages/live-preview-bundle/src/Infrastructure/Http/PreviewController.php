<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Infrastructure\Http;

use JsonException;
use Phil\LivePreviewBundle\Application\CheckResult;
use Phil\LivePreviewBundle\Application\Exception\InvalidPreview;
use Phil\LivePreviewBundle\Application\Exception\PreviewNotFound;
use Phil\LivePreviewBundle\Application\Exception\PreviewTooLarge;
use Phil\LivePreviewBundle\Application\Previews;
use Phil\SafeHttp\Exception\RequestBodyTooLarge;
use Phil\SafeHttp\RequestBody;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Takes `{"fields": [[name, value], …]}`, the input of the form, and answers `{"html", "checks"}`, `checks` being null
 * when none ran. Only the panel is answered, `403` otherwise: another site cannot send its header. A preview that does
 * not exist or is not allowed is `404`, an input that is not one `400`, and too much of it, or too long a page, `413`.
 * No answer is cached.
 */
final readonly class PreviewController
{
    public const string HEADER = 'X-Phil-Live-Preview';

    public function __construct(
        private Previews $previews,
        private int $maxBytes,
        private int $maxFields,
    ) {
    }

    public function __invoke(Request $request, string $target, string $mode, ?string $id = null): Response
    {
        if (!$this->isTrusted($request)) {
            return $this->error('This request is not allowed.', Response::HTTP_FORBIDDEN);
        }

        try {
            $result = $this->previews->render($target, $mode, $id, $this->fields($request), $request->getLocale());

            return $this->answer([
                'html' => $result->page->html,
                'checks' => null === $result->checks ? null : array_map(static fn (CheckResult $check): array => $check->toArray(), $result->checks),
            ], Response::HTTP_OK);
        } catch (PreviewNotFound $notFound) {
            return $this->error($notFound->getMessage(), Response::HTTP_NOT_FOUND);
        } catch (PreviewTooLarge $tooLarge) {
            return $this->error($tooLarge->getMessage(), Response::HTTP_REQUEST_ENTITY_TOO_LARGE);
        } catch (InvalidPreview $invalid) {
            return $this->error($invalid->getMessage(), Response::HTTP_BAD_REQUEST);
        }
    }

    private function isTrusted(Request $request): bool
    {
        return '1' === $request->headers->get(self::HEADER)
            && \in_array($request->headers->get('Sec-Fetch-Site', 'same-origin'), ['same-origin', 'none'], true);
    }

    /**
     * @return array<array-key, mixed>
     */
    private function fields(Request $request): array
    {
        try {
            $json = json_decode(RequestBody::read($request, $this->maxBytes), true, 4, \JSON_THROW_ON_ERROR);
        } catch (RequestBodyTooLarge) {
            throw PreviewTooLarge::input($this->maxBytes);
        } catch (JsonException) {
            throw InvalidPreview::because('The body is a JSON object.');
        }

        return FieldTree::fromPairs(\is_array($json) ? $json['fields'] ?? null : null, $this->maxFields);
    }

    private function error(string $message, int $status): JsonResponse
    {
        return $this->answer(['error' => $message], $status);
    }

    /**
     * @param array<string, mixed> $body
     */
    private function answer(array $body, int $status): JsonResponse
    {
        $response = new JsonResponse(null, $status, [
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
        // A template can hold a byte that is not UTF-8: it is replaced rather than losing the whole preview.
        $response->setEncodingOptions($response->getEncodingOptions() | \JSON_INVALID_UTF8_SUBSTITUTE);

        return $response->setData($body);
    }
}
