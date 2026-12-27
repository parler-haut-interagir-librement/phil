<?php

declare(strict_types=1);

namespace Phil\ContentArchive;

use Phil\ContentArchive\Exception\InvalidConfiguration;

/**
 * The model of each kind of content; a kind without one has a title in `title`, a UJO document in `body` if it has that
 * field, and any other field.
 */
final readonly class ContentModels
{
    /**
     * @var array<string, ContentModel> by kind
     */
    private array $byKind;

    public function __construct(ContentModel ...$models)
    {
        $byKind = [];

        foreach ($models as $model) {
            if (isset($byKind[$model->kind])) {
                throw InvalidConfiguration::because(\sprintf('The kind "%s" has two models.', $model->kind));
            }

            $byKind[$model->kind] = $model;
        }

        $this->byKind = $byKind;
    }

    public function for(string $kind): ContentModel
    {
        return $this->byKind[$kind] ?? new ContentModel($kind);
    }
}
