<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Browser\App;

use Phil\EditLockBundle\Infrastructure\Http\ClientConfig;
use Phil\Ujo\Document;
use Phil\WikiBundle\Application\Pages;
use Phil\WikiBundle\Application\Revisions;
use Phil\WikiBundle\Integration\EditLock\WikiBlockStore;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A wiki page open in the block editor with the collaboration controller around it, `/?page=…&writer=ann`; what its
 * draft holds; and the events of the hub.
 */
final readonly class Site
{
    public function __construct(
        private Pages $pages,
        private Revisions $revisions,
        private WikiBlockStore $store,
        private ClientConfig $config,
    ) {
    }

    /** Creates a page from the blocks posted as UJO JSON. */
    public function create(Request $request): Response
    {
        return new Response($this->pages->create('wiki', 'ann', 'Page '.bin2hex(random_bytes(4)), Document::fromArray($request->toArray()))->id());
    }

    public function draft(Request $request): JsonResponse
    {
        return JsonResponse::fromJsonString($this->content($request));
    }

    public function page(Request $request): Response
    {
        $writer = $request->query->getString('writer');
        $resource = $this->store->resource($request->query->getString('page'));
        $config = ['hub' => Hub::url($resource), 'locale' => 'en'] + $this->config->for($resource, Writers::named($writer));
        $document = $this->content($request);
        $attribute = static fn (mixed $value): string => htmlspecialchars(\is_string($value) ? $value : json_encode($value, \JSON_THROW_ON_ERROR), \ENT_QUOTES);

        $response = new Response(<<<HTML
            <!doctype html>
            <html lang="en">
            <head>
                <meta charset="utf-8">
                <title>{$attribute($writer)}</title>
                <link rel="stylesheet" href="/editor/styles/block-editor.css">
                <link rel="stylesheet" href="/lock/styles/edit-lock.css">
                <script type="importmap">{"imports": {"@hotwired/stimulus": "/stimulus/stimulus.js"}}</script>
                <script type="module">
                    import { Application } from '@hotwired/stimulus';
                    import Collaboration from '/lock/src/collaboration_controller.js';
                    import Editor from '/editor/src/editor_controller.js';

                    window.application = Application.start();
                    window.application.register('phil--block-editor-bundle--editor', Editor);
                    window.application.register('phil--edit-lock-bundle--collaboration', Collaboration);
                </script>
            </head>
            <body>
                <form data-controller="phil--edit-lock-bundle--collaboration" data-phil--edit-lock-bundle--collaboration-config-value="{$attribute($config)}">
                    <div class="phil-block-editor" data-controller="phil--block-editor-bundle--editor" data-phil--block-editor-bundle--editor-config-value="{}">
                        <input type="hidden" name="body" data-phil--block-editor-bundle--editor-target="input" value="{$attribute($document)}">
                    </div>
                    <aside data-phil--edit-lock-bundle--collaboration-target="presence"></aside>
                    <p id="status" data-phil--edit-lock-bundle--collaboration-target="status" role="status"></p>
                </form>
            </body>
            </html>
            HTML);
        $response->headers->setCookie(Cookie::create('writer', $writer));

        return $response;
    }

    public function hub(Request $request): StreamedResponse
    {
        $file = Hub::file($request->query->getString('topic'));
        touch($file);
        $position = $request->headers->get('Last-Event-ID') ?? filesize($file);

        return new StreamedResponse(static function () use ($file, $position): void {
            $handle = fopen($file, 'r');

            if (false === $handle) {
                return;
            }

            fseek($handle, (int) $position);
            // The position first, for the next connection to start from; short, since a connection the server took behind
            // this one waits for its end.
            echo "retry: 10\nid: ".$position."\n\n";

            for ($turn = 0; $turn < 100 && 0 === connection_aborted(); ++$turn) {
                while (false !== ($line = fgets($handle))) {
                    foreach (explode("\n", (string) base64_decode($line, true)) as $data) {
                        echo 'data: '.$data."\n";
                    }

                    echo 'id: '.ftell($handle)."\n\n";
                }

                // A comment, so that a page gone is noticed and its worker freed.
                echo ":\n\n";
                @ob_flush();
                flush();
                usleep(20_000);
                fseek($handle, 0, \SEEK_CUR);
            }
        }, headers: ['Content-Type' => 'text/event-stream', 'Cache-Control' => 'no-store']);
    }

    private function content(Request $request): string
    {
        return $this->revisions->history($request->query->getString('page'), limit: 1)[0]->content();
    }
}
