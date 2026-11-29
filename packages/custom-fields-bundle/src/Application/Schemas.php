<?php

declare(strict_types=1);

namespace Phil\CustomFieldsBundle\Application;

use Override;
use Phil\CustomFields\Exception\CustomFieldsExceptionInterface;
use Phil\CustomFieldsBundle\Application\Contract\SchemaSourceInterface;
use Phil\CustomFieldsBundle\Application\Exception\ConflictingSchema;
use Phil\CustomFieldsBundle\Application\Exception\UnknownSchema;
use Phil\CustomFieldsBundle\Application\Exception\UnreadableSchema;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Every schema of the application, asked of each source and kept for the length of a request: a page that builds a
 * form and shows the values reads a schema once. The kernel forgets them between requests, so that a schema changed in
 * a settings table is read again by the next request of a worker.
 */
final class Schemas implements ResetInterface
{
    /** @var array<string, Schema> */
    private array $loaded = [];

    /**
     * @param iterable<SchemaSourceInterface> $sources
     */
    public function __construct(
        private readonly iterable $sources,
    ) {
    }

    /**
     * @throws UnknownSchema     when no source gives this name
     * @throws ConflictingSchema when two sources give it, or a source gives a schema of another name
     * @throws UnreadableSchema  when its source cannot read it, or builds a definition the library refuses
     */
    public function get(string $name): Schema
    {
        if (isset($this->loaded[$name])) {
            return $this->loaded[$name];
        }

        $found = null;

        foreach ($this->sources as $source) {
            try {
                $schema = $source->schema($name);
            } catch (CustomFieldsExceptionInterface $exception) {
                throw UnreadableSchema::because($name, $exception->getMessage(), $exception);
            }

            if (null === $schema) {
                continue;
            }

            if ($name !== $schema->name) {
                throw ConflictingSchema::misnamed($name, $schema->name);
            }

            if (null !== $found) {
                throw ConflictingSchema::givenTwice($name);
            }

            $found = $schema;
        }

        return $this->loaded[$name] = $found ?? throw UnknownSchema::named($name);
    }

    /**
     * The names every source gives, sorted.
     *
     * @return list<string>
     *
     * @throws ConflictingSchema when two sources give the same name
     */
    public function names(): array
    {
        $names = [];

        foreach ($this->sources as $source) {
            foreach ($source->names() as $name) {
                if (isset($names[$name])) {
                    throw ConflictingSchema::givenTwice($name);
                }

                $names[$name] = $name;
            }
        }

        sort($names, \SORT_STRING);

        return $names;
    }

    #[Override]
    public function reset(): void
    {
        $this->loaded = [];
    }
}
