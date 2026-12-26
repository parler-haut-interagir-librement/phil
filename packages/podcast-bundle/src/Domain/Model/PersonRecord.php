<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Domain\Model;

use Phil\PodcastBundle\Domain\ValueObject\Person;

/**
 * The people of a podcast or an episode, as their JSON column keeps them.
 *
 * @internal
 *
 * @phpstan-type Row array{name: string, role: string, group: string, url: string|null, image: string|null}
 */
final class PersonRecord
{
    /**
     * @param list<Person> $persons
     *
     * @return list<Row>
     */
    public static function toRows(array $persons): array
    {
        return array_map(static fn (Person $one): array => ['name' => $one->name, 'role' => $one->role, 'group' => $one->group, 'url' => $one->url, 'image' => $one->image], $persons);
    }

    /**
     * @param list<Row> $rows
     *
     * @return list<Person>
     */
    public static function fromRows(array $rows): array
    {
        return array_map(static fn (array $row): Person => new Person($row['name'], $row['role'], $row['group'], $row['url'], $row['image']), $rows);
    }
}
