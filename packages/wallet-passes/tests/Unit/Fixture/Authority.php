<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Tests\Unit\Fixture;

use OpenSSLAsymmetricKey;
use OpenSSLCertificate;
use Phil\WalletPasses\Apple\SigningIdentity;
use Psr\Clock\ClockInterface;
use RuntimeException;

/**
 * A certificate authority made for the tests, in place of Apple's intermediate, and the pass type certificates it
 * issues. Nothing is kept: the file of the authority goes with `remove()`.
 */
final readonly class Authority
{
    public const string TYPE = 'pass.example.ticket';

    public const string TEAM = 'TEAM123456';

    private function __construct(
        private OpenSSLAsymmetricKey $key,
        private OpenSSLCertificate $certificate,
        public string $path,
    ) {
    }

    public static function make(int $days = 60): self
    {
        $key = self::newKey();
        $path = tempnam(sys_get_temp_dir(), 'phil-wallet-test');

        if (false === $path) {
            throw new RuntimeException('No temporary file.');
        }

        $certificate = self::issue(['commonName' => 'Test Intermediate'], $key, null, $key, 'v3_ca', $days);
        openssl_x509_export_to_file($certificate, $path);

        return new self($key, $certificate, $path);
    }

    /**
     * A certificate and its key, in PEM.
     *
     * @return array{string, string}
     */
    public function passType(string $type = self::TYPE, string $team = self::TEAM, int $days = 30): array
    {
        $key = self::newKey();
        $certificate = self::issue(['UID' => $type, 'commonName' => 'Pass Type ID: '.$type, 'OU' => $team], $key, $this->certificate, $this->key, 'usr_cert', $days);

        if (!openssl_x509_export($certificate, $pem) || !openssl_pkey_export($key, $keyPem) || !\is_string($pem) || !\is_string($keyPem)) {
            throw new RuntimeException('OpenSSL could not export the certificate.');
        }

        return [$pem, $keyPem];
    }

    public function identity(ClockInterface $clock): SigningIdentity
    {
        [$certificate, $key] = $this->passType();

        return SigningIdentity::fromPem($certificate, $key, $this->path, self::TYPE, self::TEAM, $clock);
    }

    public function remove(): void
    {
        unlink($this->path);
    }

    /**
     * The JSON key of a service account, and its public key in PEM.
     *
     * @param array<string, mixed> $changes
     *
     * @return array{string, string}
     */
    public static function serviceAccount(array $changes = [], int $bits = 2048): array
    {
        $key = self::newKey($bits);
        $details = openssl_pkey_get_details($key);

        if (!openssl_pkey_export($key, $pem) || false === $details || !\is_string($details['key'])) {
            throw new RuntimeException('OpenSSL could not export the key.');
        }

        return [json_encode($changes + [
            'type' => 'service_account',
            'client_email' => 'wallet@example.iam.gserviceaccount.com',
            'private_key_id' => 'abc123',
            'private_key' => $pem,
            'token_uri' => 'https://oauth2.googleapis.com/token',
        ], \JSON_THROW_ON_ERROR), $details['key']];
    }

    /**
     * Four keys in turn: making one takes long, and no test needs more that differ.
     */
    private static function newKey(int $bits = 2048): OpenSSLAsymmetricKey
    {
        static $keys = [];
        static $turn = 0;
        ++$turn;

        return $keys[$bits][$turn % 4] ??= self::generated($bits);
    }

    private static function generated(int $bits): OpenSSLAsymmetricKey
    {
        $key = openssl_pkey_new(['private_key_bits' => $bits, 'private_key_type' => \OPENSSL_KEYTYPE_RSA]);

        return false === $key ? throw new RuntimeException('OpenSSL could not make a key.') : $key;
    }

    /**
     * @param array<string, string> $subject
     */
    private static function issue(array $subject, OpenSSLAsymmetricKey $key, ?OpenSSLCertificate $issuer, OpenSSLAsymmetricKey $issuerKey, string $extensions, int $days): OpenSSLCertificate
    {
        $subjectKey = $key;
        $request = openssl_csr_new($subject, $subjectKey, ['digest_alg' => 'sha256']);

        if (false === $request || true === $request) {
            throw new RuntimeException('OpenSSL could not make a signing request.');
        }

        $certificate = openssl_csr_sign($request, $issuer, $issuerKey, $days, ['digest_alg' => 'sha256', 'x509_extensions' => $extensions], random_int(1, 1_000_000));

        return false === $certificate ? throw new RuntimeException('OpenSSL could not issue a certificate.') : $certificate;
    }
}
