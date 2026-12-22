<?php

declare(strict_types=1);

namespace Phil\ApiContract\OpenApi\Rule;

use Override;
use Phil\ApiContract\Contract\OpenApiRule;
use Phil\ApiContract\OpenApi\Finding;
use Phil\ApiContract\OpenApi\OpenApiDocument;
use Phil\ApiContract\OpenApi\RuleLevel;
use Phil\ApiContract\OpenApi\Severity;

/**
 * The document has a `paths` object whose every key is a path starting with `/`, holding a path item; an OpenAPI 3.1
 * or 3.2 document may declare `webhooks` instead, each holding a path item.
 *
 * A REST API is its paths: a document without them describes no endpoint, and a key that does not start with `/` is
 * no path template. OpenAPI 3.1 made `paths` optional so that a document may describe only the requests an API sends,
 * its webhooks; OpenAPI 3.0 knows no webhooks and requires `paths`.
 */
final readonly class Paths implements OpenApiRule
{
    public const string ID = 'paths';

    #[Override]
    public function id(): string
    {
        return self::ID;
    }

    #[Override]
    public function level(): RuleLevel
    {
        return RuleLevel::Minimal;
    }

    #[Override]
    public function severity(): Severity
    {
        return Severity::Error;
    }

    #[Override]
    public function description(): string
    {
        return 'The document has a `paths` object whose every key is a path starting with `/`, holding a path item, or, from OpenAPI 3.1, `webhooks` instead.';
    }

    #[Override]
    public function check(OpenApiDocument $document): iterable
    {
        $paths = $document->data['paths'] ?? null;
        $webhooks = $document->data['webhooks'] ?? null;
        $webhooksAllowed = \is_string($document->data['openapi'] ?? null) && 1 === preg_match('/^3\.[12]\./', $document->data['openapi']);

        if ($webhooksAllowed && null !== $webhooks) {
            yield from $this->checkWebhooks($webhooks);
        }

        if (null === $paths && $webhooksAllowed && $this->isMap($webhooks) && [] !== $webhooks) {
            return;
        }

        if (!$this->isMap($paths)) {
            yield Finding::of($this, '/paths', 'The document has no paths object.');

            return;
        }

        foreach ($paths as $path => $item) {
            $pointer = OpenApiDocument::pointer('paths', $path);

            if (!str_starts_with((string) $path, '/')) {
                yield Finding::of($this, $pointer, \sprintf('The path "%s" does not start with "/".', $path));
            } elseif (!\is_array($item)) {
                yield Finding::of($this, $pointer, \sprintf('The path "%s" holds no path item object.', $path));
            }
        }
    }

    /**
     * @return iterable<Finding>
     */
    private function checkWebhooks(mixed $webhooks): iterable
    {
        if (!$this->isMap($webhooks)) {
            yield Finding::of($this, '/webhooks', 'The webhooks are not an object.');

            return;
        }

        foreach ($webhooks as $name => $item) {
            if (!\is_array($item)) {
                yield Finding::of($this, OpenApiDocument::pointer('webhooks', $name), \sprintf('The webhook "%s" holds no path item object.', $name));
            }
        }
    }

    /**
     * @phpstan-assert-if-true array<array-key, mixed> $value
     */
    private function isMap(mixed $value): bool
    {
        return \is_array($value) && ([] === $value || !array_is_list($value));
    }
}
