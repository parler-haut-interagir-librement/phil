<?php

declare(strict_types=1);

namespace Phil\LicensingBundle\Domain\Catalog;

use Phil\LicensingBundle\Domain\Exception\InvalidLicensing;

/**
 * Whether the text and data mining of a work is permitted, AI training among it: the terms of the PLUS vocabulary that
 * the IPTC property "Data Mining" (`plus:DataMining`) takes, by their code.
 *
 * Every prohibition, partial or not, is a reservation in the sense of TDMRep and of article 4 of the EU directive
 * 2019/790: the policy of the reservation says what may still be licensed.
 */
enum DataMining: string
{
    public const string VOCABULARY = 'http://ns.useplus.org/ldf/vocab/';

    case Unspecified = 'DMI-UNSPECIFIED';
    case Allowed = 'DMI-ALLOWED';
    case ProhibitedAiMlTraining = 'DMI-PROHIBITED-AIMLTRAINING';
    case ProhibitedGenAiMlTraining = 'DMI-PROHIBITED-GENAIMLTRAINING';
    case ProhibitedExceptSearchEngineIndexing = 'DMI-PROHIBITED-EXCEPTSEARCHENGINEINDEXING';
    case Prohibited = 'DMI-PROHIBITED';
    case ProhibitedSeeConstraint = 'DMI-PROHIBITED-SEECONSTRAINT';
    case ProhibitedSeeEmbeddedRightsExpression = 'DMI-PROHIBITED-SEEEMBEDDEDRIGHTSEXPR';
    case ProhibitedSeeLinkedRightsExpression = 'DMI-PROHIBITED-SEELINKEDRIGHTSEXPR';

    /**
     * @throws InvalidLicensing when the address is not a term of the vocabulary
     */
    public static function fromUri(string $uri): self
    {
        $term = str_starts_with($uri, self::VOCABULARY) ? self::tryFrom(substr($uri, \strlen(self::VOCABULARY))) : null;

        return $term ?? throw InvalidLicensing::because(\sprintf('"%s" is not a data mining term of the PLUS vocabulary.', $uri));
    }

    /**
     * The address of the term, the value of `plus:DataMining`.
     */
    public function uri(): string
    {
        return self::VOCABULARY.$this->value;
    }

    /**
     * Whether mining is reserved: `null` when nothing is said, which TDMRep leaves unset.
     */
    public function reserves(): ?bool
    {
        return match ($this) {
            self::Unspecified => null,
            self::Allowed => false,
            default => true,
        };
    }
}
