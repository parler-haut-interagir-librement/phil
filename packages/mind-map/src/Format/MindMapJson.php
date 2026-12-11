<?php

declare(strict_types=1);

namespace Phil\MindMap\Format;

use JsonException;
use Phil\MindMap\Exception\InvalidMindMap;
use Phil\MindMap\MindMap;
use Phil\MindMap\Topic;

/**
 * The JSON a mind map is stored in, the only format that keeps every id and fold:
 * `{"mind-map": 1, "root": {"id", "text", "folded", "children"}}`, `folded` written only when true and `children`
 * only when there are some. The reading is strict: a field the format does not define is refused.
 */
final class MindMapJson
{
    public const int VERSION = 1;

    private const array TOPIC_FIELDS = ['id', 'text', 'folded', 'children'];

    /**
     * @throws InvalidMindMap when the text is not JSON or not a mind map
     */
    public static function decode(string $json): MindMap
    {
        try {
            // The envelope and each level below the root nest two, and json_decode() counts what the innermost holds
            // as one more: the deepest map, with an empty list of children on its deepest topic, and no deeper.
            $data = json_decode(Input::check($json), true, 2 * MindMap::MAX_DEPTH + 2, \JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw InvalidMindMap::because(\sprintf('it is not JSON (%s)', $jsonException->getMessage()));
        }

        return self::fromArray($data);
    }

    /**
     * @throws InvalidMindMap when the data is not a mind map
     */
    public static function fromArray(mixed $data): MindMap
    {
        if (!\is_array($data)) {
            throw InvalidMindMap::because('a mind map is an object');
        }

        foreach (array_keys($data) as $key) {
            if ('mind-map' !== $key && 'root' !== $key) {
                throw InvalidMindMap::at((string) $key, 'a mind map holds only "mind-map" and "root"');
            }
        }

        if (self::VERSION !== ($data['mind-map'] ?? null)) {
            throw InvalidMindMap::at('mind-map', \sprintf('the version of the format is %d', self::VERSION));
        }

        return new MindMap(self::topic($data['root'] ?? null, 'root'));
    }

    public static function encode(MindMap $map, bool $pretty = false): string
    {
        $flags = \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE;

        return json_encode(self::toArray($map), $pretty ? $flags | \JSON_PRETTY_PRINT : $flags);
    }

    /**
     * @return array{mind-map: int, root: array<string, mixed>}
     */
    public static function toArray(MindMap $map): array
    {
        return ['mind-map' => self::VERSION, 'root' => self::topicArray($map->root)];
    }

    /**
     * @return array<string, mixed>
     */
    private static function topicArray(Topic $topic): array
    {
        $array = ['id' => $topic->id, 'text' => $topic->text];

        if ($topic->folded) {
            $array['folded'] = true;
        }

        if (!$topic->isLeaf()) {
            $array['children'] = array_map(self::topicArray(...), $topic->children);
        }

        return $array;
    }

    private static function topic(mixed $data, string $path): Topic
    {
        if (!\is_array($data)) {
            throw InvalidMindMap::at($path, 'a topic is an object with an id and a text');
        }

        foreach (array_keys($data) as $key) {
            if (!\in_array($key, self::TOPIC_FIELDS, true)) {
                throw InvalidMindMap::at($path.'.'.$key, 'a topic holds only "id", "text", "folded" and "children"');
            }
        }

        $id = $data['id'] ?? null;
        $text = $data['text'] ?? null;
        $folded = $data['folded'] ?? false;
        $children = $data['children'] ?? [];

        if (!\is_string($id)) {
            throw InvalidMindMap::at($path.'.id', 'an id is a string');
        }

        if (!\is_string($text)) {
            throw InvalidMindMap::at($path.'.text', 'a text is a string');
        }

        if (!\is_bool($folded)) {
            throw InvalidMindMap::at($path.'.folded', 'folded is true or false');
        }

        if (!\is_array($children) || !array_is_list($children)) {
            throw InvalidMindMap::at($path.'.children', 'the children are a list');
        }

        $topics = [];
        foreach ($children as $index => $child) {
            $topics[] = self::topic($child, \sprintf('%s.children[%d]', $path, $index));
        }

        try {
            return new Topic($id, $text, $topics, $folded);
        } catch (InvalidMindMap $invalidMindMap) {
            throw InvalidMindMap::at($path.'.'.$invalidMindMap->path, $invalidMindMap->reason);
        }
    }
}
