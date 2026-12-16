<?php

declare(strict_types=1);

namespace Phil\FraudSignals;

/**
 * What is assessed: an order, or a sign-up.
 */
enum SubjectKind: string
{
    case Order = 'order';
    case SignUp = 'sign-up';
}
