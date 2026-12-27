<?php

declare(strict_types=1);

namespace Phil\SpacesBundle\Tests\Unit\Fixture;

/**
 * The modules of the tests, as an application writes them in its configuration.
 */
final class Modules
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function all(): array
    {
        return [
            [
                'name' => 'forum',
                'label' => 'Forum <i>',
                'kinds' => ['group'],
                'permissions' => ['forum.post' => ['member'], 'forum.read' => ['member', 'visitor'], 'forum.close_topic' => []],
                'settings' => [
                    'posts_per_page' => ['type' => 'integer', 'default' => 20, 'min' => 5, 'max' => 100],
                    'open' => ['type' => 'boolean', 'default' => true],
                    'motto' => ['type' => 'text', 'default' => 'Play', 'max_length' => 255],
                    'welcome' => ['type' => 'text', 'default' => '', 'max_length' => 256],
                    'sort' => ['type' => 'choice', 'default' => 'newest', 'choices' => ['newest', 'oldest_first']],
                ],
                'tab' => ['route' => 'club_forum', 'label' => 'Forum <i>'],
            ],
            ['name' => 'calendar', 'label' => 'module.calendar', 'kinds' => ['group'], 'requires' => ['forum'], 'permissions' => ['calendar.manage' => ['organizer']], 'tab' => ['route' => 'club_calendar', 'label' => 'module.calendar']],
            ['name' => 'gallery', 'label' => 'Gallery', 'tab' => ['route' => 'club_gallery', 'label' => 'Gallery']],
            ['name' => 'wiki', 'label' => 'Wiki', 'tab' => ['route' => 'club_wiki', 'label' => 'Wiki']],
            ['name' => 'lessons', 'label' => 'Lessons', 'kinds' => ['course'], 'settings' => ['weeks' => ['type' => 'integer', 'default' => 1, 'min' => 1, 'max' => 9]], 'tab' => ['route' => 'lessons', 'label' => 'Lessons']],
        ];
    }

    private function __construct()
    {
    }
}
