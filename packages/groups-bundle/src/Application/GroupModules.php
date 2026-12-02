<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Application;

use Phil\Spaces\ModuleDefinition;
use Phil\Spaces\Permission;
use Phil\Spaces\Tab;

/**
 * The modules of the space registry the package provides, to add to the application's registry.
 */
final class GroupModules
{
    /** The kind of space of a group: its space is `new SpaceRef('group', $groupId)`. */
    public const string KIND = 'group';

    public const string MEETINGS = 'meetings';

    /** Schedule, reschedule and cancel meetings. By default: organizers and co-organizers. */
    public const string MANAGE_MEETINGS = 'meetings.manage';

    /** Record and read who came to a meeting. By default: organizers only. */
    public const string ATTENDANCE = 'meetings.attendance';

    private function __construct()
    {
    }

    /**
     * The meetings of a group: recurring or not, with their attendance.
     */
    public static function meetings(?Tab $tab = null): ModuleDefinition
    {
        return new ModuleDefinition(
            self::MEETINGS,
            'Meetings',
            kinds: [self::KIND],
            permissions: [
                new Permission(self::MANAGE_MEETINGS, ['organizer', 'co_organizer']),
                new Permission(self::ATTENDANCE, ['organizer']),
            ],
            tab: $tab,
        );
    }
}
