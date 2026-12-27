<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Rule;

use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\ContentExpiry\Action\MarkExpired;
use Phil\ContentExpiry\Exception\InvalidExpiry;
use Phil\ContentExpiry\Internal\Text;

/**
 * The defaults of one kind of content; every delay left out does nothing.
 *
 * ```php
 * new ExpiryRule('article', datedAfterDays: 730);
 * new ExpiryRule('procedure', reviewEveryDays: 180, remindDaysBefore: 14);
 * new ExpiryRule('job_offer', expiresAfterDays: 60, action: 'unpublish');
 * ```
 */
final readonly class ExpiryRule
{
    /**
     * @param int|null    $datedAfterDays   the age from which readers are told that the content may be out of date
     * @param int|null    $reviewEveryDays  how long a verification holds
     * @param int         $remindDaysBefore how long before the end of a verification its reviewer is reminded
     * @param int|null    $expiresAfterDays the life of a content, from when it is tracked: its first publication
     * @param string      $action           the action at the date, unless the content has its own
     * @param string|null $target           what the action needs: the section to move to
     *
     * @throws InvalidExpiry
     */
    public function __construct(
        public string $kind,
        public ?int $datedAfterDays = null,
        public ?int $reviewEveryDays = null,
        public int $remindDaysBefore = 14,
        public ?int $expiresAfterDays = null,
        public string $action = MarkExpired::NAME,
        public ?string $target = null,
    ) {
        if (!ContentReference::isResourceKey($kind)) {
            throw InvalidExpiry::because('The kind of a rule is a resource key of phil/content-bundle.');
        }

        foreach (['An age' => $datedAfterDays, 'A verification' => $reviewEveryDays, 'A life' => $expiresAfterDays] as $what => $days) {
            if (null !== $days) {
                Text::days($what, $days);
            }
        }

        if ($remindDaysBefore < 0 || $remindDaysBefore > 365) {
            throw InvalidExpiry::because('A reminder comes 0 to 365 days before.');
        }

        Text::action($action);
        Text::target($target);
    }
}
