<?php

declare(strict_types=1);

namespace Phil\Competencies\Import;

use JsonException;
use Phil\Competencies\Association;
use Phil\Competencies\AssociationType;
use Phil\Competencies\Competency;
use Phil\Competencies\Exception\InvalidFramework;
use Phil\Competencies\Exception\InvalidImport;
use Phil\Competencies\Framework;
use Phil\Competencies\Origin;
use Phil\Competencies\Scale;
use Phil\Url\Exception\InvalidUrl;
use Phil\Url\Url;

/**
 * Reads a framework from a CASE package of 1EdTech, the JSON a CASE server gives for `CFPackages`: the `CFDocument`
 * becomes the framework, each `CFItem` a competency, the `isChildOf` associations the tree — a parent that is the
 * document makes a root —, siblings in the order of their `sequenceNumber`, then of the package. The associations
 * `isRelatedTo`, `precedes`, `isPeerOf`, `isPartOf`, `exactMatchOf` and `replacedBy` between two items of the package
 * are kept. A competency is named by the item's `abbreviatedStatement` when it has one, its `fullStatement` then
 * becoming the description.
 *
 * What the model does not hold is set aside and counted, never guessed: another association type, an association to a
 * node outside the package, a second parent, a URL that is not an absolute web address. A package that is not JSON,
 * larger than its bound — 32 MiB by default —, deeper than 32 levels, without its document or with an item that breaks
 * a rule of the model is refused whole, with the JSON Pointer of the member at fault.
 *
 * The reader keeps nothing between two calls.
 */
