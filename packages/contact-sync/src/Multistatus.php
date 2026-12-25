<?php

declare(strict_types=1);

namespace Phil\ContactSync;

use Dom\DocumentType;
use Dom\Element;
use Dom\Node;
use Dom\XMLDocument;
use Dom\XPath;
use DOMException;
use UnexpectedValueException;
use ValueError;

/**
 * A WebDAV answer of the server, read safely: refused before it is parsed when it declares a DTD, so that no entity is
 * ever defined, expanded or fetched, and parsed without network access. The size is bounded by the client, which
 * reads the body.
 *
 * @internal the client's reading of the server's answers
 */
final readonly class Multistatus
{
    public const string DAV = 'DAV:';

    public const string CARDDAV = 'urn:ietf:params:xml:ns:carddav';

    private function __construct(
        private XPath $xpath,
    ) {
    }

    /**
     * @throws UnexpectedValueException when the document is not XML, declares a DTD, or its root is not that element of DAV:
     */
    public static function read(string $xml, string $root = 'multistatus'): self
    {
        if (1 === preg_match('/<!DOCTYPE|<!ENTITY/i', $xml)) {
            throw new UnexpectedValueException('the answer declares a DTD.');
        }

        $errors = libxml_use_internal_errors(true);

        try {
            $document = XMLDocument::createFromString($xml, \LIBXML_NONET);
        } catch (DOMException|ValueError) {
            throw new UnexpectedValueException('the answer is not well-formed XML.');
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($errors);
        }

        // Checked again on the tree: a document in UTF-16 or UTF-32 hides its declaration from the search above.
        if ($document->doctype instanceof DocumentType) {
            throw new UnexpectedValueException('the answer declares a DTD.');
        }

        $element = $document->documentElement;

        if (!$element instanceof Element || self::DAV !== $element->namespaceURI || $root !== $element->localName) {
            throw new UnexpectedValueException(\sprintf('the answer is not a DAV:%s document.', $root));
        }

        $xpath = new XPath($document);
        $xpath->registerNamespace('d', self::DAV);
        $xpath->registerNamespace('c', self::CARDDAV);

        return new self($xpath);
    }

    /**
     * Whether the document names that element of DAV: as a child of its root, `valid-sync-token` for instance.
     */
    public function has(string $element): bool
    {
        return 0 < $this->xpath->query('/*/d:'.$element)->length;
    }

    /**
     * The token the root holds, if any.
     */
    public function syncToken(): ?string
    {
        return $this->text('/d:multistatus/d:sync-token');
    }

    /**
     * Each path the answer speaks of, with its response's own status, and what its successful properties hold. A
     * response names several paths under one status when the server groups them (RFC 4918, section 14.24).
     *
     * - `status` is null without one, and 0 when it cannot be read;
     * - `failure` is the first status, of the response or of the properties asked for, that neither succeeds nor says
     *   the card is gone: what the answer does not say of the card is then unknown;
     * - `gone` says the server has no such card, or no card at that path.
     *
     * @return list<array{href: string, status: ?int, failure: ?int, gone: bool, etag: ?string, data: ?string}>
     */
    public function responses(): array
    {
        $responses = [];

        foreach ($this->xpath->query('/d:multistatus/d:response') as $response) {
            $line = $this->text('d:status', $response);
            $status = null === $line ? null : $this->status($line);
            $failure = null === $status || self::isSuccess($status) || $this->isGone($status) ? null : $status;
            $gone = null !== $status && $this->isGone($status);
            $etag = null;
            $data = null;

            // Any other property is left aside: SabreDAV answers 418 for an empty list of properties.
            foreach ($this->xpath->query('d:propstat[d:prop/d:getetag or d:prop/c:address-data]', $response) as $properties) {
                $of = $this->status($this->text('d:status', $properties) ?? '');

                if (self::isSuccess($of)) {
                    $etag ??= $this->text('d:prop/d:getetag', $properties);
                    $data ??= $this->text('d:prop/c:address-data', $properties, trim: false);
                } elseif (!$this->isGone($of)) {
                    $failure ??= $of;
                } elseif (0 < $this->xpath->query('d:prop/c:address-data', $properties)->length) {
                    $gone = true;
                }
            }

            foreach ($this->xpath->query('d:href', $response) as $path) {
                $href = trim((string) $path->textContent);

                if ('' !== $href) {
                    $responses[] = ['href' => $href, 'status' => $status, 'failure' => $failure, 'gone' => $gone, 'etag' => $etag, 'data' => $data];
                }
            }
        }

        return $responses;
    }

    public static function isSuccess(int $status): bool
    {
        return $status >= 200 && $status < 300;
    }

    private function isGone(int $status): bool
    {
        return 404 === $status || 410 === $status;
    }

    private function text(string $expression, ?Node $context = null, bool $trim = true): ?string
    {
        $content = $this->xpath->evaluate('string('.$expression.')', $context);
        $content = \is_string($content) ? $content : '';

        $text = $trim ? trim($content) : $content;

        return '' === $text ? null : $text;
    }

    /**
     * The code of a status line, 0 when it cannot be read.
     */
    private function status(string $line): int
    {
        return 1 === preg_match('/^HTTP\/\d(?:\.\d)?\s+(\d{3})\b/', $line, $match) ? (int) $match[1] : 0;
    }
}
