<?php

declare(strict_types=1);

namespace Phil\CustomFieldsBundle\Infrastructure\Schema;

use Override;
use Phil\CustomFields\Exception\CustomFieldsExceptionInterface;
use Phil\CustomFields\JsonCodec;
use Phil\CustomFields\Kits;
use Phil\CustomFieldsBundle\Application\Contract\SchemaSourceInterface;
use Phil\CustomFieldsBundle\Application\Exception\UnreadableSchema;
use Phil\CustomFieldsBundle\Application\Schema;

/**
 * The schemas of the configuration: for each name, a JSON file of its field set and, optionally, one of its kits, both
 * in the versioned format of `JsonCodec`, read when the schema is first asked for in a request.
 */
final readonly class JsonFileSchemaSource implements SchemaSourceInterface
{
    /**
     * @param array<string, array{fields: string, kits: ?string}> $files    the files of each schema, by name
     * @param int                                                 $maxBytes the largest file read
     */
    public function __construct(
        private array $files,
        private JsonCodec $codec,
        private int $maxBytes = JsonCodec::DEFAULT_MAX_BYTES,
    ) {
    }

    #[Override]
    public function names(): array
    {
        return array_keys($this->files);
    }

    #[Override]
    public function schema(string $name): ?Schema
    {
        if (!isset($this->files[$name])) {
            return null;
        }

        $files = $this->files[$name];

        try {
            $fields = $this->codec->decodeFieldSet($this->read($name, $files['fields']));
            $kits = null === $files['kits'] ? new Kits() : $this->codec->decodeKits($this->read($name, $files['kits']));

            return new Schema($name, $fields, $kits);
        } catch (CustomFieldsExceptionInterface $customFieldsException) {
            throw UnreadableSchema::because($name, $customFieldsException->getMessage(), $customFieldsException);
        }
    }

    private function read(string $name, string $path): string
    {
        $size = is_file($path) && is_readable($path) ? filesize($path) : false;

        if (false === $size) {
            throw UnreadableSchema::because($name, \sprintf('"%s" is not a readable file.', $path));
        }

        if ($size > $this->maxBytes) {
            throw UnreadableSchema::because($name, \sprintf('"%s" holds %d bytes, more than the %d read.', $path, $size, $this->maxBytes));
        }

        // A read that fails gives no text, which the codec refuses.
        return (string) file_get_contents($path, length: $this->maxBytes);
    }
}
