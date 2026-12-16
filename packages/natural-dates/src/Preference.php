<?php

declare(strict_types=1);

namespace Phil\NaturalDates;

/**
 * Which way an incomplete date leans: "Thursday" or "March 14" is the next one for an appointment, the last one for
 * a game already played.
 */
enum Preference: string
{
    case Future = 'future';
    case Past = 'past';
}
