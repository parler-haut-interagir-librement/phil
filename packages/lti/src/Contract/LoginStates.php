<?php

declare(strict_types=1);

namespace Phil\Lti\Contract;

use Phil\Lti\Security\LoginState;

/**
 * The login states of the tool. A state is taken once, by the browser that started its login: the second launch with
 * the same state finds nothing, and neither does a launch whose browser binding is not the one of the state.
 */
interface LoginStates
{
    public function save(LoginState $state): void;

    /**
     * The state, removed in the same step, or null when it is unknown, already taken, expired or bound to another
     * browser. A binding that does not match leaves the state for the browser that holds the right one.
     */
    public function take(string $state, string $browserBinding): ?LoginState;
}
