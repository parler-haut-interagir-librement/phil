<?php

declare(strict_types=1);

namespace Phil\McpBundle\Domain;

/**
 * Who calls a tool: the API token or the OAuth access token that authenticated the request, or the operator of a local
 * server over STDIO.
 */
final readonly class Caller
{
    /**
     * @param list<string> $scopes the scopes the token holds
     * @param string|null  $owner  the account the token acts for, who approves its calls on the page of the approvals
     */
    public function __construct(
        public string $id,
        public array $scopes,
        public ?string $owner = null,
    ) {
    }

    public function holds(string $scope): bool
    {
        return \in_array($scope, $this->scopes, true);
    }
}
