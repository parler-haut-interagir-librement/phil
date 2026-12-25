<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Unit\Infrastructure\Security\Fixture;

use Override;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Core\User\InMemoryUserProvider;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\RememberMe\AbstractRememberMeHandler;
use Symfony\Component\Security\Http\RememberMe\RememberMeDetails;

/**
 * Writes `series:token` in its cookie, renews it as `series:renewed` when asked to, and keeps the values it was given.
 */
final class RecordingRememberMeHandler extends AbstractRememberMeHandler
{
    /** @var list<string> */
    public array $consumed = [];

    public bool $renews = false;

    public function __construct(RequestStack $requests, private readonly string $account = 'ana')
    {
        parent::__construct(new InMemoryUserProvider([$account => []]), $requests);
    }

    #[Override]
    public function createRememberMeCookie(UserInterface $user): void
    {
        $this->createCookie(new RememberMeDetails($user->getUserIdentifier(), 2_000_000_000, 'series:token'));
    }

    #[Override]
    protected function processRememberMe(RememberMeDetails $rememberMeDetails, UserInterface $user): void
    {
        $this->consumed[] = $rememberMeDetails->getValue();

        if ($this->renews) {
            $this->createCookie($rememberMeDetails->withValue('series:renewed'));
        }
    }

    public function user(): UserInterface
    {
        return new InMemoryUser($this->account, null);
    }
}
