<?php

declare(strict_types=1);

namespace Phil\Migration\Dbal;

use Phil\Migration\Announcements;
use Phil\Migration\News;
use Phil\Migration\Release;

/**
 * The announcements of migrations as JSON, in ASCII: an emoji fits whatever the character set of the database.
 *
 * @internal
 *
 * @phpstan-type Stored list<array{migration: string, notes: list<array<string, string>>, news: list<array<string, array{title: string, lines: list<string>, url: ?string}>>}>
 */
final class StoredAnnouncements
{
    /**
     * @param array<string, Release> $releases
     */
    public static function encode(array $releases): string
    {
        $stored = [];

        foreach ($releases as $migration => $release) {
            $stored[] = ['migration' => $migration, 'notes' => $release->notes, 'news' => $release->news];
        }

        return json_encode($stored, \JSON_THROW_ON_ERROR | \JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /**
     * @return array<string, Release>
     */
    public static function decode(string $json): array
    {
        /** @var Stored $stored */
        $stored = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
        $announcements = new Announcements();

        foreach ($stored as ['migration' => $migration, 'notes' => $notes, 'news' => $news]) {
            foreach ($notes as $note) {
                $announcements->note($migration, $note);
            }

            foreach ($news as $piece) {
                $announcements->news($migration, array_map(static fn (array $written): News => new News($written['title'], $written['lines'], $written['url']), $piece));
            }
        }

        return $announcements->releases(array_column($stored, 'migration'));
    }
}
