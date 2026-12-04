<?php

declare(strict_types=1);

namespace Phil\Barcode\Gs1;

/**
 * What the value of an application identifier holds.
 */
enum ValueFormat
{
    /** Digits only. */
    case Digits;
    /** The 82 characters GS1 allows in an element: digits, letters of ASCII and `!"%&'()*+,-./:;<=>?_`. */
    case Characters;
    /** A date written `YYMMDD`, the day `00` standing for the month's last. */
    case Date;
    /** A date and time written `YYMMDDHHMM`. */
    case DateTime;
}
