<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Fixtures;

use Closure;
use DateTimeImmutable;
use Phil\ActivitypubBundle\Application\InboundRequest;
use Phil\ActivitypubBundle\Application\LocalActor;
use Phil\ActivitypubBundle\Application\Signature\DoubleKnock;
use Phil\ActivitypubBundle\Application\Signature\HttpSigner;
use Phil\ActivitypubBundle\Application\Signature\MessageSigner;
use Phil\ActivitypubBundle\Domain\ActorType;
use Phil\ActivitypubBundle\Domain\Contract\SignatureVersionStore;
use Phil\ActivitypubBundle\Domain\ValueObject\Actor;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\RemoteActor;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemorySignatureVersionStore;
use Phil\SafeHttp\SafeHttpClient;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * The site and the other servers of the tests: key pairs made once per process, actors of example.com and of
 * remote.example, and requests signed as Mastodon signs them.
 */
final class Federation
{
    public const string NOW = '2026-12-07 12:00:00';

    public const string LOCAL = 'https://example.com/actors/alice';

    public const string REMOTE = 'https://remote.example/users/bob';

    public const array RESOLVE = [
        'remote.example' => '93.184.215.20',
        'other.example' => '93.184.215.21',
        'private.example' => '10.0.0.7',
    ];

    /** @var array<string, array{string, string}> */
    private static array $keys = [];

    private function __construct()
    {
    }

    /**
     * @return array{string, string} the private and the public key, in PEM
     */
    public static function keys(string $name): array
    {
        if (!isset(self::$keys[$name])) {
            $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => \OPENSSL_KEYTYPE_RSA]);
            \assert(false !== $key);
            openssl_pkey_export($key, $private);
            $details = openssl_pkey_get_details($key);
            \assert(\is_array($details) && \is_string($private));
            self::$keys[$name] = [$private, $details['key']];
        }

        return self::$keys[$name];
    }

    public static function local(string $id = self::LOCAL, string $username = 'alice'): LocalActor
    {
        [$private, $public] = self::keys($id);

        return new LocalActor(Actor::at(Address::of($id), ActorType::Person, $username, ucfirst($username), $public), $private);
    }

    /**
     * The remote actor as its own server holds it, to sign with its key.
     */
    public static function remoteSigner(string $id = self::REMOTE): LocalActor
    {
        return self::local($id, 'bob');
    }

    /**
     * @return array<string, mixed>
     */
    public static function remoteDocument(string $id = self::REMOTE, bool $sharedInbox = true): array
    {
        $document = self::remoteSigner($id)->actor->toJsonLd();

        if ($sharedInbox) {
            $document['endpoints'] = ['sharedInbox' => 'https://'.Address::of($id)->host.'/inbox'];
        }

        return $document;
    }

    public static function remote(string $id = self::REMOTE, bool $sharedInbox = true): RemoteActor
    {
        return RemoteActor::fromDocument(self::remoteDocument($id, $sharedInbox), $id);
    }

    public static function at(string $time = self::NOW): DateTimeImmutable
    {
        return new DateTimeImmutable($time.' UTC');
    }

    /**
     * A POST to an inbox of the site, signed by the remote actor.
     *
     * @param array<string, string> $override headers that replace the signed ones after signing
     */
    public static function signed(string $body, string $inbox = 'https://example.com/inbox', string $signer = self::REMOTE, string $time = self::NOW, array $override = []): InboundRequest
    {
        $headers = new HttpSigner()->sign(self::remoteSigner($signer), 'POST', Address::of($inbox), $body, self::at($time));

        return new InboundRequest('POST', Address::of($inbox)->target, [...$headers, ...$override], $body);
    }

    /**
     * The same POST, signed by RFC 9421.
     *
     * @param array<string, string> $override headers that replace the signed ones after signing
     */
    public static function signedByRfc9421(string $body, string $inbox = 'https://example.com/inbox', string $signer = self::REMOTE, string $time = self::NOW, array $override = []): InboundRequest
    {
        $address = Address::of($inbox);
        $headers = new MessageSigner()->sign(self::remoteSigner($signer), 'POST', $address, $body, self::at($time));

        return new InboundRequest('POST', $address->target, ['Host' => $address->host, ...$headers, ...$override], $body);
    }

    /**
     * Knocks at the time of the tests.
     */
    public static function knock(SignatureVersionStore $versions = new InMemorySignatureVersionStore()): DoubleKnock
    {
        return new DoubleKnock(new HttpSigner(), new MessageSigner(), $versions, new MockClock(self::at()));
    }

    /**
     * @param list<MockResponse>|Closure(string, string, array<string, mixed>): MockResponse $responses
     */
    public static function client(array|Closure $responses): SafeHttpClient
    {
        return new SafeHttpClient(new MockHttpClient($responses), resolve: self::RESOLVE);
    }

    /**
     * @param array<array-key, mixed> $document
     */
    public static function json(array $document, int $status = 200, string $type = 'application/activity+json'): MockResponse
    {
        return new MockResponse(json_encode($document, \JSON_THROW_ON_ERROR), ['http_code' => $status, 'response_headers' => ['Content-Type' => $type]]);
    }
}
