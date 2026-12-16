<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Application;

use Phil\Resource\ResourceReference;

/**
 * How an election names itself to phil/poll-bundle: its poll is about the election, and created, managed and deleted
 * by the election alone, so that no member — a candidate least of all — closes it, deletes it or reads its count
 * through the poll bundle.
 */
final class ElectionPolls
{
    /** The kind of resource of an election, as the subject and the manager of its poll. */
    public const string KIND = 'phil_election';

    private function __construct()
    {
    }

    public static function reference(string $electionId): ResourceReference
    {
        return ResourceReference::of(self::KIND, $electionId);
    }

    /**
     * The election a poll is about, `null` when it is about something else.
     */
    public static function electionOf(?ResourceReference $subject): ?string
    {
        return $subject instanceof ResourceReference && self::KIND === $subject->key ? $subject->id : null;
    }
}
