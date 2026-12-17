<?php

declare(strict_types=1);

namespace Phil\ContentTemplates\Syntax;

use JsonException;
use Phil\ContentTemplates\Exception\InvalidSyntax;
use Phil\ContentTemplates\Path;

/**
 * Reads a UJO body: the JSON of a block editor, `{"blocks": [...]}`, whose texts follow the syntax of the templates and
 * whose blocks may carry a `template` tune — `{"if": "name"}`, `{"unless": "name"}` or `{"each": "rows"}` — that keeps
 * the block on a condition or repeats it for each row, nested blocks included.
 *
 * The structure is checked as UJO checks it — an identifier unique in the document, a type, the data, the tunes —, not
 * the shape of each type: the application reads the filled document with its UJO library, which does.
 *
 * @internal
 */
final class UjoParser
{
    public const string TUNE = 'template';

    public const int MAX_JSON_DEPTH = 32;

    /** The suffix a repetition adds to an identifier: `-` and a row number of at most 3 digits. */
    private const int SUFFIX_BYTES = 4;

    private const string ID = '/^[A-Za-z0-9_-]{1,64}$/D';

    private const string TYPE = '/^[A-Za-z][A-Za-z0-9_-]{0,63}$/D';

    /** @var list<string> */
    private array $ids = [];

    private bool $repeats = false;

    private function __construct()
    {
    }

    /**
     * @throws InvalidSyntax when the body is longer than 64 KiB, is not a UJO document, repeats an identifier, holds a
     *                       `template` tune that is not one condition or repetition on a name, or a text that does not
     *                       follow the syntax
     */
    public static function parse(string $body): UjoDocument
    {
        if (\strlen($body) > Parser::MAX_BYTES) {
            throw InvalidSyntax::at(1, 'the body is longer than 64 KiB or is not UTF-8');
        }

        try {
            $json = json_decode($body, true, self::MAX_JSON_DEPTH, \JSON_THROW_ON_ERROR | \JSON_BIGINT_AS_STRING);
        } catch (JsonException $jsonException) {
            throw InvalidSyntax::at(1, 'the body is not a UJO document: '.lcfirst($jsonException->getMessage()));
        }

        if (!\is_array($json) || array_is_list($json) || [] !== array_diff(array_keys($json), ['time', 'blocks', 'version'])) {
            throw InvalidSyntax::at(1, 'the body is not a UJO document: an object of "blocks", "time" and "version"');
        }

        $blocks = $json['blocks'] ?? null;
        $version = $json['version'] ?? null;

        if (!\is_array($blocks) || !array_is_list($blocks) || (null !== $version && !\is_string($version))) {
            throw InvalidSyntax::at(1, 'the body is not a UJO document: "blocks" is a list, "version" a text');
        }

        $parser = new self();
        $parsed = [];

        foreach ($blocks as $index => $block) {
            $parsed[] = $parser->block($block, 'blocks.'.$index, 0, 0);
        }

        $parser->checkSuffixes();

        return new UjoDocument($parsed, $version);
    }

