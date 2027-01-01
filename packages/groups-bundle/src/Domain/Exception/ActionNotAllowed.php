<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Domain\Exception;

use RuntimeException;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * The person acting lacks the role, the permission or the level the action needs.
 */
final class ActionNotAllowed extends RuntimeException implements GroupsExceptionInterface
{
    /**
     * @param ?TranslatableInterface $shown the reason as a page says it, when there is one to say; the message stays in
     *                                      English
     */
    public function __construct(string $message, public readonly ?TranslatableInterface $shown = null)
    {
        parent::__construct($message);
    }

    public static function because(string $reason, ?TranslatableInterface $shown = null): self
    {
        return new self($reason, $shown);
    }
}
