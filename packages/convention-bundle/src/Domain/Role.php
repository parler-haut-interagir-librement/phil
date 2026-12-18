<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Domain;

/**
 * Why a person signs up for a session: to play, or to run a table.
 */
enum Role: string
{
    case Player = 'player';

    case GameMaster = 'game_master';
}
