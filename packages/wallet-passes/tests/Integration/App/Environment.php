<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Tests\Integration\App;

use Phil\WalletPasses\Tests\Unit\Fixture\Authority;
use Symfony\Component\Filesystem\Filesystem;

/**
 * The variables of the example, their certificate, key and account made for one test, and its directory.
 */
final readonly class Environment
{
    public string $directory;

    private function __construct(
        private Authority $authority,
        /** @var array<string, string> */
        private array $variables,
    ) {
        $this->directory = sys_get_temp_dir().'/phil-wallet-example-'.bin2hex(random_bytes(8));
    }

    public static function make(): self
    {
        $authority = Authority::make();
        [$certificate, $key] = $authority->passType();
        $variables = [
            'WALLET_CERTIFICATE' => base64_encode($certificate),
            'WALLET_PRIVATE_KEY' => base64_encode($key),
            'WALLET_INTERMEDIATE_PATH' => $authority->path,
            'WALLET_PASS_TYPE' => Authority::TYPE,
            'WALLET_TEAM' => Authority::TEAM,
            'WALLET_TOKEN_SECRET' => bin2hex(random_bytes(32)),
            'GOOGLE_WALLET_ACCOUNT' => base64_encode(Authority::serviceAccount()[0]),
        ];

        foreach ($variables as $name => $value) {
            $_ENV[$name] = $value;
        }

        return new self($authority, $variables);
    }

    public function remove(): void
    {
        $this->authority->remove();
        new Filesystem()->remove($this->directory);

        foreach (array_keys($this->variables) as $name) {
            unset($_ENV[$name]);
        }
    }
}
