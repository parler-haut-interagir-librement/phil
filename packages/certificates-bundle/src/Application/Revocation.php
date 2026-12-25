<?php

declare(strict_types=1);

namespace Phil\CertificatesBundle\Application;

use DateTimeImmutable;
use Phil\CertificatesBundle\Domain\Contract\CertificateRepository;
use Phil\CertificatesBundle\Domain\Event\CertificateRevoked;
use Phil\CertificatesBundle\Domain\Exception\CertificateRefused;
use Phil\CertificatesBundle\Domain\Model\Certificate;
use Phil\CertificatesBundle\Domain\Status\CertificateStatus;
use Phil\CertificatesBundle\Domain\ValueObject\VerificationCode;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Revokes a certificate, with its reason: the register shows it revoked, its PDF and its credential are no longer
 * served, and the next status list published sets its bit, so that verifiers elsewhere learn it too. Once stored,
 * `CertificateRevoked` is dispatched when there is a dispatcher.
 *
 * The certificates that renew a revoked one stay valid: `standingRenewals()` names them, and `revokeWithRenewals()`
 * revokes them too.
 */
final readonly class Revocation
{
    public function __construct(
        private CertificateRepository $certificates,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    public function revoke(string $code, string $reason): Certificate
    {
        return $this->apply($this->get($code), $reason);
    }

    /**
     * Revokes the certificate and those that renew it and still stand, with the same reason.
     *
     * The last renewal is revoked first and the certificate itself last: if the storage fails on the way, the same call
     * is made again, which a certificate already revoked would refuse.
     *
     * @return non-empty-list<Certificate> the certificates revoked, in the order they were
     */
    public function revokeWithRenewals(string $code, string $reason): array
    {
        $certificate = $this->get($code);

        if ($certificate->revokedAt instanceof DateTimeImmutable) {
            throw CertificateRefused::because(\sprintf('The certificate %s is already revoked.', $certificate->code->formatted()));
        }

        return array_map(fn (Certificate $revoked): Certificate => $this->apply($revoked, $reason), [...array_reverse($this->standingRenewals($certificate)), $certificate]);
    }

    /**
     * The certificates that renew this one, all along the chain, and are neither revoked nor expired: the first renewal
     * first.
     *
     * @return list<Certificate>
     */
    public function standingRenewals(Certificate $certificate): array
    {
        $now = $this->clock->now();

        return array_values(array_filter(new Renewals($this->certificates)->after($certificate), static fn (Certificate $renewal): bool => CertificateStatus::Valid === $renewal->status($now)));
    }

    private function get(string $code): Certificate
    {
        return $this->certificates->findByCode(VerificationCode::fromString($code)->value) ?? throw CertificateRefused::because(\sprintf('There is no certificate %s.', $code));
    }

    private function apply(Certificate $certificate, string $reason): Certificate
    {
        $certificate->revoke($reason, $this->clock->now());

        $this->certificates->save($certificate);
        $this->events?->dispatch(new CertificateRevoked($certificate->id, $certificate->code->value, $certificate->course->slug));

        return $certificate;
    }
}
