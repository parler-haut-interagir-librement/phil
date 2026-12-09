<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp;

/**
 * The signature algorithms a passkey may use, by their COSE identifiers (IANA COSE Algorithms registry), in the
 * order the options offer them.
 */
enum Algorithm: int
{
    case EdDSA = -8;
    case ES256 = -7;
    case RS256 = -257;
}
