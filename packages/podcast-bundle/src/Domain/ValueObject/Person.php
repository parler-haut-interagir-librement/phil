<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Domain\ValueObject;

use Phil\PodcastBundle\Domain\Enum\Refusal;
use Phil\PodcastBundle\Domain\Exception\InputRefused;
use Phil\PodcastBundle\Domain\Text;

/**
 * Someone heard in a podcast or who works on it, the `podcast:person` of the feed. The role and the group are words of
 * the taxonomy of Podcasting 2.0 — `host`, `guest`, `audio editor`; `cast`, `misc.` —, in lowercase;
 * an unknown one is kept, since the taxonomy grows.
 */
final readonly class Person
{
    public const int MAX_NAME = 128;

    public string $name;

    public string $role;

    public string $group;

    public ?string $url;

    public ?string $image;

    /**
     * @throws InputRefused
     */
    public function __construct(string $name, string $role = 'host', string $group = 'cast', ?string $url = null, ?string $image = null)
    {
        $this->name = Text::line($name, self::MAX_NAME);
        $this->role = $this->word($role);
        $this->group = $this->word($group);
        $this->url = Text::optionalAddress($url);
        $this->image = Text::optionalAddress($image);
    }

    private function word(string $value): string
    {
        $word = strtolower(trim($value));

        return \strlen($word) <= 64 && 1 === preg_match('/^[a-z][a-z .\/-]*$/', $word) ? $word : throw InputRefused::because(Refusal::Role);
    }
}
