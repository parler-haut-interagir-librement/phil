<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp\Symfony;

use Override;
use Phil\Webauthn\Base64Url;
use Phil\WebauthnStepUp\Contract\StoreScope;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * A random secret made at the first use and kept in the Symfony session. The identifier of the session would not do: it
 * changes each time the session migrates. Signing out, which invalidates the session, puts what the store kept under the
 * secret out of reach.
 */
final readonly class SessionScope implements StoreScope
{
    private const string ATTRIBUTE = '_phil_webauthn_step_up.scope';

    public function __construct(
        private RequestStack $requests,
    ) {
    }

    #[Override]
    public function current(): string
    {
        $session = $this->requests->getSession();
        $scope = $session->get(self::ATTRIBUTE);

        if (!\is_string($scope) || '' === $scope) {
            $scope = Base64Url::encode(random_bytes(32));
            $session->set(self::ATTRIBUTE, $scope);
        }

        return $scope;
    }
}
