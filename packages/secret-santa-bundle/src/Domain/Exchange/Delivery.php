<?php

declare(strict_types=1);

namespace Phil\SecretSantaBundle\Domain\Exchange;

/**
 * How the gifts reach their receivers. Only an exchange by post asks for addresses: an exchange in person keeps none.
 */
enum Delivery: string
{
    case InPerson = 'in-person';

    case ByPost = 'by-post';
}
