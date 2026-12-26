<?php

declare(strict_types=1);

/*
 * The front of the application the browser suite drives: the kernel of the functional suite in its environment
 * `browser`, the scripts and the style sheets of the package, phil-ux, and Stimulus from the browser suite of the kit
 * when `npm ci` installed it there. The page is served under a strict Content Security Policy.
 *
 * A cookie `broken` makes the preview fail as a server or a session would.
 */

use Phil\ThemeBuilder\Tests\Functional\App\TestKernel;
use Phil\ThemeBuilder\Tests\Unit\PhilUx;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

$root = dirname(__DIR__, 3);
$monorepo = dirname($root, 2);
require (is_file($monorepo.'/vendor/autoload.php') ? $monorepo : $root).'/vendor/autoload.php';

$assets = [
    '/assets/app.js' => __DIR__.'/app.js',
    '/assets/stimulus.js' => dirname($root).'/ux-kit-bundle/tests/Browser/node_modules/@hotwired/stimulus/dist/stimulus.js',
    '/assets/color-input_controller.js' => $root.'/assets/src/color-input_controller.js',
    '/assets/preview_controller.js' => $root.'/assets/src/preview_controller.js',
    '/assets/lib/oklch.js' => $root.'/assets/src/lib/oklch.js',
    '/assets/theme-builder.css' => $root.'/assets/styles/theme-builder.css',
    '/assets/phil-ux.css' => dirname(PhilUx::paths()[0], 3).'/dist/phil-ux.css',
];
$request = Request::createFromGlobals();
$path = $request->getPathInfo();

if (isset($assets[$path])) {
    $response = is_file($assets[$path])
        ? new Response((string) file_get_contents($assets[$path]), Response::HTTP_OK, ['Content-Type' => str_ends_with($path, '.js') ? 'text/javascript' : 'text/css'])
        : new Response('', Response::HTTP_NOT_FOUND);
    $response->send();

    return;
}

$isResult = str_ends_with($path, '/result');

if ($isResult && 'error' === $request->cookies->get('broken')) {
    new Response('', Response::HTTP_INTERNAL_SERVER_ERROR)->send();

    return;
}

if ($isResult && 'session' === $request->cookies->get('broken')) {
    new Response('', Response::HTTP_FOUND, ['Location' => '/admin/theme/'])->send();

    return;
}

$kernel = new TestKernel('browser', true);
$response = $kernel->handle($request);
$response->headers->set('Content-Security-Policy', "default-src 'none'; style-src 'self'; script-src 'self' 'nonce-test'; connect-src 'self'; form-action 'self'; base-uri 'none'");
$response->send();
$kernel->terminate($request, $response);
