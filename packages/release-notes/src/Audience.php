<?php

declare(strict_types=1);

namespace Phil\ReleaseNotes;

/**
 * Who a note is for: every member, or only those who administer the application. Written `[admins]` at the head of the
 * note; a note without it is for members. An administrator reads both.
 */
enum Audience: string
{
    case Members = 'members';
    case Admins = 'admins';

    /**
     * The audiences whose notes a reader of this audience reads.
     *
     * @return non-empty-list<self>
     */
    public function reads(): array
    {
        return self::Admins === $this ? [self::Members, self::Admins] : [self::Members];
    }
}
