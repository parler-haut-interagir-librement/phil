<?php

declare(strict_types=1);

/*
 * The three sites of the browser suite, told apart by their port: the application that books, on the kernel of the
 * functional suite in its environment `browser`; the partner it lets frame its pages; and a stranger with the same page.
 * The site that frames has a strict policy of its own: no inline style, no script but the element's.
 */

use Phil\BookingBundle\Tests\Browser\BookingBrowserTest;
use Phil\BookingBundle\Tests\Functional\App\TestKernel;
use Symfony\Component\HttpFoundation\Request;

$root = dirname(__DIR__, 3);
$monorepo = dirname($root, 2);
require (is_file($monorepo.'/vendor/autoload.php') ? $monorepo : $root).'/vendor/autoload.php';

$request = Request::createFromGlobals();
$path = $request->getPathInfo();

if (BookingBrowserTest::SITE !== $request->getSchemeAndHttpHost()) {
    header("Content-Security-Policy: default-src 'none'; style-src 'self'; script-src ".BookingBrowserTest::SITE.'; frame-src '.BookingBrowserTest::SITE);
    $address = BookingBrowserTest::SITE.'/booking/consultation';
    $source = '/script' === $path ? 'javascript:document.title=1' : $address;
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>Partner</title><script src="'.BookingBrowserTest::SITE.'/bundles/philbooking/embed.js" defer></script></head><body><main><h1>Partner</h1><phil-booking src="'.$source.'" label="Book a consultation"><a href="'.$address.'">Book</a></phil-booking></main></body></html>';

    return;
}

$asset = $root.'/public/'.basename($path);

if (str_starts_with($path, '/bundles/philbooking/') && is_file($asset)) {
    header('Content-Type: '.(str_ends_with($asset, '.css') ? 'text/css' : 'text/javascript'));
    readfile($asset);

    return;
}

$kernel = new TestKernel(TestKernel::BROWSER, true);
$kernel->boot();
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);
