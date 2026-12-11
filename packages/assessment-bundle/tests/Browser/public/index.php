<?php

declare(strict_types=1);

/*
 * The front of the application the browser suite drives: the kernel of the functional suite in its environment
 * `browser`, on its SQLite file, with PHP's own sessions and HTTP Basic. The kernel runs in debug, so that a template
 * changed since the last run is compiled again rather than served from a stale cache.
 */

use Phil\AssessmentBundle\Tests\Functional\App\TestKernel;
use Symfony\Component\HttpFoundation\Request;

$root = dirname(__DIR__, 3);
$monorepo = dirname($root, 2);
require (is_file($monorepo.'/vendor/autoload.php') ? $monorepo : $root).'/vendor/autoload.php';

$kernel = new TestKernel('browser', true);
$kernel->boot();
$request = Request::createFromGlobals();
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);
