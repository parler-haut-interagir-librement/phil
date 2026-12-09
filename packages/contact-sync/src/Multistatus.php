<?php

declare(strict_types=1);

namespace Phil\ContactSync;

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
     * Each response: its path, the status it has on its own (a removed card), and the entity tag and address data of
     * its successful properties.
     *
     * @return list<array{href: string, status: ?int, etag: ?string, data: ?string}>
     */
    public function responses(): array
    {
        $responses = [];

        foreach ($this->xpath->query('/d:multistatus/d:response') as $response) {
            $href = $this->text('d:href', $response);

            if (null === $href) {
                continue;
            }

            $responses[] = [
                'href' => $href,
                'status' => $this->status($this->text('d:status', $response)),
                'etag' => $this->text('d:propstat[starts-with(substring-after(normalize-space(d:status), " "), "200")]/d:prop/d:getetag', $response),
                'data' => $this->text('d:propstat[starts-with(substring-after(normalize-space(d:status), " "), "200")]/d:prop/c:address-data', $response, trim: false),
            ];
        }

        return $responses;
    }

    private function text(string $expression, ?Node $context = null, bool $trim = true): ?string
    {
        $content = $this->xpath->evaluate('string('.$expression.')', $context);
        $content = \is_string($content) ? $content : '';

        $text = $trim ? trim($content) : $content;

        return '' === $text ? null : $text;
    }

    private function status(?string $line): ?int
    {
        return null !== $line && 1 === preg_match('/^HTTP\/\d(?:\.\d)? (\d{3})\b/', $line, $match) ? (int) $match[1] : null;
    }
}
