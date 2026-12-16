<?php

declare(strict_types=1);

namespace Phil\FraudSignals;

/**
 * What an assessment recommends. There is no refusal: a held submission waits for a person, who reads its reasons.
 */
enum Decision: string
{
    /** Nothing, or too little, points to fraud: the submission goes on. */
    case Accept = 'accept';

    /** The submission goes on, and a person looks at it afterwards. */
    case Review = 'review';

    /** The submission waits for a person before it goes on. */
    case Hold = 'hold';
}
