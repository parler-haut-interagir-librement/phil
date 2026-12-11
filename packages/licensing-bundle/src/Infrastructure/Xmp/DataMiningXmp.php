<?php

declare(strict_types=1);

namespace Phil\LicensingBundle\Infrastructure\Xmp;

use Phil\LicensingBundle\Domain\ValueObject\DataMiningReservation;

/**
 * The XMP packet that carries the IPTC property "Data Mining" of an image (`plus:DataMining`, the address of a PLUS
 * term) and, when given, "Other Constraints" (`plus:OtherConstraints`, a language alternative in `x-default`): the
 * packet an image writer embeds into a JPEG, a PNG, a WebP or an AVIF.
 */
final class DataMiningXmp
{
    public const string PLUS_NAMESPACE = 'http://ns.useplus.org/ldf/xmp/1.0/';

    private function __construct()
    {
    }

    public static function packet(DataMiningReservation $reservation): string
    {
        $constraints = null === $reservation->constraints
            ? ''
            : '<plus:OtherConstraints><rdf:Alt><rdf:li xml:lang="x-default">'.self::escape($reservation->constraints).'</rdf:li></rdf:Alt></plus:OtherConstraints>';

        return '<?xpacket begin="'."\u{FEFF}".'" id="W5M0MpCehiHzreSzNTczkc9d"?>'
            .'<x:xmpmeta xmlns:x="adobe:ns:meta/">'
            .'<rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">'
            .'<rdf:Description rdf:about="" xmlns:plus="'.self::PLUS_NAMESPACE.'">'
            .'<plus:DataMining>'.$reservation->dataMining->uri().'</plus:DataMining>'
            .$constraints
            .'</rdf:Description></rdf:RDF></x:xmpmeta><?xpacket end="r"?>';
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, \ENT_XML1 | \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');
    }
}
