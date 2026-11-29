<?php

declare(strict_types=1);

namespace Phil\AnnouncementBar;

use Phil\AnnouncementBar\Exception\InvalidAnnouncement;
use Phil\Url\Exception\UrlException;
use Phil\Url\Url;

/**
 * The link an announcement offers: "Read the notice", "See the new hours". Its target is a path of the site, from
 * `/`, or an absolute `http` or `https` address, read and normalised as a browser reads it; any other scheme, such as
 * `javascript:`, is refused.
 */
final readonly class AnnouncementLink
{
    /** The longest label, in characters. */
    public const int MAX_LABEL_LENGTH = 80;

    /** The longest path of the site, in bytes; an absolute address has the limit of `Url`. */
    public const int MAX_PATH_LENGTH = 2048;

    public string $target;

    public string $label;

    /** Whether the target is on another site, for an application that marks or opens such links differently. */
    public bool $external;

    /**
     * @throws InvalidAnnouncement when the target is neither a path of the site nor an http or https address, or the
     *                             label is empty, longer than the limit or not on one line
     */
    public function __construct(string $target, string $label)
    {
        if (str_starts_with($target, '/') && !str_starts_with($target, '//') && !str_starts_with($target, '/\\')) {
            $this->target = $this->path($target);
            $this->external = false;
        } else {
            try {
                $this->target = Url::fromString($target)->toString();
            } catch (UrlException $exception) {
                throw InvalidAnnouncement::because('The link goes to a path of the site, from "/", or to an http or https address.', $exception);
            }

            $this->external = true;
        }

        $this->label = Text::line($label, self::MAX_LABEL_LENGTH, 'link label');
    }

    private function path(string $target): string
    {
        if (str_contains($target, '\\')) {
            throw InvalidAnnouncement::because('The path of a link holds no backslash.');
        }

        return Text::token($target, self::MAX_PATH_LENGTH, 'link path');
    }
}
