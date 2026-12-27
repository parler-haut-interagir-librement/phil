<?php

declare(strict_types=1);

/*
 * The front of the application the browser suite drives: the kernel of the functional suite in its environment
 * `browser`, on its SQLite file, and the stylesheet the layout of the kit asks for.
 */

use Phil\SpeakersBundle\Tests\Functional\App\TestKernel;
use Symfony\Component\HttpFoundation\Request;

$root = dirname(__DIR__, 3);
$monorepo = dirname($root, 2);

if ('/phil-ux/phil-ux.css' === explode('?', is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '')[0]) {
    header('Content-Type: text/css');
    readfile($monorepo.'/packages/ux-css/dist/phil-ux.css');

    return;
}

require (is_file($monorepo.'/vendor/autoload.php') ? $monorepo : $root).'/vendor/autoload.php';

// Zoé, registered to the talks, is signed in: Chrome sends no password that no answer asked for.
$_SERVER = ['PHP_AUTH_USER' => 'zoe', 'PHP_AUTH_PW' => 'unused'] + $_SERVER;

$kernel = new TestKernel('browser', true);
$kernel->boot();
$request = Request::createFromGlobals();
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);
