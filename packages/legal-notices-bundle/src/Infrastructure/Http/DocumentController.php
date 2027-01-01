<?php

declare(strict_types=1);

namespace Phil\LegalNoticesBundle\Infrastructure\Http;

use DateTimeImmutable;
use Phil\LegalNotices\DocumentHistory;
use Phil\LegalNotices\DocumentType;
use Phil\LegalNotices\DurationWords;
use Phil\LegalNotices\LegalDocumentVersion;
use Phil\LegalNotices\LegalNotices;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Twig\Environment;

/**
 * The public pages of a document: the version in force at its own address, each version the public sees at an address
 * that never changes, and the history of the versions. The privacy policy also lists the retention periods and the
 * consent categories, unless the configuration leaves them to its body.
 *
 * @phpstan-type Moments array{now: DateTimeImmutable, in_force: LegalDocumentVersion|null, upcoming: LegalDocumentVersion|null}
 */
final readonly class DocumentController
{
    public const string ROUTE_PREFIX = 'phil_legal_notices_';

    /** The longest the page in force and the history are cached: until the next version takes effect when it is sooner. */
    public const string CURRENT_CACHE = 'max-age=300, public';

    /** The longest the page of a version is cached, bounded the same way. */
    public const string VERSION_CACHE = 'max-age=3600, public';

    private const int CURRENT_SECONDS = 300;

    private const int VERSION_SECONDS = 3600;

    public function __construct(
        private LegalNotices $notices,
        private Environment $twig,
        private ClockInterface $clock,
        private string $layout,
        private bool $retentionSection = true,
        private bool $consentSection = true,
    ) {
    }

    /**
     * The name of a route of a document: its page (`''`), its `history` or a `version`.
     */
    public static function route(DocumentType $type, string $page = ''): string
    {
        return self::ROUTE_PREFIX.$type->value.('' === $page ? '' : '_'.$page);
    }

    public function current(Request $request, string $type): Response
    {
        $moments = $this->moments($this->notices->history($this->type($type)));
        $version = $moments['in_force'] ?? throw new NotFoundHttpException('The document has no version in force.');

        return $this->show($request, $version, $moments, self::CURRENT_SECONDS);
    }

    public function version(Request $request, string $type, int $number): Response
    {
        $history = $this->notices->history($this->type($type));
        $version = $history->find($number) ?? throw new NotFoundHttpException('No such version.');

        return $this->show($request, $version, $this->moments($history), self::VERSION_SECONDS);
    }

    public function history(Request $request, string $type): Response
    {
        $history = $this->notices->history($this->type($type));

        if ([] === $history->publicVersions()) {
            throw new NotFoundHttpException('The document has no version yet.');
        }

        return $this->render($request, 'history', ['type' => $history->type, 'versions' => $history->publicVersions()], $this->moments($history), self::CURRENT_SECONDS);
    }

    /**
     * @param Moments $moments
     */
    private function show(Request $request, LegalDocumentVersion $version, array $moments, int $seconds): Response
    {
        $locale = $request->getLocale();
        $privacy = DocumentType::PrivacyPolicy === $version->type;

        return $this->render($request, 'document', [
            'type' => $version->type,
            'version' => $version,
            'html' => $this->notices->render($version, $locale),
            'summary' => $version->summary($locale, $request->getDefaultLocale()),
            'retention' => $privacy && $this->retentionSection ? $this->retention($locale) : [],
            'consent' => $privacy && $this->consentSection ? $this->consent($locale, $request->getDefaultLocale()) : [],
        ], $moments, $seconds);
    }

    /**
     * @return Moments
     */
    private function moments(DocumentHistory $history): array
    {
        $now = $this->clock->now();

        return ['now' => $now, 'in_force' => $history->inForce($now), 'upcoming' => $history->upcoming($now)];
    }

    /**
     * How long a page is cached: until the next version takes effect at most, when what it says changes.
     *
     * @param Moments $moments
     */
    private function maxAge(int $seconds, array $moments): int
    {
        $upcoming = $moments['upcoming'];

        return $upcoming instanceof LegalDocumentVersion ? min($seconds, $upcoming->effectiveAt->getTimestamp() - $moments['now']->getTimestamp()) : $seconds;
    }

    /**
     * @return list<array{label: string, period: string}>
     */
    private function retention(string $locale): array
    {
        $rows = [];

        foreach ($this->notices->retention() as $duration) {
            $rows[] = ['label' => $duration->label($locale), 'period' => DurationWords::describe($duration, $locale)];
        }

        return $rows;
    }

    /**
     * @return list<array{label: string, description: string|null, necessary: bool, cookies: list<string>}>
     */
    private function consent(string $locale, string $fallback): array
    {
        $rows = [];

        foreach ($this->notices->consent() as $category) {
            $rows[] = ['label' => $category->label($locale, $fallback), 'description' => $category->description($locale, $fallback), 'necessary' => $category->necessary, 'cookies' => $category->cookies];
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $context
     * @param Moments              $moments
     */
    private function render(Request $request, string $template, array $context, array $moments, int $seconds): Response
    {
        return new Response(
            $this->twig->render('@PhilLegalNotices/'.$template.'.html.twig', $context + $moments + ['layout' => $this->layout]),
            Response::HTTP_OK,
            ['Cache-Control' => \sprintf('max-age=%d, public', $this->maxAge($seconds, $moments)), 'Content-Language' => str_replace('_', '-', $request->getLocale())],
        );
    }

    private function type(string $type): DocumentType
    {
        return DocumentType::tryFrom($type) ?? throw new NotFoundHttpException('No such document.');
    }
}
