<?php

declare(strict_types=1);

/*
 * The front of the application the browser suite drives: the kernel of the functional suite in its environment
 * `browser`, on its SQLite file. The page of the form loads Stimulus, Turbo and the controller of the bundle by an
 * import map. The cookie `headers` adds the headers of a server that is badly set, as `{"/path": {"Name": "value"}}`.
 */

use Phil\LivePreviewBundle\Tests\Functional\App\TestKernel;
use Symfony\Component\HttpFoundation\Request;

$root = dirname(__DIR__, 3);
$monorepo = dirname($root, 2);
require (is_file($monorepo.'/vendor/autoload.php') ? $monorepo : $root).'/vendor/autoload.php';

$request = Request::createFromGlobals();
$path = $request->getPathInfo();
$files = [
    '/assets/stimulus.js' => (string) getenv('PHIL_STIMULUS_JS'),
    '/assets/turbo.js' => (string) getenv('PHIL_TURBO_JS'),
    '/assets/live-preview.css' => $root.'/assets/styles/live-preview.css',
    '/assets/phil-ux.css' => $monorepo.'/packages/ux-css/dist/phil-ux.css',
    '/assets/bundle/live_preview_controller.js' => $root.'/assets/src/live_preview_controller.js',
];

foreach (['client', 'diagnosis', 'document', 'fields'] as $module) {
    $files['/assets/bundle/lib/'.$module.'.js'] = $root.'/assets/src/lib/'.$module.'.js';
}

if (isset($files[$path])) {
    header('Content-Type: '.(str_ends_with($path, '.css') ? 'text/css' : 'text/javascript'));
    readfile($files[$path]);

    return;
}

// A page of another site, embedded in a preview: a click takes the whole window, then the one that opened it.
if ('/elsewhere' === $path) {
    header('Content-Type: text/html');
    echo $request->query->has('taken')
        ? '<!doctype html><title>Taken</title><script>if (window.opener) { opener.location = "/elsewhere?login"; }</script>'
        : '<!doctype html><button onclick="top.location = \'/elsewhere?taken\'">Play</button>';

    return;
}

$kernel = new TestKernel('browser', false);
$kernel->boot();
$response = $kernel->handle($request);
$headers = json_decode($request->cookies->getString('headers', '{}'), true);

foreach (is_array($headers) && is_array($headers[$path] ?? null) ? $headers[$path] : [] as $name => $value) {
    $response->headers->set((string) $name, is_string($value) ? $value : null);
}

if (str_starts_with($path, '/admin/articles')) {
    // The application may have loaded Turbo before the panel does: `?turbo` says so.
    $turbo = $request->query->has('turbo') ? "import '@hotwired/turbo';" : '';
    $script = <<<HTML
        <link rel="stylesheet" href="/assets/phil-ux.css">
        <link rel="stylesheet" href="/assets/live-preview.css">
        <script type="importmap">{"imports": {"@hotwired/stimulus": "/assets/stimulus.js", "@hotwired/turbo": "/assets/turbo.js"}}</script>
        <script type="module">
            {$turbo}
            import { Application } from '@hotwired/stimulus';
            import LivePreview from '/assets/bundle/live_preview_controller.js';
            window.previews = 0;
            document.addEventListener('phil--live-preview-bundle--live-preview:rendered', () => { window.previews += 1; });
            const application = Application.start();
            application.register('phil--live-preview-bundle--live-preview', LivePreview);
        </script>
        HTML;
    $response->setContent(str_replace('</head>', $script.'</head>', (string) $response->getContent()));
}

$response->send();
$kernel->terminate($request, $response);
