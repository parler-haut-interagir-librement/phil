<?php

declare(strict_types=1);

namespace Phil\AnnouncementBar;

use Phil\AnnouncementBar\Exception\InvalidAnnouncement;

/**
 * The visitor of one page, as the application knows them: the path of the page, whether they are signed in, the
 * roles they hold, the language they read and the announcements they closed.
 */
final readonly class Visitor
{
    /** The most roles a visitor is compared on. */
    public const int MAX_ROLES = 100;

    public string $path;

    /** @var list<string> */
    public array $roles;

    public ?string $locale;

    public Dismissals $dismissals;

    /**
     * @param string          $path       the path of the page, from `/`; its query and fragment are left out
     * @param array<string>   $roles      the roles the application grants the visitor
     * @param string|null     $locale     the language tag of the page, such as `fr-CA`
     * @param Dismissals|null $dismissals the announcements the visitor closed, read from where the application keeps
     *                                    them; none when null
     *
     * @throws InvalidAnnouncement when the path, a role or the locale is outside its bounds, or there are too many
     *                             roles
     */
    public function __construct(
        string $path,
        public bool $signedIn = false,
        array $roles = [],
        ?string $locale = null,
        ?Dismissals $dismissals = null,
    ) {
        if (\count($roles) > self::MAX_ROLES) {
            throw InvalidAnnouncement::because(\sprintf('A visitor is compared on at most %d roles.', self::MAX_ROLES));
        }

        $this->path = Audience::path($path);
        $this->roles = array_values(array_map(static fn (string $role): string => Text::token($role, Audience::MAX_ROLE_LENGTH, 'role'), $roles));
        $this->locale = null === $locale ? null : Audience::locale($locale);
        $this->dismissals = $dismissals ?? Dismissals::none();
    }
}