    /**
     * @param int $nesting  the conditions and repetitions around the block
     * @param int $repeated the repetitions around the block, each adding a suffix to its identifier
     */
    private function block(mixed $block, string $where, int $nesting, int $repeated): UjoBlock
    {
        if (!$this->isBlock($block)) {
            throw InvalidSyntax::at(1, \sprintf('%s is not a block of "id", "type", "data" and "tunes"', $where));
        }

        /** @var array{id: string, type: string, data: array<array-key, mixed>, tunes?: array<array-key, mixed>} $block */
        $id = $block['id'];

        if (1 !== preg_match(self::ID, $id) || 1 !== preg_match(self::TYPE, $block['type'])) {
            throw InvalidSyntax::at(1, \sprintf('%s has an identifier that is not 1 to 64 letters, digits, "_" or "-", or a type that does not start with a letter', $where));
        }

        if (\in_array($id, $this->ids, true)) {
            throw InvalidSyntax::at(1, \sprintf('the identifier "%s" names two blocks', $id));
        }

        $this->ids[] = $id;
        $tunes = $block['tunes'] ?? [];
        [$kind, $path] = $this->directive($tunes[self::TUNE] ?? null, $id);
        unset($tunes[self::TUNE]);

        if (null !== $kind) {
            if (++$nesting > Parser::MAX_DEPTH) {
                throw InvalidSyntax::at(1, \sprintf('the block "%s": conditions and repetitions nest deeper than 8', $id));
            }

            if ('each' === $kind) {
                ++$repeated;
                $this->repeats = true;
            }
        }

        if (\strlen($id) + $repeated * self::SUFFIX_BYTES > 64) {
            throw InvalidSyntax::at(1, \sprintf('the block "%s": its identifier leaves no room for the row numbers of its repetitions in 64 characters', $id));
        }

        /** @var array<string, mixed> $tunes */
        return new UjoBlock($id, $block['type'], $this->data($block['data'], $id, 'data', $nesting, $repeated), $tunes, $kind, $path);
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @return array<array-key, mixed>
     */
    private function data(array $data, string $id, string $where, int $nesting, int $repeated): array
    {
        $parsed = [];

        foreach ($data as $key => $value) {
            $at = $where.'.'.$key;

            if (\is_string($value)) {
                $parsed[$key] = new UjoText($this->text($value, $id, $at));
            } elseif ($this->isBlock($value)) {
                $block = $this->block($value, $at, $nesting, $repeated);

                if (null !== $block->kind && !array_is_list($data)) {
                    throw InvalidSyntax::at(1, \sprintf('the block "%s": only a block in a list is kept on a condition or repeated', $block->id));
                }

                $parsed[$key] = $block;
            } elseif (\is_array($value)) {
                $parsed[$key] = $this->data($value, $id, $at, $nesting, $repeated);
            } else {
                $parsed[$key] = $value;
            }
        }

        return $parsed;
    }

    /**
     * @return list<Node>
     */
    private function text(string $text, string $id, string $where): array
    {
        try {
            return Parser::parse($text);
        } catch (InvalidSyntax $invalidSyntax) {
            throw InvalidSyntax::at($invalidSyntax->bodyLine, \sprintf('the block "%s", %s: %s', $id, $where, $invalidSyntax->why));
        }
    }

    /**
     * @return array{0: ?string, 1: string} the kind and the name, or null and `''` without the tune
     */
    private function directive(mixed $tune, string $id): array
    {
        if (null === $tune) {
            return [null, ''];
        }

        $kind = \is_array($tune) && 1 === \count($tune) ? array_key_first($tune) : null;
        $path = null === $kind ? null : $tune[$kind];

        if (!\in_array($kind, ['if', 'unless', 'each'], true) || !\is_string($path) || !Path::isValid($path)) {
            throw InvalidSyntax::at(1, \sprintf('the block "%s": the "template" tune is one of {"if": name}, {"unless": name} or {"each": rows}', $id));
        }

        return [$kind, $path];
    }

    /**
     * A repeated copy is named after its block, `-` and the row number: no identifier of a body that repeats may end the
     * same way, or a copy could take it.
     */
    private function checkSuffixes(): void
    {
        foreach ($this->ids as $id) {
            if ($this->repeats && 1 === preg_match('/-\d+\z/', $id)) {
                throw InvalidSyntax::at(1, \sprintf('the identifier "%s" ends like the copy of a repeated block, "-" and a number', $id));
            }
        }
    }

    /**
     * An object of `id`, `type` and `data`, and maybe `tunes`, as UJO writes a block, nested ones included.
     */
    private function isBlock(mixed $value): bool
    {
        return \is_array($value)
            && \is_string($value['id'] ?? null)
            && \is_string($value['type'] ?? null)
            && \is_array($value['data'] ?? null)
            && \is_array($value['tunes'] ?? [])
            && [] === array_diff(array_keys($value), ['id', 'type', 'data', 'tunes']);
    }
}
