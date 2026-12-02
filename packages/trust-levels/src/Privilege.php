<?php

declare(strict_types=1);

namespace Phil\TrustLevels;

/**
 * The names of the privileges the default ladder opens. A ladder opens any privilege it names; these are the ones the
 * documentation and the default ladder use.
 */
final class Privilege
{
    /** Post links in a contribution. */
    public const string POST_LINKS = 'post_links';

    /** Post images in a contribution. */
    public const string POST_IMAGES = 'post_images';

    /** Create a group. */
    public const string CREATE_GROUP = 'create_group';

    /** Hide a content at once, until the moderation reviews it. */
    public const string HIDE_CONTENT = 'hide_content';

    /** Contribute under a pseudonym, the moderation still knowing who. */
    public const string PSEUDONYM = 'pseudonym';

    private function __construct()
    {
    }
}
