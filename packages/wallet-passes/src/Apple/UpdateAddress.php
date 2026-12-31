<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Apple;

use LogicException;
use Phil\WalletPasses\Exception\PassRefused;
use Phil\WalletPasses\Internal\Text;
use SensitiveParameter;

/**
 * Where the phone asks for a newer version of its pass, and the token it proves itself with. The token never changes for
 * a pass already given: `AuthenticationTokens` makes it again for each version.
 */
final readonly class UpdateAddress
{
    public string $webServiceUrl;

    /**
     * @param string $webServiceUrl the HTTPS address the paths of `UpdateService` follow, without `/v1`
     *
     * @throws PassRefused when the address or the token is refused
     */
    public function __construct(
        string $webServiceUrl,
        #[SensitiveParameter]
        public string $token,
    ) {
        // Wallet adds a slash and the path of its request.
        $this->webServiceUrl = rtrim(Text::https($webServiceUrl, 'The address of the update service'), '/');

        if (1 === preg_match('/[?#]/', $this->webServiceUrl)) {
            throw PassRefused::because('The address of the update service has neither a query nor a fragment.');
        }

        if (1 !== preg_match('/^[A-Za-z0-9_-]{16,256}$/D', $token)) {
            throw PassRefused::because('The token of a pass has 16 to 256 letters, digits, hyphens or underscores.');
        }
    }

    /**
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return ['webServiceUrl' => $this->webServiceUrl, 'token' => '(hidden)'];
    }

    /**
     * @return never
     */
    public function __serialize(): array
    {
        throw new LogicException('The token of a pass is not serialized: make it again from its secret.');
    }
}
