<?php

declare(strict_types=1);

namespace Phil\Bench\Report;

use Phil\Bench\Exception\InvalidSetting;

/**
 * Where timings were measured: they only compare with those of the same machine, PHP version and settings.
 */
final readonly class Environment
{
    /** Names the machine: a container has a new host name each time it starts. */
    public const string MACHINE_VARIABLE = 'PHIL_BENCH_MACHINE';

    /**
     * @param string $machine     letters, digits, dots, dashes and underscores: the baseline file has it in its name
     * @param string $description the system, the PHP version and the settings
     * @param string $settings    a fingerprint of the settings, empty without any: the baseline file has it in its name
     */
    public function __construct(public string $machine, public string $description, public string $settings = '')
    {
    }

    /**
     * @param array<string, string> $ini the settings given to the processes
     */
    public static function current(array $ini = []): self
    {
        ksort($ini);
        $name = (string) getenv(self::MACHINE_VARIABLE);

        if ('' === $name) {
            // Hashed: a report is made to be shared, and a host name often holds the name of a person.
            $name = substr(hash('sha256', php_uname('n')), 0, 12);
        } elseif (1 !== preg_match('/^[\w.-]+$/D', $name)) {
            throw new InvalidSetting(\sprintf('%s holds letters, digits, dots, dashes and underscores, "%s" given.', self::MACHINE_VARIABLE, $name));
        }

        $settings = implode(', ', array_map(static fn (string $setting, string $value): string => $setting.'='.$value, array_keys($ini), $ini));
        $system = php_uname('s').' '.php_uname('m').', PHP '.\PHP_VERSION;

        return '' === $settings
            ? new self($name, $system)
            : new self($name, $system.', '.$settings, substr(hash('sha256', $settings), 0, 12));
    }
}
