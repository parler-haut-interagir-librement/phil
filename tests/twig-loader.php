<?php

declare(strict_types=1);

use Composer\Autoload\ClassLoader;
use Symfony\Bridge\Twig\Extension\FormExtension;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\UX\TwigComponent\Twig\ComponentTokenParser;
use Symfony\UX\TwigComponent\Twig\PropsTokenParser;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;
use Twig\TwigTest;

/*
 * The Twig environment `phil-dev twigstan` compiles the templates of the monorepo with (`twig.loader` in phil-dev.php).
 *
 * Every package has its own namespace, as its bundle gives it in an application: in a single one, two templates of the
 * same name hide each other and TwigStan stops.
 */
$vendor = dirname(__DIR__).'/vendor';

if (!class_exists(TranslationExtension::class)) {
    $autoloader = require $vendor.'/autoload.php';
    assert($autoloader instanceof ClassLoader);

    // Composer prepends itself: appended instead, TwigStan keeps the Twig and the parser it was installed with.
    $autoloader->unregister();
    $autoloader->register(false);
}

$loader = new FilesystemLoader($vendor.'/symfony/twig-bridge/Resources/views/Form');
$loader->addPath($vendor.'/easycorp/easyadmin-bundle/templates', 'EasyAdmin');

$directories = json_decode((string) getenv('PHIL_DEV_TWIG_PATHS'), true, flags: \JSON_THROW_ON_ERROR);

if (!is_array($directories)) {
    throw new UnexpectedValueException('PHIL_DEV_TWIG_PATHS must be the JSON list of the template directories.');
}

foreach (array_filter($directories, is_string(...)) as $directory) {
    $package = dirname($directory);
    $bundles = glob($package.'/src/*Bundle.php');
    $namespace = [] === $bundles || false === $bundles
        ? 'Phil'.str_replace('-', '', ucwords(basename($package), '-'))
        : basename($bundles[0], 'Bundle.php');

    $loader->addPath($directory, $namespace);
}

$twig = new Environment($loader);
$twig->addExtension(new TranslationExtension());
$twig->addExtension(new FormExtension());
$twig->addTokenParser(new ComponentTokenParser()); // @phpstan-ignore new.internalClass (the extension of UX Twig Component is internal too)
$twig->addTokenParser(new PropsTokenParser()); // @phpstan-ignore new.internalClass (the extension of UX Twig Component is internal too)

// The other functions, filters and tests need the services of an application: any arguments, and a result of type mixed.
$unknown = static fn (mixed $value = null, array $arguments = []): mixed => $arguments[0] ?? $value;
$options = ['is_variadic' => true];
$twig->registerUndefinedFunctionCallback(static fn (string $name): TwigFunction => new TwigFunction($name, $unknown, $options));
$twig->registerUndefinedFilterCallback(static fn (string $name): TwigFilter => new TwigFilter($name, $unknown, $options));
$twig->registerUndefinedTestCallback(static fn (string $name): TwigTest => new TwigTest($name, $unknown, $options));

return $twig;
