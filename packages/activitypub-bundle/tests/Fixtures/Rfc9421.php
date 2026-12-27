<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Fixtures;

use Phil\ActivitypubBundle\Application\InboundRequest;

/**
 * The example of RFC 9421, section 4.3, signed with `rsa-v1_5-sha256` and the key `test-key-rsa` of its appendix B.1.1:
 * the signature the proxy adds, alone in its request.
 */
final class Rfc9421
{
    public const string PUBLIC_KEY = <<<'PEM'
        -----BEGIN RSA PUBLIC KEY-----
        MIIBCgKCAQEAhAKYdtoeoy8zcAcR874L8cnZxKzAGwd7v36APp7Pv6Q2jdsPBRrw
        WEBnez6d0UDKDwGbc6nxfEXAy5mbhgajzrw3MOEt8uA5txSKobBpKDeBLOsdJKFq
        MGmXCQvEG7YemcxDTRPxAleIAgYYRjTSd/QBwVW9OwNFhekro3RtlinV0a75jfZg
        kne/YiktSvLG34lw2zqXBDTC5NHROUqGTlML4PlNZS5Ri2U4aCNx2rUPRcKIlE0P
        uKxI4T+HIaFpv8+rdV6eUgOrB2xeI1dSFFn/nnv5OoZJEIB+VmuKn3DCUcCZSFlQ
        PSXSfBDiUGhwOw76WuSSsf1D4b/vLoJ10wIDAQAB
        -----END RSA PUBLIC KEY-----
        PEM;

    public const string SIGNATURE = 'S6ZzPXSdAMOPjN/6KXfXWNO/f7V6cHm7BXYUh3YD/fRad4BCaRZxP+JH+8XY1I6+8Cy+CM5g92iHgxtRPz+MjniOaYmdkDcnL9cCpXJleXsOckpURl49GwiyUpZ10KHgOEe11sx3G2gxI8S0jnxQB+Pu68U9vVcasqOWAEObtNKKZd8tSFu7LB5YAv0RAGhB8tmpv7sFnIm9y+7X5kXQfi8NMaZaA8i2ZHwpBdg7a6CMfwnnrtflzvZdXAsD3LH2TwevU+/PBPv0B6NMNk93wUs/vfJvye+YuI87HU38lZHowtznbLVdp770I6VHR6WfgS9ddzirrswsE1w5o0LV/g==';

    public const string INPUT = '("@method" "@authority" "@path" "content-digest" "content-type" "content-length" "forwarded");created=1618884480;keyid="test-key-rsa";alg="rsa-v1_5-sha256";expires=1618884540';

    public const string BODY = '{"hello": "world"}';

    public const string CONTENT_DIGEST = 'sha-512=:WZDPaVn/7XgHaAy8pmojAkGWoRx2UFChF41A2svX+TaPm+AbwAgBWnrIiYllu7BNNyealdVLvRwEmTHWXvJwew==:';

    private function __construct()
    {
    }

    public static function request(): InboundRequest
    {
        return new InboundRequest('POST', '/foo?param=Value&Pet=dog', [
            'Host' => 'origin.host.internal.example',
            'Date' => 'Tue, 20 Apr 2021 02:07:56 GMT',
            'Content-Type' => 'application/json',
            'Content-Length' => '18',
            'Forwarded' => 'for=192.0.2.123;host=example.com;proto=https',
            'Content-Digest' => self::CONTENT_DIGEST,
            'Signature-Input' => 'proxy_sig='.self::INPUT,
            'Signature' => 'proxy_sig=:'.self::SIGNATURE.':',
        ], self::BODY);
    }
}
