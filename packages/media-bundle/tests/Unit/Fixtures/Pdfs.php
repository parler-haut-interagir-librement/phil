<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Tests\Unit\Fixtures;

/**
 * PDF documents written object by object, for the reader of their attachments.
 */
final class Pdfs
{
    /**
     * A document of numbered objects, each the text between `obj` and `endobj`, with its cross-reference table.
     *
     * @param array<int, string> $objects by number
     */
    public static function document(array $objects, string $trailer = ''): string
    {
        $pdf = "%PDF-1.7\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];

        foreach ($objects as $number => $body) {
            $offsets[$number] = \strlen($pdf);
            $pdf .= $number." 0 obj\n".$body."\nendobj\n";
        }

        $xref = \strlen($pdf);
        $last = [] === $objects ? 0 : max(array_keys($objects));
        $pdf .= "xref\n0 ".($last + 1)."\n0000000000 65535 f \n";

        for ($number = 1; $number <= $last; ++$number) {
            $pdf .= \sprintf("%010d 00000 n \n", $offsets[$number] ?? 0);
        }

        return $pdf.'trailer << /Size '.(\count($objects) + 1).' /Root 1 0 R '.$trailer." >>\nstartxref\n".$xref."\n%%EOF\n";
    }

    /**
     * An embedded file stream of declared size.
     */
    public static function embedded(string $contents, ?int $size = null): string
    {
        $params = null === $size ? '' : ' /Params << /Size '.$size.' /ModDate (D:20261204) >>';

        return '<< /Type /EmbeddedFile /Length '.\strlen($contents).$params." >>\nstream\n".$contents."\nendstream";
    }

    /**
     * An object stream that holds objects, compressed or not.
     *
     * @param array<int, string> $objects by number
     */
    public static function objectStream(array $objects, string $filter = '/FlateDecode'): string
    {
        $header = '';
        $body = '';

        foreach ($objects as $number => $object) {
            $header .= $number.' '.\strlen($body).' ';
            $body .= $object."\n";
        }

        $data = $header.$body;
        $data = '/FlateDecode' === $filter ? (string) gzcompress($data) : $data;

        return '<< /Type /ObjStm /N '.\count($objects).' /First '.\strlen($header).('' === $filter ? '' : ' /Filter '.$filter).' /Length '.\strlen($data)." >>\nstream\n".$data."\nendstream";
    }
}
