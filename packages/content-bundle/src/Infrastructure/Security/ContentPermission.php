<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Infrastructure\Security;

/**
 * The attributes `ContentVoter` decides, asked on a `ContentReference` or on a resource key:
 *
 *     $this->isGranted(ContentPermission::Publish->value, $reference);
 *
 * Each names a right of `phil_content.permissions`, by its key.
 */
enum ContentPermission: string
{
    case View = 'phil_content.view';
    case Create = 'phil_content.create';
    case Save = 'phil_content.save';
    case Delete = 'phil_content.delete';
    case Publish = 'phil_content.publish';
    case History = 'phil_content.history';
    case Others = 'phil_content.others';

    /**
     * The key of the right under a kind of `phil_content.permissions`: `view`, `create`….
     */
    public function key(): string
    {
        return substr($this->value, \strlen('phil_content.'));
    }

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_map(static fn (self $permission): string => $permission->key(), self::cases());
    }
}
