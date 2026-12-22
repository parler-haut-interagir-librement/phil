<?php

declare(strict_types=1);

/*
 * The query budgets of the list pages use the QueryBudget of phil/dev-tools 0.9. Until the monorepo requires that
 * version, this directory holds a copy of it, loaded only when Composer finds none: it goes with the upgrade, with the
 * lines of tests/bootstrap.php and phpstan.neon that load it.
 */
spl_autoload_register(static function (string $class): void {
    $namespace = 'Phil\\DevTools\\Testing\\';
    $file = __DIR__.'/'.str_replace('\\', '/', substr($class, strlen($namespace))).'.php';

    if (str_starts_with($class, $namespace) && is_file($file)) {
        require $file;
    }
});
