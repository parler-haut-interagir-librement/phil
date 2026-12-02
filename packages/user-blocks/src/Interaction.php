<?php

declare(strict_types=1);

namespace Phil\UserBlocks;

/**
 * What one member does toward another, checked against their restrictions before it happens.
 */
enum Interaction: string
{
    case Mention = 'mention';
    case Reply = 'reply';
    case Reaction = 'reaction';
    case Message = 'message';
    case Follow = 'follow';
    case Invitation = 'invitation';
}
