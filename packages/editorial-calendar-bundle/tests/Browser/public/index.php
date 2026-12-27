<?php

declare(strict_types=1);

/*
 * The front of the application the browser suite drives: the kernel of the functional suite in its environment
 * `browser`, on its SQLite file. AssetMapper serves the stylesheet; Stimulus and the controller are served from where they
 * are, and a script added to each page starts the controller.
 */

use Phil\EditorialCalendarBundle\Tests\Functional\App\TestKernel;
use Symfony\Component\HttpFoundation\Request;

$root = dirname(__DIR__, 3);
$monorepo = dirname($root, 2);
$kit = $monorepo.'/packages/ux-kit-bundle';
$script = [
    '/controller.js' => $root.'/assets/src/editorial_calendar_controller.js',
    '/stimulus.js' => $kit.'/tests/Browser/node_modules/@hotwired/stimulus/dist/stimulus.js',
][explode('?', is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '')[0]] ?? null;

if (null !== $script) {
    header('Content-Type: text/javascript');
    readfile($script);

    return;
}

require (is_file($monorepo.'/vendor/autoload.php') ? $monorepo : $root).'/vendor/autoload.php';

$kernel = new TestKernel('browser', true);
$kernel->boot();
$request = Request::createFromGlobals();
$response = $kernel->handle($request);

if (str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')) {
    $response->setContent(str_replace('</body>', <<<'HTML'
        <script type="importmap">{"imports": {"@hotwired/stimulus": "/stimulus.js"}}</script>
        <script type="module">
            import { Application } from '@hotwired/stimulus';
            import Calendar from '/controller.js';
            Application.start().register('phil--editorial-calendar-bundle--editorial-calendar', Calendar);
            document.documentElement.dataset.started = 'true';
        </script>
        </body>
        HTML, (string) $response->getContent()));
}

$response->send();
$kernel->terminate($request, $response);
