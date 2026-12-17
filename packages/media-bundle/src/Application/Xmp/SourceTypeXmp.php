<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Application\Xmp;

use Phil\MediaBundle\Domain\Exception\InvalidMedia;

/**
 * Writes into an image just rendered the only metadata a rendering carries: its digital source type,
 * `Iptc4xmpExt:DigitalSourceType`, and the reservation of its data mining, `plus:DataMining` with, when given,
 * `plus:OtherConstraints`, in one XMP packet. The renderers strip everything else — EXIF, GPS, the XMP of the
 * original —, and the writer drops any EXIF or XMP it still finds in the image before adding its own packet, so that
 * the marking of generated or edited media and the reservation survive and nothing else does.
 *
 * JPEG gets an `APP1` segment, PNG an `iTXt` chunk, WebP an `XMP ` chunk in the extended format, AVIF a metadata item
 * of type `application/rdf+xml` that describes the primary image. An image the writer cannot extend — another type, or
 * a structure it does not read — is returned unchanged.
 */
final class SourceTypeXmp
{
    /** The XMP property written. */
    public const string XMP_PROPERTY = 'Iptc4xmpExt:DigitalSourceType';

    /** The namespace of the IPTC Extension schema, as XMP declares it. */
    public const string XMP_NAMESPACE = 'http://iptc.org/std/Iptc4xmpExt/2008-02-29/';

    /** The XMP property of the data mining term. */
    public const string DATA_MINING_PROPERTY = 'plus:DataMining';

    /** The namespace of the PLUS schema, as XMP declares it. */
    public const string PLUS_NAMESPACE = 'http://ns.useplus.org/ldf/xmp/1.0/';

    /** The longest constraints written, those phil/licensing-bundle keeps: the packet stays far below a JPEG segment. */
    public const int MAX_CONSTRAINTS = 4000;

    /** The addresses written: those of the IPTC Digital Source Type vocabulary. */
    private const string URI = '{^https?://cv\.iptc\.org/newscodes/digitalsourcetype/[A-Za-z]{1,64}$}D';

    /** The addresses of the data mining terms of the PLUS vocabulary. */
    private const string DATA_MINING_URI = '{^https?://ns\.useplus\.org/ldf/vocab/DMI-[A-Z]{1,40}(?:-[A-Z]{1,40}){0,3}$}D';

    /** What XML 1.0 cannot hold, dropped from the constraints. */
    private const string NOT_XML = '{[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]}u';

    /**
     * The XMP packet that carries the address of a digital source type, the address of a data mining term with its
     * constraints, or both, and nothing else.
     *
     * @throws InvalidMedia when an address is not one of its vocabulary, the constraints are too long or not UTF-8, or
     *                      there is nothing to write
     */
    public static function packet(?string $uri, ?string $dataMining = null, ?string $constraints = null): string
    {
        if (null === $uri && null === $dataMining) {
            throw InvalidMedia::because('An XMP packet carries a digital source type, a data mining term, or both.');
        }

        if (null !== $uri && 1 !== preg_match(self::URI, $uri)) {
            throw InvalidMedia::because(\sprintf('"%s" is not the address of an IPTC digital source type.', $uri));
        }

        $namespaces = null === $uri ? '' : ' xmlns:Iptc4xmpExt="'.self::XMP_NAMESPACE.'"';
        $properties = null === $uri ? '' : ' '.self::XMP_PROPERTY.'="'.$uri.'"';

        return '<?xpacket begin="'."\u{FEFF}".'" id="W5M0MpCehiHzreSzNTczkc9d"?>'
            .'<x:xmpmeta xmlns:x="adobe:ns:meta/">'
            .'<rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">'
            .(null === $dataMining
                ? '<rdf:Description rdf:about=""'.$namespaces.$properties.'/>'
                : '<rdf:Description rdf:about=""'.$namespaces.' xmlns:plus="'.self::PLUS_NAMESPACE.'"'.$properties.'>'.self::dataMining($dataMining, $constraints).'</rdf:Description>')
            .'</rdf:RDF></x:xmpmeta><?xpacket end="r"?>';
    }

    /**
     * The image with the digital source type written in, in a file type: `jpeg`, `png`, `webp` or `avif`.
     *
     * @throws InvalidMedia when the address is not one of the vocabulary
     */
    public static function write(string $image, string $type, string $uri): string
    {
        return self::embed($image, $type, self::packet($uri));
    }

    /**
     * The image with a packet of `packet()` written in, in a file type: `jpeg`, `png`, `webp` or `avif`.
     */
    public static function embed(string $image, string $type, string $packet): string
    {
        return match ($type) {
            'jpeg' => JpegXmp::write($image, $packet),
            'png' => PngXmp::write($image, $packet),
            'webp' => WebpXmp::write($image, $packet),
            'avif' => AvifXmp::write($image, $packet),
            default => null,
        } ?? $image;
    }

    /**
     * @throws InvalidMedia when the address is not a data mining term, or the constraints are too long or not UTF-8
     */
    private static function dataMining(string $uri, ?string $constraints): string
    {
        if (1 !== preg_match(self::DATA_MINING_URI, $uri)) {
            throw InvalidMedia::because(\sprintf('"%s" is not the address of a PLUS data mining term.', $uri));
        }

        if (null === $constraints) {
            return '<'.self::DATA_MINING_PROPERTY.'>'.$uri.'</'.self::DATA_MINING_PROPERTY.'>';
        }

        $text = preg_replace(self::NOT_XML, '', $constraints);

        if (null === $text || mb_strlen($text) > self::MAX_CONSTRAINTS) {
            throw InvalidMedia::because(\sprintf('The constraints of a data mining term are UTF-8 text of at most %d characters.', self::MAX_CONSTRAINTS));
        }

        return '<'.self::DATA_MINING_PROPERTY.'>'.$uri.'</'.self::DATA_MINING_PROPERTY.'>'
            .'<plus:OtherConstraints><rdf:Alt><rdf:li xml:lang="x-default">'.htmlspecialchars($text, \ENT_XML1 | \ENT_QUOTES, 'UTF-8').'</rdf:li></rdf:Alt></plus:OtherConstraints>';
    }
}
