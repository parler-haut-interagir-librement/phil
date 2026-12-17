<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Application\Contract;

use Phil\MediaBundle\Domain\Model\Media;

/**
 * Whether the text and data mining of a medium is reserved, as a term of the PLUS vocabulary: the IPTC property "Data
 * Mining", `plus:DataMining`, written back into the images rendered from it beside their digital source type, so that
 * the reservation of article 4 of the EU directive 2019/790 survives the stripping of metadata.
 */
interface DeclaredDataMining
{
    /**
     * The address of the term, `http://ns.useplus.org/ldf/vocab/DMI-PROHIBITED-AIMLTRAINING`; `null` when the medium
     * declares none.
     */
    public function uriOf(Media $media): ?string;

    /**
     * The other constraints, in words, written as `plus:OtherConstraints` with the term, up to 4,000 characters; `null`
     * for none. Read only when the medium declares a term.
     */
    public function constraintsOf(Media $media): ?string;
}
