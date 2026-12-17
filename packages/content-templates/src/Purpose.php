<?php

declare(strict_types=1);

namespace Phil\ContentTemplates;

/**
 * What a template is for: starting new content, answering a help request, or answering in moderation. A library
 * offers a template only for its own purpose.
 */
enum Purpose: string
{
    case Content = 'content';
    case SupportReply = 'support-reply';
    case ModerationReply = 'moderation-reply';
}
