<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Browser\App;

use DateTimeImmutable;
use Override;
use Phil\EditLockBundle\Application\Broadcaster;
use Phil\EditLockBundle\Domain\ValueObject\Holder;
use Phil\EditLockBundle\Infrastructure\Mercure\TurboStreams;
use Phil\Ujo\Document;
use RuntimeException;

/**
 * What the bundle pushes to the writers, kept in a file `/hub` reads as server-sent events; or, when `MERCURE_URL` names
 * one, published to a real Mercure hub, whose directives are:
 *
 *     publisher_jwt !ChangeThisMercureHubJWTSecretKey!
 *     protocol_version_compatibility 8
 *     anonymous
 *     cors_origins http://127.0.0.1:9201
 */
final readonly class Hub implements Broadcaster
{
    private const string SECRET = '!ChangeThisMercureHubJWTSecretKey!';

    public function __construct(
        private TurboStreams $streams = new TurboStreams(),
    ) {
    }

    public static function url(string $resource): string
    {
        $mercure = getenv('MERCURE_URL');

        return \is_string($mercure) ? $mercure.'?topic='.rawurlencode($resource) : '/hub?topic='.rawurlencode($resource);
    }

    #[Override]
    public function presence(string $resource, array $leases, DateTimeImmutable $now): void
    {
        $this->publish($resource, $this->streams->presence($resource, $leases, $now));
    }

    #[Override]
    public function saved(string $resource, Holder $holder, Document $block, string $list, ?string $after): void
    {
        $this->publish($resource, $this->streams->saved($holder, $block, $list, $after));
    }

    #[Override]
    public function removed(string $resource, Holder $holder, string $blockId): void
    {
        $this->publish($resource, $this->streams->removed($holder, $blockId));
    }

    public static function file(string $resource): string
    {
        return TestKernel::directory().'/'.hash('xxh128', $resource).'.events';
    }

    private function publish(string $resource, string $stream): void
    {
        $mercure = getenv('MERCURE_URL');

        if (!\is_string($mercure)) {
            file_put_contents(self::file($resource), base64_encode($stream)."\n", \FILE_APPEND | \LOCK_EX);

            return;
        }

        $encode = static fn (string $part): string => rtrim(strtr(base64_encode($part), '+/', '-_'), '=');
        $claims = $encode('{"alg":"HS256","typ":"JWT"}').'.'.$encode('{"mercure":{"publish":["*"]}}');
        $token = $claims.'.'.$encode(hash_hmac('sha256', $claims, self::SECRET, true));
        $context = stream_context_create(['http' => ['method' => 'POST', 'header' => ['Authorization: Bearer '.$token, 'Content-Type: application/x-www-form-urlencoded'], 'content' => http_build_query(['topic' => $resource, 'data' => $stream])]]);

        if (false === file_get_contents($mercure, false, $context)) {
            throw new RuntimeException('The Mercure hub refused an update.');
        }
    }
}
