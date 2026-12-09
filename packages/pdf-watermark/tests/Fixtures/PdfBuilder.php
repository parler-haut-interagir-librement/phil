<?php

declare(strict_types=1);

namespace Phil\PdfWatermark\Tests\Fixtures;

/**
 * Writes small PDFs for the tests, object by object, with the kind of cross-reference a writer would choose: a classic
 * table, a compressed stream with the objects inside object streams, or both (a hybrid file).
 */
final class PdfBuilder
{
    /** @var array<int, string> */
    private array $objects = [];

    /** @var array<int, true> the objects kept inside the object stream */
    private array $packed = [];

    private string $trailerExtra = '';

    public function __construct(
        private string $header = "%PDF-1.7\n%\xE2\xE3\xCF\xD3\n",
    ) {
    }

    /**
     * A document of one page per content given, in a flat page tree.
     *
     * @param list<string> $contents
     */
    public static function pages(array $contents, string $pageExtra = '', string $treeExtra = ''): self
    {
        $builder = new self();
        $kids = [];

        foreach ($contents as $i => $content) {
            $page = 10 + 2 * $i;
            $kids[] = $page.' 0 R';
            $builder->add($page, '<< /Type /Page /Parent 2 0 R /Contents '.($page + 1).' 0 R'.$pageExtra.' >>');
            $builder->add($page + 1, self::stream($content));
        }

        $builder->add(1, '<< /Type /Catalog /Pages 2 0 R >>');
        $builder->add(2, '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.\count($kids).' /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >>'.$treeExtra.' >>');
        $builder->add(3, '<< /Type /Font /Subtype /Type1 /BaseFont /Times-Roman >>');

        return $builder;
    }

    public static function stream(string $data, string $extra = ''): string
    {
        return '<< /Length '.\strlen($data).$extra." >>\nstream\n".$data."\nendstream";
    }

    public function add(int $number, string $body): self
    {
        $this->objects[$number] = $body;

        return $this;
    }

    /**
     * Keeps the object inside the object stream, when the file is written with one.
     */
    public function pack(int ...$numbers): self
    {
        foreach ($numbers as $number) {
            $this->packed[$number] = true;
        }

        return $this;
    }

    public function trailer(string $extra): self
    {
        $this->trailerExtra = $extra;

        return $this;
    }

    public function table(): string
    {
        ksort($this->objects);
        $bytes = $this->header;
        $offsets = [];

        foreach ($this->objects as $number => $body) {
            $offsets[$number] = \strlen($bytes);
            $bytes .= $number." 0 obj\n".$body."\nendobj\n";
        }

        $size = max(array_keys($this->objects)) + 1;
        $xref = \strlen($bytes);
        $bytes .= "xref\n0 ".$size."\n0000000000 65535 f\r\n";

        for ($number = 1; $number < $size; ++$number) {
            $bytes .= isset($offsets[$number]) ? \sprintf("%010d 00000 n\r\n", $offsets[$number]) : "0000000000 00000 f\r\n";
        }

        return $bytes.'trailer << /Size '.$size.' /Root 1 0 R'.$this->trailerExtra." >>\nstartxref\n".$xref."\n%%EOF\n";
    }

    /**
     * The file with a cross-reference stream, compressed with a PNG predictor, and the packed objects in an object
     * stream; `$hybrid` adds a classic table that names only the unpacked objects and points to the stream by `/XRefStm`.
     */
    public function compressed(bool $hybrid = false, int $predictor = 12): string
    {
        ksort($this->objects);
        $size = max(array_keys($this->objects)) + 3;
        $container = $size - 2;
        $xrefNumber = $size - 1;
        $bytes = $this->header;
        $entries = [0 => [0, 0, 65535]];
        $header = '';
        $packed = '';
        $index = 0;

        foreach ($this->objects as $number => $body) {
            if (isset($this->packed[$number])) {
                $header .= $number.' '.\strlen($packed).' ';
                $packed .= $body."\n";
                $entries[$number] = [2, $container, $index++];

                continue;
            }

            $entries[$number] = [1, \strlen($bytes), 0];
            $bytes .= $number." 0 obj\n".$body."\nendobj\n";
        }

        $data = (string) gzcompress($header.$packed);
        $entries[$container] = [1, \strlen($bytes), 0];
        $bytes .= $container." 0 obj\n".self::stream($data, ' /Type /ObjStm /N '.$index.' /First '.\strlen($header).' /Filter /FlateDecode')."\nendobj\n";
        $entries[$xrefNumber] = [1, \strlen($bytes), 0];
        $xrefOffset = \strlen($bytes);
        $rows = '';
        $previous = str_repeat("\0", 6);

        for ($number = 0; $number < $size; ++$number) {
            [$kind, $first, $second] = $entries[$number] ?? [0, 0, 0];
            $row = \chr($kind).pack('N', $first).\chr($second & 0xFF);

            if (12 === $predictor) {
                $encoded = '';

                for ($i = 0; $i < 6; ++$i) {
                    $encoded .= \chr((\ord($row[$i]) - \ord($previous[$i])) & 0xFF);
                }

                $rows .= "\x02".$encoded;
            } elseif (10 === $predictor) {
                $rows .= "\x00".$row;
            } else {
                $rows .= $row;
            }

            $previous = $row;
        }

        $parameters = 1 === $predictor ? '' : ' /DecodeParms << /Predictor '.$predictor.' /Columns 6 >>';
        $bytes .= $xrefNumber." 0 obj\n".self::stream((string) gzcompress($rows), ' /Type /XRef /Size '.$size.' /W [1 4 1] /Root 1 0 R /Filter /FlateDecode'.$parameters.$this->trailerExtra)."\nendobj\n";

        if (!$hybrid) {
            return $bytes."startxref\n".$xrefOffset."\n%%EOF\n";
        }

        $table = \strlen($bytes);
        $bytes .= "xref\n0 1\n0000000000 65535 f\r\n";

        foreach ($entries as $number => [$kind, $offset]) {
            if (1 === $kind && $number < $container) {
                $bytes .= $number." 1\n".\sprintf("%010d 00000 n\r\n", $offset);
            }
        }

        return $bytes.'trailer << /Size '.$size.' /Root 1 0 R /XRefStm '.$xrefOffset.$this->trailerExtra." >>\nstartxref\n".$table."\n%%EOF\n";
    }
}
