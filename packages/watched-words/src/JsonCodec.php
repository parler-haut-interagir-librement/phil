<?php

declare(strict_types=1);

namespace Phil\WatchedWords;

use JsonException;
use Phil\WatchedWords\Exception\InvalidEncoding;
use Phil\WatchedWords\Exception\InvalidInput;

/**
 * Watch lists as versioned JSON, for a settings column, a file or an export between sites.
 *
 * Decoding checks every field and refuses unknown ones, within a size limit; an entry it gives is checked as when it
 * was built. Encoding writes every field, defaults included, so that a stored list reads the same after an upgrade.
 */
final readonly class JsonCodec
{
    public const int VERSION = 1;

    public const int DEFAULT_MAX_BYTES = 4_000_000;

    /**
     * @param int $maxBytes the largest JSON read, from 64 bytes to 64 MB
     */
    public function __construct(
        private int $maxBytes = self::DEFAULT_MAX_BYTES,
    ) {
        if ($maxBytes < 64 || $maxBytes > 64_000_000) {
            throw InvalidInput::because('The codec reads from 64 bytes to 64,000,000 bytes.');
        }
    }

    public function encode(WatchList $list): string
    {
        return json_encode([
            'v' => self::VERSION,
            'evasion' => [
                'leetspeak' => $list->evasion->leetspeak,
                'repeats' => $list->evasion->repeats,
                'lookalikes' => $list->evasion->lookalikes,
                // Written only when it is on: a list that does not use it stays readable by the versions before it.
                ...($list->evasion->spacedLetters ? ['spacedLetters' => true] : []),
            ],
            'allowed' => $list->allowed,
            'entries' => array_map(static fn (WatchedWord $entry): array => [
                'id' => $entry->id,
                'pattern' => $entry->pattern,
                'kind' => $entry->kind->value,
                'action' => $entry->action->value,
                'argument' => $entry->argument,
                'caseSensitive' => $entry->caseSensitive,
            ], $list->entries),
        ], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
    }

    /**
     * @throws InvalidEncoding when the JSON is not a watch list of this version
     */
    public function decode(string $json): WatchList
    {
        if (\strlen($json) > $this->maxBytes) {
            throw InvalidEncoding::because(\sprintf('The codec reads at most %d bytes.', $this->maxBytes));
        }

        try {
            $data = json_decode($json, true, 6, \JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw InvalidEncoding::because('The watch list is not JSON: '.$jsonException->getMessage(), $jsonException);
        }

        $data = $this->object($data, ['v', 'evasion', 'allowed', 'entries'], 'The watch list');

        if (self::VERSION !== $data['v']) {
            throw InvalidEncoding::because(\sprintf('The codec reads version %d of a watch list.', self::VERSION));
        }

        $evasion = $data['evasion'];

        if (\is_array($evasion)) {
            $evasion += ['spacedLetters' => false];
        }

        $evasion = $this->object($evasion, ['leetspeak', 'repeats', 'lookalikes', 'spacedLetters'], 'The evasion settings');

        try {
            return new WatchList(
                array_map($this->entry(...), $this->list($data['entries'], 'entries')),
                array_map(static fn (mixed $pattern): string => self::string($pattern, 'An allowed word'), $this->list($data['allowed'], 'allowed')),
                new Evasion(
                    $this->bool($evasion['leetspeak'], 'leetspeak'),
                    $this->bool($evasion['repeats'], 'repeats'),
                    $this->bool($evasion['lookalikes'], 'lookalikes'),
                    $this->bool($evasion['spacedLetters'], 'spacedLetters'),
                ),
            );
        } catch (InvalidInput $invalidInput) {
            throw InvalidEncoding::because('The watch list holds an invalid value: '.$invalidInput->getMessage(), $invalidInput);
        }
    }

    private function entry(mixed $data): WatchedWord
    {
        $entry = $this->object($data, ['id', 'pattern', 'kind', 'action', 'argument', 'caseSensitive'], 'An entry');
        $kind = PatternKind::tryFrom(self::string($entry['kind'], 'kind'));
        $action = Action::tryFrom(self::string($entry['action'], 'action'));

        if (null === $kind || null === $action) {
            throw InvalidEncoding::because('An entry holds an unknown kind or action.');
        }

        return new WatchedWord(
            self::string($entry['id'], 'id'),
            self::string($entry['pattern'], 'pattern'),
            $action,
            null === $entry['argument'] ? null : self::string($entry['argument'], 'argument'),
            $kind,
            $this->bool($entry['caseSensitive'], 'caseSensitive'),
        );
    }

    /**
     * @param list<string> $fields
     *
     * @return array<string, mixed>
     */
    private function object(mixed $data, array $fields, string $what): array
    {
        if (!\is_array($data) || array_is_list($data)) {
            throw InvalidEncoding::because($what.' is a JSON object.');
        }

        $keys = array_keys($data);
        sort($keys);
        $expected = $fields;
        sort($expected);

        if ($keys !== $expected) {
            throw InvalidEncoding::because(\sprintf('%s holds exactly the fields %s.', $what, implode(', ', $fields)));
        }

        /** @var array<string, mixed> $data */
        return $data;
    }

    /**
     * @return list<mixed>
     */
    private function list(mixed $data, string $field): array
    {
        if (!\is_array($data) || !array_is_list($data)) {
            throw InvalidEncoding::because(\sprintf('The field "%s" is a JSON array.', $field));
        }

        return $data;
    }

    private static function string(mixed $data, string $field): string
    {
        if (!\is_string($data)) {
            throw InvalidEncoding::because(\sprintf('The field "%s" is a string.', $field));
        }

        return $data;
    }

    private function bool(mixed $data, string $field): bool
    {
        if (!\is_bool($data)) {
            throw InvalidEncoding::because(\sprintf('The field "%s" is true or false.', $field));
        }

        return $data;
    }
}
