<?php

declare(strict_types=1);

namespace Phil\ContentTransferBundle\Infrastructure\DependencyInjection;

use Phil\ContentTransfer\Rules;
use Phil\ContentTransfer\Strategy;

/**
 * The import rules of the configuration, built when the container first needs them.
 */
final class ConfiguredRules
{
    private function __construct()
    {
    }

    /**
     * @param array<string, string> $kinds the strategy of each kind, by the value of `Strategy`
     */
    public static function create(string $default, array $kinds, bool $keepExisting): Rules
    {
        $rules = Rules::defaults(Strategy::from($default))->keepingExisting($keepExisting);

        foreach ($kinds as $kind => $strategy) {
            $rules = $rules->withKind($kind, Strategy::from($strategy));
        }

        return $rules;
    }
}
