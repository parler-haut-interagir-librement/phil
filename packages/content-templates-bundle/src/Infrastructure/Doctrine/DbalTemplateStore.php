<?php

declare(strict_types=1);

namespace Phil\ContentTemplatesBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Override;
use Phil\ContentTemplates\Contract\TemplateStoreInterface;
use Phil\ContentTemplates\Purpose;
use Phil\ContentTemplates\Scope;
use Phil\ContentTemplates\Template;

/**
 * The templates and their defaults in the tables of ContentTemplateTables, through Doctrine DBAL. Saving a template
 * replaces its row by a delete and an insert in one transaction, so that it works the same whether it is new or not, and
 * forgets the defaults the template can no longer serve.
 */
final readonly class DbalTemplateStore implements TemplateStoreInterface
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function save(Template $template): void
    {
        $this->connection->transactional(static function (Connection $connection) use ($template): void {
            $connection->delete(ContentTemplateTables::TEMPLATES, ['id' => $template->id]);
            $connection->insert(ContentTemplateTables::TEMPLATES, TemplateRow::of($template));

            [$elsewhere, $where] = $template->scope->isGlobal()
                ? ['purpose <> ?', [$template->purpose->value]]
                : ['(purpose <> ? OR scope_key <> ?)', [$template->purpose->value, $template->scope->key()]];
            $connection->executeStatement('DELETE FROM '.ContentTemplateTables::DEFAULTS.' WHERE template_id = ? AND '.$elsewhere, [$template->id, ...$where]);
        });
    }

    #[Override]
    public function get(string $id): ?Template
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM '.ContentTemplateTables::TEMPLATES.' WHERE id = ?', [$id]);

        return false === $row ? null : TemplateRow::template($row);
    }

    #[Override]
    public function remove(string $id): void
    {
        $this->connection->transactional(static function (Connection $connection) use ($id): void {
            $connection->delete(ContentTemplateTables::DEFAULTS, ['template_id' => $id]);
            $connection->delete(ContentTemplateTables::TEMPLATES, ['id' => $id]);
        });
    }

    #[Override]
    public function of(Purpose $purpose, array $scopes): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT * FROM '.ContentTemplateTables::TEMPLATES.' WHERE purpose = ? AND scope_key IN (?) ORDER BY id',
            [$purpose->value, array_map(static fn (Scope $scope): string => $scope->key(), $scopes)],
            [1 => ArrayParameterType::STRING],
        );

        return array_map(TemplateRow::template(...), $rows);
    }

    #[Override]
    public function setDefault(Scope $scope, Purpose $purpose, ?string $id): void
    {
        $this->connection->transactional(static function (Connection $connection) use ($scope, $purpose, $id): void {
            $key = ['purpose' => $purpose->value, 'scope_key' => $scope->key()];
            $connection->delete(ContentTemplateTables::DEFAULTS, $key);

            if (null !== $id) {
                $connection->insert(ContentTemplateTables::DEFAULTS, [...$key, 'template_id' => $id]);
            }
        });
    }

    #[Override]
    public function defaultOf(Scope $scope, Purpose $purpose): ?string
    {
        $id = $this->connection->fetchOne(
            'SELECT template_id FROM '.ContentTemplateTables::DEFAULTS.' WHERE purpose = ? AND scope_key = ?',
            [$purpose->value, $scope->key()],
        );

        return \is_string($id) ? $id : null;
    }
}
