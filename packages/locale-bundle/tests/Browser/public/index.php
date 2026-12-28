<?php

declare(strict_types=1);

/*
 * The front of the application the browser suite drives: the kernel of the functional suite in its environment
 * `browser`, or `domains` on the hosts `fr.localhost` and `en.localhost`, dressed by phil-ux.
 */

use Phil\LocaleBundle\Tests\Functional\App\TestKernel;
use Symfony\Component\HttpFoundation\Request;

$root = dirname(__DIR__, 3);
$monorepo = dirname($root, 2);
require (is_file($monorepo.'/vendor/autoload.php') ? $monorepo : $root).'/vendor/autoload.php';

$request = Request::createFromGlobals();

if ('/phil-ux.css' === $request->getPathInfo()) {
    header('Content-Type: text/css');
    readfile($monorepo.'/packages/ux-css/dist/phil-ux.css');

    return;
}

$kernel = new TestKernel('localhost' === $request->getHost() ? 'browser' : 'domains', false);
$kernel->boot();
$response = $kernel->handle($request);

if (!$request->query->has('bare')) {
    $response->setContent(str_replace('</head>', '<link rel="stylesheet" href="/phil-ux.css"><meta name="viewport" content="width=device-width"></head>', (string) $response->getContent()));
}

$response->send();
$kernel->terminate($request, $response);
