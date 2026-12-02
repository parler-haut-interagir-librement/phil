<?php

declare(strict_types=1);

namespace Phil\UserBlocks;

use Phil\Url\Url;

/**
 * What a restriction aims at, its value checked: a member, a group or a domain.
 */
final readonly class Target
{
    private function __construct(
        public TargetKind $kind,
        public string $value,
    ) {
    }

    public static function member(string $member): self
    {
        return new self(TargetKind::Member, Identifier::member($member));
    }

    public static function group(string $group): self
    {
        return new self(TargetKind::Group, Identifier::group($group));
    }

    /**
     * A domain, and every host under it: muting `example.com` mutes `news.example.com`.
     */
    public static function domain(string $domain): self
    {
        return new self(TargetKind::Domain, Identifier::domain($domain));
    }

    /**
     * The domain of a web address, read by `phil/url`.
     */
    public static function domainOf(Url $url): self
    {
        return self::domain($url->host);
    }

    public static function of(TargetKind $kind, string $value): self
    {
        return match ($kind) {
            TargetKind::Member => self::member($value),
            TargetKind::Group => self::group($value),
            TargetKind::Domain => self::domain($value),
        };
    }

    public function equals(self $other): bool
    {
        return $this->kind === $other->kind && $this->value === $other->value;
    }

    /**
     * A key unique to the target, for indexes: its kind and its value.
     */
    public function key(): string
    {
        return $this->kind->value.':'.$this->value;
    }
}
