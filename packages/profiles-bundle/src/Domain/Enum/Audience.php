<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Domain\Enum;

use Phil\ProfilesBundle\Domain\ValueObject\Viewer;

/**
 * Who sees a profile, or a part of it. The page and each part have their own; a part is shown when both admit the
 * viewer.
 *
 * - `Public`: everyone, visitors who are not signed in included.
 * - `Members`: the signed-in members.
 * - `OnlyMe`: the member alone. A profile page so set is seen by its member and by the moderators; a part so set is
 *   seen by its member only, never by a moderator.
 */
enum Audience: string
{
    case Public = 'public';
    case Members = 'members';
    case OnlyMe = 'only_me';

    /**
     * Whether a part of the profile of the member given is shown to the viewer.
     */
    public function admits(Viewer $viewer, string $owner): bool
    {
        return match ($this) {
            self::Public => true,
            self::Members => $viewer->isSignedIn(),
            self::OnlyMe => $viewer->is($owner),
        };
    }

    /**
     * The audiences a viewer who is not the owner is admitted by, as a listing of other members reads them.
     *
     * @return list<self>
     */
    public static function seenBy(Viewer $viewer): array
    {
        return $viewer->isSignedIn() ? [self::Public, self::Members] : [self::Public];
    }
}
