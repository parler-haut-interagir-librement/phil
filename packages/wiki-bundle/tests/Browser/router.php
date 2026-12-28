<?php

declare(strict_types=1);

/*
 * The router of PHP's built-in server for the browser suite: the scripts and the stylesheets from the packages
 * beside this one, everything else from the test kernel.
 */

use Phil\WikiBundle\Tests\Browser\App\TestKernel;
use Symfony\Component\HttpFoundation\Request;

$uri = $_SERVER['REQUEST_URI'] ?? '/';
assert(is_string($uri));
$path = explode('/', explode('?', $uri)[0], 3);
$directory = match ($path[1]) {
    'stimulus' => __DIR__.'/node_modules/@hotwired/stimulus/dist',
    'editor' => dirname(__DIR__, 3).'/block-editor-bundle/assets',
    'lock' => dirname(__DIR__, 3).'/edit-lock-bundle/assets',
    default => null,
};

if (null !== $directory) {
    header('Content-Type: '.(str_ends_with($path[2], '.css') ? 'text/css' : 'text/javascript'));
    readfile($directory.'/'.$path[2]);

    return;
}

require getenv('PHIL_WIKI_BROWSER_AUTOLOAD');

$request = Request::createFromGlobals();
$kernel = new TestKernel('browser', false);
$kernel->install();
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);
