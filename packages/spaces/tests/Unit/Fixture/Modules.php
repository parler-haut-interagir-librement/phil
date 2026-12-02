<?php

declare(strict_types=1);

namespace Phil\Spaces\Tests\Unit\Fixture;

use Phil\Spaces\ModuleDefinition;
use Phil\Spaces\ModuleRegistry;
use Phil\Spaces\Permission;
use Phil\Spaces\SettingDefinition;
use Phil\Spaces\Tab;

/**
 * The modules of a community and its courses, as the tests install them.
 */
final class Modules
{
    public static function registry(): ModuleRegistry
    {
        return new ModuleRegistry([
            new ModuleDefinition('members', 'Members', [], [], [new Permission('members.invite', ['organizer'])], [], new Tab('space_members', 'Members', after: ['forum'])),
            new ModuleDefinition(
                'forum',
                'Forum',
                ['group', 'organization'],
                ['members'],
                [new Permission('forum.post', ['member', 'organizer']), new Permission('forum.moderate', ['organizer'])],
                [
                    SettingDefinition::boolean('slow_mode', false),
                    SettingDefinition::integer('topics_per_page', 20, 5, 100),
                    SettingDefinition::text('welcome', '', 200),
                    SettingDefinition::choice('layout', 'list', ['list', 'cards']),
                ],
                new Tab('space_forum', 'Forum'),
            ),
            new ModuleDefinition('polls', 'Polls', ['group'], ['forum'], [new Permission('polls.create', ['organizer'])], [], new Tab('space_polls', 'Polls', after: ['forum'])),
            new ModuleDefinition('courses', 'Courses', ['organization'], [], [new Permission('courses.grade', ['teacher'])], [SettingDefinition::boolean('catalogue', true)], new Tab('space_courses', 'Courses', before: ['members', 'absent'])),
            new ModuleDefinition('audit', 'Audit'),
        ]);
    }
}
