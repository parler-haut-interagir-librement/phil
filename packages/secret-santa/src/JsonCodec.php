<?php

declare(strict_types=1);

namespace Phil\SecretSanta;

use Closure;
use JsonException;
use Phil\SecretSanta\Exception\InvalidEncoding;
use Phil\SecretSanta\Exception\InvalidInput;

/**
 * Draws and rules as versioned JSON, for a column, a cache or an export, every field checked on the way back.
 *
 * A draw is `{"v":1,"pairs":[["giver","receiver"],…]}`; rules are
 * `{"v":1,"forbidden":[["giver","receiver"],…],"apart":[["member","member",…],…]}`. Decoding refuses what it does not
 * know — another version, a missing or unknown field, a pair that is not two identifiers, a draw that is not one gift
 * per participant, more rules than allowed — with InvalidEncoding, and reads at most `maxBytes` bytes.
 *
 * A stored draw says who gives to whom: keep it where only the people allowed to see it can read it.
 */
final readonly class JsonCodec
{
    public const int VERSION = 1;

    public const int MAX_BYTES = 1_048_576;

    private const int FLAGS = \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE;

    public function __construct(
        private int $maxBytes = self::MAX_BYTES,
    ) {
        if ($maxBytes < 256 || $maxBytes > 16_777_216) {
            throw InvalidInput::because('A codec reads from 256 to 16,777,216 bytes.');
        }
    }

    public function encodeDraw(Draw $draw): string
    {
        $pairs = [];

        foreach ($draw->pairs() as $pair) {
            $pairs[] = [$pair->giver, $pair->receiver];
        }

        return json_encode(['v' => self::VERSION, 'pairs' => $pairs], self::FLAGS);
    }

    public function decodeDraw(string $json): Draw
    {
        $data = $this->decode($json, ['v', 'pairs'], 'draw');
        $pairs = $this->pairs($data, 'pairs');

        return $this->build(static fn (): Draw => Draw::fromPairs($pairs));
    }

    public function encodeConstraints(Constraints $constraints): string
    {
        $forbidden = [];

        foreach ($constraints->forbiddenPairs() as $pair) {
            $forbidden[] = [$pair->giver, $pair->receiver];
        }

        return json_encode(['v' => self::VERSION, 'forbidden' => $forbidden, 'apart' => $constraints->groups()], self::FLAGS);
    }

    public function decodeConstraints(string $json): Constraints
    {
        $data = $this->decode($json, ['v', 'forbidden', 'apart'], 'set of rules');
        $forbidden = $this->pairs($data, 'forbidden');
        $groups = [];

        foreach ($this->list($data['apart'], 'apart') as $group) {
            $groups[] = $this->strings($group, 'apart');
        }

        return $this->build(static fn (): Constraints => Constraints::none()->forbidAll($forbidden)->keepApartAll($groups));
    }

    /**
     * @param list<string> $fields
     *
     * @return array<mixed>
     */
    private function decode(string $json, array $fields, string $kind): array
    {
        if (\strlen($json) > $this->maxBytes) {
            throw InvalidEncoding::because(\sprintf('The codec reads at most %d bytes.', $this->maxBytes));
        }

        try {
            $data = json_decode($json, true, 4, \JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw InvalidEncoding::because(\sprintf('The value is not the JSON of a %s.', $kind), $jsonException);
        }

        if (!\is_array($data)) {
            throw InvalidEncoding::because(\sprintf('The value is not the JSON of a %s.', $kind));
        }

        $keys = array_keys($data);
        sort($keys);
        sort($fields);

        if ($keys !== $fields) {
            throw InvalidEncoding::because(\sprintf('A %s holds exactly the fields %s.', $kind, implode(', ', $fields)));
        }

        if (self::VERSION !== $data['v']) {
            throw InvalidEncoding::because(\sprintf('The %s is of another version.', $kind));
        }

        return $data;
    }

    /**
     * @param array<mixed> $data
     *
     * @return list<Pair>
     */
    private function pairs(array $data, string $field): array
    {
        $pairs = [];

        foreach ($this->list($data[$field], $field) as $pair) {
            $pair = $this->strings($pair, $field);

            if (2 !== \count($pair)) {
                throw InvalidEncoding::because(\sprintf('Each entry of "%s" is a giver and a receiver.', $field));
            }

            $pairs[] = new Pair($pair[0], $pair[1]);
        }

        return $pairs;
    }

    /**
     * @return list<mixed>
     */
    private function list(mixed $value, string $field): array
    {
        if (!\is_array($value) || !array_is_list($value)) {
            throw InvalidEncoding::because(\sprintf('The field "%s" is a list.', $field));
        }

        return $value;
    }

    /**
     * @return list<string>
     */
    private function strings(mixed $value, string $field): array
    {
        $strings = [];

        foreach ($this->list($value, $field) as $item) {
            if (!\is_string($item)) {
                throw InvalidEncoding::because(\sprintf('The field "%s" holds lists of identifiers.', $field));
            }

            $strings[] = $item;
        }

        return $strings;
    }

    /**
     * @template T
     *
     * @param Closure(): T $build
     *
     * @return T
     */
    private function build(Closure $build): mixed
    {
        try {
            return $build();
        } catch (InvalidInput $invalidInput) {
            throw InvalidEncoding::because($invalidInput->getMessage(), $invalidInput);
        }
    }
}
