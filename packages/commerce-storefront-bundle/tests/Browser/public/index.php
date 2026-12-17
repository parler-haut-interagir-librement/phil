<?php

declare(strict_types=1);

/*
 * The front of the application the browser suite drives: the kernel of the functional suite, on its SQLite file, which
 * keeps the carts between two requests, each a process of its own. The browser's own Sec-Fetch-Site header vouches for
 * its forms; the built-in server passes it through.
 */

use Phil\CommerceStorefrontBundle\Tests\Functional\App\TestKernel;
use Symfony\Component\HttpFoundation\Request;

$root = dirname(__DIR__, 3);
$monorepo = dirname($root, 2);
require (is_file($monorepo.'/vendor/autoload.php') ? $monorepo : $root).'/vendor/autoload.php';

$kernel = new TestKernel('test', false);
$kernel->boot();
$request = Request::createFromGlobals();
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);
