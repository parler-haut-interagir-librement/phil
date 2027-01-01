<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Infrastructure\Export;

use Override;
use Phil\AuditBundle\Application\Exception\ExportFailed;
use Phil\AuditBundle\Domain\Contract\FactExporter;
use Phil\AuditBundle\Domain\Export\ExportedFact;
use Phil\Url\Exception\InvalidUrl;
use Phil\Url\Url;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Facts sent as OpenTelemetry log records to a collector, by OTLP over HTTP in its JSON encoding: one request per
 * batch to the collector's logs endpoint, such as `https://collector.internal:4318/v1/logs`. Each record's body is
 * the action — the kind of row when it has none —, its time the row's instant, and its attributes the facts, under
 * `phil.audit.*`; the resource names the service. A status other than 2xx, or no answer, fails the batch.
 *
 * Records the collector rejects while it answers 2xx are logged and never sent again, as OTLP asks: a record always
 * rejected would hold its segment for good.
 *
 * The endpoint is read by `phil/url`, as a browser reads it: `http` or `https`, a host name of two labels at least, or
 * `localhost` for a collector beside the application; an address with credentials, an IP address or a single name is
 * refused as the exporter is built. Redirects are never followed: a collector that answers `3xx` fails the batch,
 * so that the facts and the headers — an authorization among them — never reach another host.
 */
final readonly class OtlpLogExporter implements FactExporter
{
    /** The scope the records are emitted by. */
    public const string SCOPE = 'phil/audit-bundle';

    /** OpenTelemetry's severity number of INFO. */
    private const int INFO = 9;

    /** What the log keeps of the reason a collector gives, in columns. */
    private const int REASON_WIDTH = 200;

    /** The collector's logs endpoint, as `phil/url` writes it. */
    private string $endpoint;

    /**
     * @param array<string, string> $headers sent with every request, such as an authorization the collector asks for
     *
     * @throws InvalidUrl when the endpoint is not an address `phil/url` accepts
     */
    public function __construct(
        private HttpClientInterface $client,
        string $endpoint,
        private string $serviceName,
        private array $headers = [],
        private float $timeout = 10.0,
        private ?LoggerInterface $logger = null,
    ) {
        $this->endpoint = self::endpoint($endpoint)->toString();
    }

    /**
     * The endpoint as the exporter reads it, `localhost` allowed.
     *
     * @throws InvalidUrl when the endpoint is not an address `phil/url` accepts
     */
    public static function endpoint(string $endpoint): Url
    {
        return Url::fromString($endpoint, allowLocalhost: true);
    }

    #[Override]
    public function export(array $facts): void
    {
        try {
            $response = $this->client->request('POST', $this->endpoint, [
                'headers' => ['Content-Type' => 'application/json'] + $this->headers,
                'body' => json_encode($this->body($facts), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE),
                'timeout' => $this->timeout,
                'max_redirects' => 0,
            ]);
            $status = $response->getStatusCode();
        } catch (ExceptionInterface $exception) {
            throw ExportFailed::because(\sprintf('%d fact(s) could not be sent to the collector: %s', \count($facts), $exception->getMessage()), $exception);
        }

        if ($status < 200 || $status > 299) {
            throw ExportFailed::because(\sprintf('The collector answered %d to %d fact(s).', $status, \count($facts)));
        }

        $this->logPartialSuccess($response, $facts);
    }

    /**
     * The request body: one resource, one scope, a record per fact.
     *
     * @param list<ExportedFact> $facts
     *
     * @return array{resourceLogs: list<array<string, mixed>>}
     */
    public function body(array $facts): array
    {
        return ['resourceLogs' => [[
            'resource' => ['attributes' => [$this->attribute('service.name', $this->serviceName)]],
            'scopeLogs' => [[
                'scope' => ['name' => self::SCOPE],
                'logRecords' => array_map($this->record(...), $facts),
            ]],
        ]]];
    }

    /**
     * @param list<ExportedFact> $facts
     */
    private function logPartialSuccess(ResponseInterface $response, array $facts): void
    {
        if (!$this->logger instanceof LoggerInterface || [] === $facts) {
            return;
        }

        $context = [
            'segment' => $facts[0]->segment,
            'first' => $facts[0]->sequence,
            'last' => $facts[\count($facts) - 1]->sequence,
            'sent' => \count($facts),
        ];

        try {
            $answer = json_decode($response->getContent(false), true);
        } catch (ExceptionInterface) {
            $this->logger->warning('The answer of the collector could not be read; the audit facts are taken as received.', $context);

            return;
        }

        $partial = \is_array($answer) ? $answer['partialSuccess'] ?? null : null;

        if (!\is_array($partial)) {
            return;
        }

        // OTLP writes a 64-bit integer as text in JSON; some collectors write a number.
        $count = $partial['rejectedLogRecords'] ?? 0;
        $rejected = \is_int($count) || \is_string($count) ? max(0, (int) $count) : 0;
        $message = $partial['errorMessage'] ?? '';
        $reason = \is_string($message) ? mb_strimwidth((string) preg_replace('/\p{C}+/u', ' ', $message), 0, self::REASON_WIDTH, '…', 'UTF-8') : '';
        $context += ['rejected' => $rejected, 'reason' => $reason];

        if ($rejected > 0) {
            $this->logger->error('The collector rejected audit facts; they are not sent again.', $context);
        } elseif ('' !== $reason) {
            $this->logger->warning('The collector took the audit facts with a warning.', $context);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function record(ExportedFact $fact): array
    {
        $attributes = [
            $this->attribute('phil.audit.segment', $fact->segment),
            ['key' => 'phil.audit.sequence', 'value' => ['intValue' => (string) $fact->sequence]],
            $this->attribute('phil.audit.kind', $fact->kind),
        ];

        foreach (['action' => $fact->action, 'actor' => $fact->actor, 'subject_type' => $fact->subjectType, 'subject_id' => $fact->subjectId, 'tenant' => $fact->tenant] as $key => $value) {
            if (null !== $value) {
                $attributes[] = $this->attribute('phil.audit.'.$key, $value);
            }
        }

        $attributes[] = $this->attribute('phil.audit.hash', $fact->hash);

        return [
            'timeUnixNano' => $fact->unixNanos,
            'severityNumber' => self::INFO,
            'severityText' => 'INFO',
            'body' => ['stringValue' => $fact->action ?? $fact->kind],
            'attributes' => $attributes,
        ];
    }

    /**
     * @return array{key: string, value: array{stringValue: string}}
     */
    private function attribute(string $key, string $value): array
    {
        return ['key' => $key, 'value' => ['stringValue' => $value]];
    }
}
