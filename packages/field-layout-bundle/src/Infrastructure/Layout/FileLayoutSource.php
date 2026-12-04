<?php

declare(strict_types=1);

namespace Phil\FieldLayoutBundle\Infrastructure\Layout;

use JsonException;
use Override;
use Phil\FieldLayout\ArrayLayoutReader;
use Phil\FieldLayout\Exception\FieldLayoutExceptionInterface;
use Phil\FieldLayout\FieldLayout;
use Phil\FieldLayoutBundle\Application\Contract\LayoutSourceInterface;
use Phil\FieldLayoutBundle\Application\Exception\UnreadableLayout;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * The layouts of the configuration kept in files: for each name, a YAML (`.yaml`, `.yml`) or JSON (`.json`) file of its
 * definition as ArrayLayoutReader reads it, read when the layout is first asked for in a request.
 *
 * A file larger than the limit is refused before it is read. YAML is read without objects, custom tags or constants, as
 * plain data; JSON is read to the depth 64 of `json_decode()`. With a cache, the decoded definition of a file is kept
 * under its path, its size and its modification time, so that a worker reads the text of an unchanged file once; the
 * layout is built again from it by each request.
 */
final readonly class FileLayoutSource implements LayoutSourceInterface
{
    public const int DEFAULT_MAX_BYTES = 1_048_576;

    public const int MAX_DEPTH = 64;

    /** The prefix of the cache keys of the decoded definitions. */
    public const string CACHE_PREFIX = 'phil_field_layout.file.';

    /**
     * @param array<string, string> $files    the file of each layout, by name
     * @param int                   $maxBytes the largest file read
     */
    public function __construct(
        private array $files,
        private int $maxBytes = self::DEFAULT_MAX_BYTES,
        private ArrayLayoutReader $reader = new ArrayLayoutReader(),
        private ?CacheInterface $cache = null,
    ) {
    }

    #[Override]
    public function names(): array
    {
        return array_keys($this->files);
    }

    #[Override]
    public function layout(string $name): ?FieldLayout
    {
        if (!isset($this->files[$name])) {
            return null;
        }

        $path = $this->files[$name];
        $size = is_file($path) && is_readable($path) ? filesize($path) : false;

        if (false === $size) {
            throw UnreadableLayout::because($name, \sprintf('"%s" is not a readable file.', $path));
        }

        if ($size > $this->maxBytes) {
            throw UnreadableLayout::because($name, \sprintf('"%s" holds %d bytes, more than the %d read.', $path, $size, $this->maxBytes));
        }

        $json = 'json' === strtolower(pathinfo($path, \PATHINFO_EXTENSION));
        // A read that fails gives no text, which neither format reads as a layout.
        $decode = fn (): array => $this->decode($name, (string) file_get_contents($path, length: $this->maxBytes), $json);

        if (!$this->cache instanceof CacheInterface) {
            return $this->reader->read($decode());
        }

        /** @var array<array-key, mixed> $definition */
        $definition = $this->cache->get(self::CACHE_PREFIX.hash('xxh128', $path."\0".$size."\0".filemtime($path)), $decode);

        return $this->reader->read($definition);
    }

    /**
     * The layout a text defines, in YAML or in JSON.
     *
     * @throws UnreadableLayout              when the text is not a definition
     * @throws FieldLayoutExceptionInterface when the library refuses the definition
     */
    public function read(string $name, string $text, bool $json): FieldLayout
    {
        return $this->reader->read($this->decode($name, $text, $json));
    }

    /**
     * @return array<array-key, mixed>
     */
    private function decode(string $name, string $text, bool $json): array
    {
        if (\strlen($text) > $this->maxBytes) {
            throw UnreadableLayout::because($name, \sprintf('the definition holds %d bytes, more than the %d read.', \strlen($text), $this->maxBytes));
        }

        try {
            $definition = $json
                ? json_decode($text, true, self::MAX_DEPTH, \JSON_THROW_ON_ERROR)
                : Yaml::parse($text, Yaml::PARSE_EXCEPTION_ON_INVALID_TYPE);
        } catch (JsonException|ParseException $exception) {
            throw UnreadableLayout::because($name, $exception->getMessage(), $exception);
        }

        if (!\is_array($definition)) {
            throw UnreadableLayout::because($name, 'the definition is not a map of "context", "sets" and "tabs".');
        }

        return $definition;
    }
}
