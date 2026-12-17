<?php

declare(strict_types=1);

/*
 * The front of the page the browser suite drives: the scanner field and two codes of the functional application,
 * the bundle's Stimulus controller, and Stimulus itself from the kit's browser suite when `npm ci` installed it there.
 * The built-in server sends every request here.
 */

use Phil\BarcodeBundle\Tests\Functional\App\TestKernel;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

$root = dirname(__DIR__, 3);
$monorepo = dirname($root, 2);
require (is_file($monorepo.'/vendor/autoload.php') ? $monorepo : $root).'/vendor/autoload.php';

$scripts = [
    '/assets/stimulus.js' => $monorepo.'/../phil/packages/ux-kit-bundle/tests/Browser/node_modules/@hotwired/stimulus/dist/stimulus.js',
    '/assets/scanner_controller.js' => $root.'/assets/src/scanner_controller.js',
    '/assets/scanner.js' => $root.'/assets/src/scanner.js',
];
$request = Request::createFromGlobals();
$path = $request->getPathInfo();

if (isset($scripts[$path])) {
    $response = is_file($scripts[$path])
        ? new Response((string) file_get_contents($scripts[$path]), Response::HTTP_OK, ['Content-Type' => 'text/javascript'])
        : new Response('', Response::HTTP_NOT_FOUND);
    $response->send();

    return;
}

$kernel = new TestKernel('test', false);
$kernel->boot();
$twig = $kernel->getContainer()->get('test.twig');
assert($twig instanceof Environment);

$body = $twig->render('page.html.twig');
$stimulus = is_file($scripts['/assets/stimulus.js']);
$html = '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
    .'<title>Barcodes</title><style>body{margin:1rem;font-family:sans-serif}svg{max-width:100%;height:auto}</style>'
    .($stimulus ? '<script type="importmap">{"imports":{"@hotwired/stimulus":"/assets/stimulus.js"}}</script>'
        .'<script type="module">import { Application } from "@hotwired/stimulus"; import Scanner from "/assets/scanner_controller.js";'
        .' const application = Application.start(); application.register("phil--barcode-bundle--scanner", Scanner); document.documentElement.dataset.stimulus = "started";</script>' : '')
    .'</head><body><main><h1>Barcodes</h1><form>'.$body.'</form></main></body></html>';

new Response($html, Response::HTTP_OK, ['Content-Type' => 'text/html; charset=UTF-8'])->send();
$kernel->shutdown();
