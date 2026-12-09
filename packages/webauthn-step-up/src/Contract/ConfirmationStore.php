<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp\Contract;

use Phil\WebauthnStepUp\Confirmation;

/**
 * Where confirmations are kept between the request that confirms and the requests that act, one for each person and
 * action: a newer confirmation of the same action replaces the older.
 */
interface ConfirmationStore
{
    public function save(Confirmation $confirmation): void;

    public function find(string $user, string $actionDigest): ?Confirmation;

    /**
     * Gives back the confirmation and forgets it in the same step: of two calls at once, from two requests, one only
     * gets it. A store that reads then deletes needs a lock between the two, as `Symfony\LockedStore` puts.
     */
    public function consume(string $user, string $actionDigest): ?Confirmation;
}
