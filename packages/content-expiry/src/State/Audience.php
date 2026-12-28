<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\State;

/**
 * For whom a content is read.
 */
enum Audience
{
    /** Anyone: an embargo and an expiry hold. */
    case Public;

    /** Someone the application lets read drafts: neither hides anything from them. */
    case Drafts;
}
