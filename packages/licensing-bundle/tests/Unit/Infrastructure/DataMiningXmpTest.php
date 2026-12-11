<?php

declare(strict_types=1);

namespace Phil\LicensingBundle\Tests\Unit\Infrastructure;

use Dom\XMLDocument;
use Dom\XPath;
use Phil\LicensingBundle\Domain\Catalog\DataMining;
use Phil\LicensingBundle\Domain\ValueObject\DataMiningReservation;
use Phil\LicensingBundle\Infrastructure\Xmp\DataMiningXmp;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DataMiningXmp::class)]
final class DataMiningXmpTest extends TestCase
{
    public function testThePacketCarriesTheTermAlone(): void
    {
        $packet = DataMiningXmp::packet(DataMiningReservation::of(DataMining::ProhibitedAiMlTraining));

        self::assertSame(
            '<?xpacket begin="'."\u{FEFF}".'" id="W5M0MpCehiHzreSzNTczkc9d"?><x:xmpmeta xmlns:x="adobe:ns:meta/"><rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#"><rdf:Description rdf:about="" xmlns:plus="http://ns.useplus.org/ldf/xmp/1.0/"><plus:DataMining>http://ns.useplus.org/ldf/vocab/DMI-PROHIBITED-AIMLTRAINING</plus:DataMining></rdf:Description></rdf:RDF></x:xmpmeta><?xpacket end="r"?>',
            $packet,
        );
        self::assertSame([DataMining::ProhibitedAiMlTraining->uri(), null], $this->read($packet));
    }

    public function testTheOtherConstraintsAreALanguageAlternative(): void
    {
        $packet = DataMiningXmp::packet(DataMiningReservation::of(DataMining::ProhibitedSeeConstraint, constraints: "Training <only> with \"leave\" & 'credit'.\nAsk first."));

        self::assertStringContainsString('<plus:OtherConstraints><rdf:Alt><rdf:li xml:lang="x-default">Training &lt;only&gt; with &quot;leave&quot; &amp; &apos;credit&apos;.', $packet);
        self::assertSame([DataMining::ProhibitedSeeConstraint->uri(), "Training <only> with \"leave\" & 'credit'.\nAsk first."], $this->read($packet));
    }

    /**
     * The packet as an XMP reader sees it.
     *
     * @return array{string|null, string|null}
     */
    private function read(string $packet): array
    {
        $document = XMLDocument::createFromString($packet);
        $xpath = new XPath($document);
        $xpath->registerNamespace('plus', DataMiningXmp::PLUS_NAMESPACE);
        $xpath->registerNamespace('rdf', 'http://www.w3.org/1999/02/22-rdf-syntax-ns#');

        return [
            $xpath->query('//rdf:Description/plus:DataMining')->item(0)?->textContent,
            $xpath->query('//rdf:Description/plus:OtherConstraints/rdf:Alt/rdf:li[@xml:lang="x-default"]')->item(0)?->textContent,
        ];
    }
}
