<?php

declare(strict_types=1);

namespace Phil\LicensingBundle\Domain\ValueObject;

use Phil\LicensingBundle\Domain\Catalog\DataMining;
use Phil\LicensingBundle\Domain\Exception\InvalidLicensing;
use Phil\LicensingBundle\Domain\Text;

/**
 * What a work or a site says of the mining of its content: the term of IPTC "Data Mining", the address of the TDM
 * policy under which a reserved mining may be licensed, and the other constraints, in words, that
 * `DMI-PROHIBITED-SEECONSTRAINT` refers to.
 *
 * Published as the `tdm-reservation` and `tdm-policy` of TDMRep (W3C community group, final report of 2024-05-10), in
 * the headers of a response or the `<meta>` of a page, and as `plus:DataMining` and `plus:OtherConstraints` in the XMP
 * of an image.
 */
final readonly class DataMiningReservation
{
    public const int CONSTRAINTS_LENGTH = 4000;

    private function __construct(
        public DataMining $dataMining,
        public ?string $policy,
        public ?string $constraints,
    ) {
    }

    /**
     * @throws InvalidLicensing when the policy is not an http or https address or goes with a term that reserves
     *                          nothing, or the constraints are missing where the term refers to them
     */
    public static function of(DataMining $dataMining, ?string $policy = null, ?string $constraints = null): self
    {
        $policy = Text::url($policy, 'TDM policy');
        $constraints = Text::optional($constraints, self::CONSTRAINTS_LENGTH, 'data mining constraint text');

        // TDMRep agents read a policy only beside a reservation: anywhere else it would publish terms nobody applies.
        if (null !== $policy && true !== $dataMining->reserves()) {
            throw InvalidLicensing::because(\sprintf('A TDM policy goes with a data mining prohibition, not with %s.', $dataMining->value));
        }

        if (null === $constraints && DataMining::ProhibitedSeeConstraint === $dataMining) {
            throw InvalidLicensing::because('DMI-PROHIBITED-SEECONSTRAINT names its data mining constraints.');
        }

        return new self($dataMining, $policy, $constraints);
    }

    public static function unspecified(): self
    {
        return new self(DataMining::Unspecified, null, null);
    }

    /**
     * The TDMRep headers, `tdm-reservation` then `tdm-policy`; none when nothing is said.
     *
     * @return array<'tdm-reservation'|'tdm-policy', string>
     */
    public function tdmHeaders(): array
    {
        $reserves = $this->dataMining->reserves();

        if (null === $reserves) {
            return [];
        }

        return null === $this->policy ? ['tdm-reservation' => $reserves ? '1' : '0'] : ['tdm-reservation' => '1', 'tdm-policy' => $this->policy];
    }
}
