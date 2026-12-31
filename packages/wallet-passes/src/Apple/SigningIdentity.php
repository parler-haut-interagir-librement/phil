<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Apple;

use DateTimeImmutable;
use LogicException;
use OpenSSLAsymmetricKey;
use OpenSSLCertificate;
use Phil\WalletPasses\Exception\InvalidIdentity;
use Phil\WalletPasses\Exception\SigningFailed;
use Psr\Clock\ClockInterface;
use SensitiveParameter;

/**
 * What signs the passes of one pass type: its certificate, the private key of that certificate, and the Apple Worldwide
 * Developer Relations (WWDR) intermediate that issued it, which the application downloads from Apple.
 *
 * All of it is verified when the object is made, so that a wrong setting shows at once and not on a phone. Neither
 * `var_dump()` nor `serialize()` gives the key, and no message names it.
 */
final readonly class SigningIdentity
{
    private function __construct(
        public string $passTypeIdentifier,
        public string $teamIdentifier,
        public string $intermediatePath,
        private OpenSSLCertificate $certificate,
        #[SensitiveParameter]
        private OpenSSLAsymmetricKey $privateKey,
        private DateTimeImmutable $startsAt,
        private DateTimeImmutable $expiresAt,
    ) {
    }

    /**
     * @param string $certificate        the certificate of the pass type, in PEM
     * @param string $privateKey         its private key, in PEM
     * @param string $intermediatePath   the file of the WWDR intermediate, in PEM
     * @param string $passTypeIdentifier `pass.` and a reverse domain name, as declared at Apple
     *
     * @throws InvalidIdentity when they do not go together, or one is expired
     */
    public static function fromPem(#[SensitiveParameter] string $certificate, #[SensitiveParameter] string $privateKey, string $intermediatePath, string $passTypeIdentifier, string $teamIdentifier, ClockInterface $clock, #[SensitiveParameter] ?string $passphrase = null): self
    {
        $key = @openssl_pkey_get_private($privateKey, $passphrase);

        if (false === $key) {
            throw InvalidIdentity::because('The private key of the pass type cannot be read: it is not in PEM, or its password is wrong.');
        }

        $signer = self::certificate($certificate, 'The certificate of the pass type');

        if (!openssl_x509_check_private_key($signer, $key)) {
            throw InvalidIdentity::because('The private key is not that of the certificate.');
        }

        self::checkSubject($signer, $passTypeIdentifier, $teamIdentifier);
        self::checkIntermediate($signer, $intermediatePath, $clock);

        $identity = new self($passTypeIdentifier, $teamIdentifier, $intermediatePath, $signer, $key, self::moment($signer, 'validFrom_time_t'), self::moment($signer, 'validTo_time_t'));
        $identity->checkValidAt($clock->now());

        return $identity;
    }

    /**
     * The same, from the `.p12` file Keychain Access exports.
     *
     * @param string $pkcs12 the content of the file
     *
     * @throws InvalidIdentity when the file cannot be opened, or what it holds does not go together
     */
    public static function fromPkcs12(#[SensitiveParameter] string $pkcs12, #[SensitiveParameter] string $password, string $intermediatePath, string $passTypeIdentifier, string $teamIdentifier, ClockInterface $clock): self
    {
        $opened = [];

        if (!@openssl_pkcs12_read($pkcs12, $opened, $password) || !\is_array($opened) || !\is_string($opened['cert'] ?? null) || !\is_string($opened['pkey'] ?? null)) {
            throw InvalidIdentity::because('The .p12 file cannot be opened: its password is wrong, or it uses an old encryption this OpenSSL refuses.');
        }

        return self::fromPem($opened['cert'], $opened['pkey'], $intermediatePath, $passTypeIdentifier, $teamIdentifier, $clock);
    }

    /**
     * When the certificate expires: renew it before, or no pass can be made or updated.
     */
    public function expiresAt(): DateTimeImmutable
    {
        return $this->expiresAt;
    }

    /**
     * @throws InvalidIdentity when the certificate is expired, or not valid yet
     */
    public function checkValidAt(DateTimeImmutable $now): void
    {
        if ($now < $this->startsAt || $now >= $this->expiresAt) {
            throw InvalidIdentity::because('The certificate of the pass type is expired, or not valid yet.');
        }
    }

    /**
     * Writes the detached signature of a file, in DER, the intermediate included.
     *
     * @internal
     *
     * @throws SigningFailed when OpenSSL does not sign
     */
    public function sign(string $path, string $signaturePath): void
    {
        if (!@openssl_cms_sign($path, $signaturePath, $this->certificate, $this->privateKey, null, \OPENSSL_CMS_DETACHED | \OPENSSL_CMS_BINARY, \OPENSSL_ENCODING_DER, $this->intermediatePath)) {
            throw SigningFailed::because('OpenSSL could not sign the pass.');
        }
    }

    /**
     * The certificate and its key, in PEM, for the connection to Apple's push service.
     *
     * @internal
     *
     * @return array{certificate: string, key: string}
     */
    public function connectionCredentials(): array
    {
        if (!openssl_x509_export($this->certificate, $certificate) || !openssl_pkey_export($this->privateKey, $key) || !\is_string($certificate) || !\is_string($key)) {
            throw SigningFailed::because('OpenSSL could not prepare the certificate for the connection to Apple.');
        }

        return ['certificate' => $certificate, 'key' => $key];
    }

    /**
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return ['passTypeIdentifier' => $this->passTypeIdentifier, 'teamIdentifier' => $this->teamIdentifier, 'expiresAt' => $this->expiresAt->format(\DATE_ATOM), 'privateKey' => '(hidden)'];
    }

    /**
     * @return never
     */
    public function __serialize(): array
    {
        throw new LogicException('A signing identity is not serialized: keep its key where the application keeps secrets.');
    }

    /**
     * Apple writes the pass type in the user identifier (UID) of the subject, and the team in its organizational unit
     * (OU).
     */
    private static function checkSubject(OpenSSLCertificate $certificate, string $passTypeIdentifier, string $teamIdentifier): void
    {
        $subject = self::parsed($certificate)['subject'] ?? null;
        $subject = \is_array($subject) ? $subject : [];

        if (1 !== preg_match('/^pass\.[A-Za-z0-9.-]{1,200}$/D', $passTypeIdentifier) || $passTypeIdentifier !== ($subject['UID'] ?? null)) {
            throw InvalidIdentity::because('The certificate is not that of this pass type.');
        }

        if ($teamIdentifier !== ($subject['OU'] ?? null)) {
            throw InvalidIdentity::because('The certificate is not that of this team.');
        }
    }

    private static function checkIntermediate(OpenSSLCertificate $certificate, string $path, ClockInterface $clock): void
    {
        $content = is_file($path) ? @file_get_contents($path) : false;

        if (false === $content) {
            throw InvalidIdentity::because('The file of the WWDR intermediate certificate cannot be read.');
        }

        $intermediate = self::certificate($content, 'The WWDR intermediate');
        $issuer = openssl_pkey_get_public($intermediate);

        if (false === $issuer || 1 !== openssl_x509_verify($certificate, $issuer)) {
            throw InvalidIdentity::because('The WWDR intermediate is not the one that issued the certificate: Apple has several, by generation.');
        }

        if ($clock->now() >= self::moment($intermediate, 'validTo_time_t')) {
            throw InvalidIdentity::because('The WWDR intermediate is expired.');
        }
    }

    private static function certificate(#[SensitiveParameter] string $pem, string $what): OpenSSLCertificate
    {
        $certificate = @openssl_x509_read($pem);

        return false === $certificate ? throw InvalidIdentity::because(\sprintf('%s cannot be read: it is not in PEM.', $what)) : $certificate;
    }

    private static function moment(OpenSSLCertificate $certificate, string $field): DateTimeImmutable
    {
        $time = self::parsed($certificate)[$field] ?? null;

        return \is_int($time) ? DateTimeImmutable::createFromTimestamp($time) : throw InvalidIdentity::because('The certificate has no period of validity.');
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function parsed(OpenSSLCertificate $certificate): array
    {
        $parsed = openssl_x509_parse($certificate);

        return false === $parsed ? [] : $parsed;
    }
}
