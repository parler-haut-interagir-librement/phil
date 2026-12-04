<?php

declare(strict_types=1);

namespace Phil\QrAttendance\Room;

use Override;
use Phil\Checkin\Contract\CredentialResolver;
use Phil\Checkin\Credential;
use Phil\Checkin\CredentialCode;

/**
 * The credential of the attendee who scanned, signed in to the application: whatever the code, it is the one.
 *
 * @internal
 */
final readonly class OneCredential implements CredentialResolver
{
    public function __construct(
        private Credential $credential,
    ) {
    }

    #[Override]
    public function resolve(CredentialCode $code): Credential
    {
        return $this->credential;
    }
}
