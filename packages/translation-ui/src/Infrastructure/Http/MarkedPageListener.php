<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Infrastructure\Http;

use Closure;
use Phil\TranslationUi\Application\Contract\PageMode;
use Phil\TranslationUi\Application\MarkedSegment;
use Phil\TranslationUi\Application\PageMarks;
use Phil\TranslationUi\Application\TextMarks;
use Phil\TranslationUi\Infrastructure\Html\MarkedHtml;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Writes the links to the translations into the page of a translator, and keeps that page out of every cache. A mark
 * that reached anybody else, through a cache of the application, is removed.
 */
final readonly class MarkedPageListener
{
    /** The bytes of a streamed answer held back at once. */
    private const int STREAM_CHUNK = 8192;

    public function __construct(
        private PageMode $mode,
        private PageMarks $marks,
        private UrlGeneratorInterface $urls,
        private TranslatorInterface $translator,
    ) {
    }

    public function onResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $response = $event->getResponse();
        // `false` for a file or a streamed answer, whose texts are not held here.
        $content = $response->getContent();

        if ([] !== $this->marks->all() && $this->mode->isOn()) {
            // Even without a mark left in it, the page was drawn for a translator.
            $response->headers->set('Cache-Control', 'no-store, private');
            $response->headers->remove('ETag');
            $response->headers->remove('Last-Modified');
        }

        // The mode is asked for any streamed answer, while the session can still be read: its texts are drawn later.
        if ($response instanceof StreamedResponse && $this->mode->isOn() && $this->isText($response)) {
            $this->stripStream($response);
        }

        if (false === $content || !$this->isText($response) || !TextMarks::isIn($content)) {
            return;
        }

        $response->setContent($this->mode->isOn() && $this->isHtml($response) ? $this->linked($content, $event->getRequest()) : TextMarks::strip($content));

        if ($response->headers->has('Content-Length')) {
            $response->headers->set('Content-Length', (string) \strlen((string) $response->getContent()));
        }
    }

    private function linked(string $html, Request $request): string
    {
        // The path alone: a query may hold what should not travel in another address.
        $return = $request->getBaseUrl().$request->getPathInfo();

        return MarkedHtml::link(
            $html,
            $this->marks->all(),
            fn (MarkedSegment $segment): string => $this->urls->generate(Routes::SEGMENT, ['document' => $segment->document, 'language' => $segment->language->value, 'key' => $segment->key, 'return' => $return]),
            fn (string $excerpt): string => $this->translator->trans('mark.label', ['%text%' => $excerpt], 'phil_translation_ui'),
            $this->translator->trans('mark.hidden', [], 'phil_translation_ui'),
        );
    }

    /**
     * Removes the marks of an answer written piece by piece, such as a CSV file: it holds no link.
     */
    private function stripStream(StreamedResponse $response): void
    {
        $write = $response->getCallback();

        if (!$write instanceof Closure) {
            return;
        }

        $response->setCallback(static function () use ($write): void {
            ob_start(new StreamedMarks()(...), self::STREAM_CHUNK);

            try {
                $write();
            } finally {
                ob_end_flush();
            }
        });
    }

    private function isHtml(Response $response): bool
    {
        return str_starts_with($this->type($response), 'text/html');
    }

    /**
     * Whether the answer is a text: the bytes of an image or a PDF may look like a mark by chance, and are never touched.
     * An event stream is sent as it is: each event would wait for the next one.
     */
    private function isText(Response $response): bool
    {
        return 1 === preg_match('~^(?:text/(?!event-stream\b)|application/(?:[a-z0-9.+-]+\+)?(?:json|xml|javascript)\b)~', $this->type($response));
    }

    private function type(Response $response): string
    {
        return strtolower($response->headers->get('Content-Type') ?? 'text/html');
    }
}
