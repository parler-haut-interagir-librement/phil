<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Override;
use Phil\PressKitBundle\Domain\Contract\PressKitStore;
use Phil\PressKitBundle\Domain\Exception\InvalidPressKit;
use Phil\PressKitBundle\Domain\PressKit;

/**
 * The press kits in the table of PressKitTables, through Doctrine DBAL, each in JSON and read back through
 * `PressKit::fromArray()`, which checks it again: a row the bundle did not write is refused with InvalidPressKit.
 */
final readonly class DbalPressKitStore implements PressKitStore
{
    /** @var non-empty-string */
    private string $table;

    public function __construct(
        private Connection $connection,
        string $prefix = PressKitTables::DEFAULT_PREFIX,
    ) {
        $this->table = PressKitTables::kits($prefix);
    }

    #[Override]
    public function find(string $key): ?PressKit
    {
        $document = $this->connection->fetchOne('SELECT document FROM '.$this->table.' WHERE kit_key = ?', [$key]);

        return false === $document ? null : $this->read($document);
    }

    #[Override]
    public function all(): array
    {
        return array_map($this->read(...), $this->connection->fetchFirstColumn('SELECT document FROM '.$this->table.' ORDER BY kit_key'));
    }

    #[Override]
    public function save(PressKit $kit): void
    {
        $this->connection->transactional(function () use ($kit): void {
            $this->remove($kit->key);
            $this->connection->insert(
                $this->table,
                ['kit_key' => $kit->key, 'published' => $kit->published, 'document' => json_encode($kit->toArray(), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE)],
                ['published' => ParameterType::BOOLEAN],
            );
        });
    }

    #[Override]
    public function remove(string $key): void
    {
        $this->connection->delete($this->table, ['kit_key' => $key]);
    }

    /**
     * @throws InvalidPressKit
     */
    private function read(mixed $document): PressKit
    {
        $values = \is_string($document) ? json_decode($document, true, 8) : null;

        return \is_array($values) ? PressKit::fromArray($values) : throw InvalidPressKit::because('A stored press kit is not a JSON object.');
    }
}