final readonly class CaseFrameworkReader
{
    public const int MAX_BYTES = 32 * 1024 * 1024;

    public const int MAX_ASSOCIATIONS = 200_000;

    private const int JSON_DEPTH = 32;

    public function __construct(
        private int $maxBytes = self::MAX_BYTES,
    ) {
    }

    /**
     * @throws InvalidImport when the package is refused
     */
    public function read(string $json, Scale $scale): ImportResult
    {
        $package = $this->decode($json);
        $skipped = [];
        $document = $this->object($package['CFDocument'] ?? null, '/CFDocument');
        $documentId = $this->string($document, 'identifier', '/CFDocument', true);
        [$read, $known] = $this->items($this->list($package['CFItems'] ?? [], '/CFItems'), $skipped);
        [$parents, $order, $links] = $this->associations($this->list($package['CFAssociations'] ?? [], '/CFAssociations'), $known, $documentId, $skipped);

        usort($read, static fn (array $a, array $b): int => [$order[$a['id']] ?? \PHP_INT_MAX, $known[$a['id']]] <=> [$order[$b['id']] ?? \PHP_INT_MAX, $known[$b['id']]]);

        try {
            $competencies = array_map(static fn (array $item): Competency => new Competency($item['id'], $item['name'], $parents[$item['id']] ?? null, $item['code'], $item['description'], $item['uri']), $read);

            $framework = new Framework(
                $documentId,
                $this->string($document, 'title', '/CFDocument', true),
                $scale,
                $competencies,
                $links,
                $this->string($document, 'version', '/CFDocument', false),
                $this->url($this->string($document, 'uri', '/CFDocument', false), $skipped),
                Origin::Case,
            );
        } catch (InvalidFramework $invalidFramework) {
            throw InvalidImport::because(rtrim($invalidFramework->getMessage(), '.'), $invalidFramework);
        }

        ksort($skipped);

        return new ImportResult($framework, $skipped);
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(string $json): array
    {
        if (\strlen($json) > $this->maxBytes) {
            throw InvalidImport::because(\sprintf('the package holds %d bytes; at most %d are read', \strlen($json), $this->maxBytes));
        }

        try {
            $package = json_decode($json, true, self::JSON_DEPTH, \JSON_THROW_ON_ERROR | \JSON_BIGINT_AS_STRING);
        } catch (JsonException $jsonException) {
            throw InvalidImport::because('the package is not valid JSON: '.$jsonException->getMessage(), $jsonException);
        }

        if (\is_array($package) && !isset($package['CFDocument']) && \is_array($package['CFPackage'] ?? null)) {
            $package = $package['CFPackage'];
        }

        if (!\is_array($package) || array_is_list($package)) {
            throw InvalidImport::at('', 'a CASE package is a JSON object');
        }

        /** @var array<string, mixed> $package */
        return $package;
    }

    /**
     * @param list<mixed>        $items
     * @param array<string, int> $skipped
     *
     * @return array{list<array{id: string, name: string, code: string, description: string, uri: ?Url}>, array<string, int>}
     *                                                                                                                        the items read, and the position of each by its identifier
     */
    private function items(array $items, array &$skipped): array
    {
        if (\count($items) > Framework::MAX_COMPETENCIES) {
            throw InvalidImport::at('/CFItems', \sprintf('a framework holds at most %d competencies', Framework::MAX_COMPETENCIES));
        }

        $read = [];
        $known = [];

        foreach ($items as $index => $item) {
            $item = $this->item($this->object($item, '/CFItems/'.$index), '/CFItems/'.$index, $skipped);

            if (isset($known[$item['id']])) {
                throw InvalidImport::at('/CFItems/'.$index.'/identifier', 'the package holds this item twice');
            }

            $known[$item['id']] = $index;
            $read[] = $item;
        }

        return [$read, $known];
    }

    /**
     * @param list<mixed>        $associations
     * @param array<string, int> $known
     * @param array<string, int> $skipped
     *
     * @return array{array<string, ?string>, array<string, ?int>, list<Association>} the parent of each item, its sequence
     *                                                                               number, and the other associations kept
     */
    private function associations(array $associations, array $known, string $documentId, array &$skipped): array
    {
        if (\count($associations) > self::MAX_ASSOCIATIONS) {
            throw InvalidImport::at('/CFAssociations', \sprintf('a package holds at most %d associations', self::MAX_ASSOCIATIONS));
        }

        $parents = [];
        $order = [];
        $links = [];

        foreach ($associations as $index => $association) {
            $pointer = '/CFAssociations/'.$index;
            $association = $this->object($association, $pointer);
            $type = $this->string($association, 'associationType', $pointer, true);
            $origin = $this->node($association, 'originNodeURI', $pointer);
            $destination = $this->node($association, 'destinationNodeURI', $pointer);
            $inside = isset($known[$origin]) && $origin !== $destination;

            if ('isChildOf' === $type) {
                if (!$inside || (!isset($known[$destination]) && $destination !== $documentId)) {
                    $this->skip($skipped, 'isChildOf association outside the items of the package');
                } elseif (\array_key_exists($origin, $parents)) {
                    $this->skip($skipped, 'second parent of an item');
                } else {
                    $parents[$origin] = $destination === $documentId ? null : $destination;
                    $order[$origin] = $this->sequence($association, $pointer);
                }

                continue;
            }

            $kept = AssociationType::tryFrom($type);

            if (!$kept instanceof AssociationType) {
                $this->skip($skipped, \sprintf('association type "%s"', mb_substr($type, 0, 64)));
            } elseif (!$inside || !isset($known[$destination])) {
                $this->skip($skipped, 'association outside the items of the package');
            } else {
                $link = new Association($origin, $kept, $destination);
                $links[$link->key()] = $link;
            }
        }

        return [$parents, $order, array_values($links)];
    }

    /**
     * @param array<string, mixed> $item
     * @param array<string, int>   $skipped
     *
     * @return array{id: string, name: string, code: string, description: string, uri: ?Url}
     */
    private function item(array $item, string $pointer, array &$skipped): array
    {
        $full = $this->string($item, 'fullStatement', $pointer, true);
        $abbreviated = trim($this->string($item, 'abbreviatedStatement', $pointer, false));

        return [
            'id' => $this->string($item, 'identifier', $pointer, true),
            'name' => '' === $abbreviated ? $full : $abbreviated,
            'code' => trim($this->string($item, 'humanCodingScheme', $pointer, false)),
            'description' => '' === $abbreviated ? '' : $full,
            'uri' => $this->url($this->string($item, 'uri', $pointer, false), $skipped),
        ];
    }

    /**
     * @param array<string, int> $skipped
     */
    private function url(string $text, array &$skipped): ?Url
    {
        if ('' === trim($text)) {
            return null;
        }

        try {
            return Url::fromString($text);
        } catch (InvalidUrl) {
            $this->skip($skipped, 'uri that is not an absolute web address');

            return null;
        }
    }

    /**
     * @param array<string, mixed> $association
     */
    private function node(array $association, string $key, string $pointer): string
    {
        return $this->string($this->object($association[$key] ?? null, $pointer.'/'.$key), 'identifier', $pointer.'/'.$key, true);
    }

    /**
     * @param array<string, mixed> $association
     */
    private function sequence(array $association, string $pointer): ?int
    {
        $sequence = $association['sequenceNumber'] ?? null;

        if (null !== $sequence && !\is_int($sequence)) {
            throw InvalidImport::at($pointer.'/sequenceNumber', 'a sequence number is an integer');
        }

        return $sequence;
    }

    /**
     * @param array<string, int> $skipped
     */
    private function skip(array &$skipped, string $reason): void
    {
        $skipped[$reason] = ($skipped[$reason] ?? 0) + 1;
    }

    /**
     * @return array<string, mixed>
     */
    private function object(mixed $value, string $pointer): array
    {
        if (!\is_array($value) || ([] !== $value && array_is_list($value))) {
            throw InvalidImport::at($pointer, 'a JSON object is expected');
        }

        /** @var array<string, mixed> $value */
        return $value;
    }

    /**
     * @return list<mixed>
     */
    private function list(mixed $value, string $pointer): array
    {
        if (!\is_array($value) || !array_is_list($value)) {
            throw InvalidImport::at($pointer, 'a JSON array is expected');
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $object
     */
    private function string(array $object, string $key, string $pointer, bool $required): string
    {
        $value = $object[$key] ?? null;

        if (null === $value && !$required) {
            return '';
        }

        if (!\is_string($value) || ($required && '' === trim($value))) {
            throw InvalidImport::at($pointer.'/'.$key, $required ? 'a non-empty string is required' : 'a string is expected');
        }

        return $value;
    }
}
