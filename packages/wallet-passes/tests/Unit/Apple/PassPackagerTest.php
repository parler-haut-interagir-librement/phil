<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Tests\Unit\Apple;

use DateTimeImmutable;
use Phil\WalletPasses\Apple\ApplePass;
use Phil\WalletPasses\Apple\Artwork;
use Phil\WalletPasses\Apple\Field;
use Phil\WalletPasses\Apple\Fields;
use Phil\WalletPasses\Apple\PassPackager;
use Phil\WalletPasses\Apple\PassStyle;
use Phil\WalletPasses\Apple\UpdateAddress;
use Phil\WalletPasses\Barcode;
use Phil\WalletPasses\BarcodeFormat;
use Phil\WalletPasses\Color;
use Phil\WalletPasses\Exception\InvalidIdentity;
use Phil\WalletPasses\Exception\PassRefused;
use Phil\WalletPasses\Exception\SigningFailed;
use Phil\WalletPasses\Internal\PassDocument;
use Phil\WalletPasses\Internal\StringsTable;
use Phil\WalletPasses\Internal\WorkDirectory;
use Phil\WalletPasses\LocalizedText;
use Phil\WalletPasses\Tests\Unit\Fixture\Archive;
use Phil\WalletPasses\Tests\Unit\Fixture\Authority;
use Phil\WalletPasses\Tests\Unit\Fixture\Passes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(PassPackager::class)]
#[CoversClass(PassDocument::class)]
#[CoversClass(StringsTable::class)]
#[CoversClass(WorkDirectory::class)]
#[CoversClass(SigningFailed::class)]
final class PassPackagerTest extends TestCase
{
    private Authority $authority;

    private MockClock $clock;

    private string $directory;

    protected function setUp(): void
    {
        $this->authority = Authority::make();
        $this->clock = new MockClock('+1 minute');
        $this->directory = sys_get_temp_dir().'/phil-wallet-test-'.bin2hex(random_bytes(8));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        $this->authority->remove();
        rmdir($this->directory);
    }

    public function testTheManifestNamesEveryFileAndItsSignatureIsVerified(): void
    {
        $files = Archive::files($this->packager()->package(Passes::apple()));
        self::assertEqualsCanonicalizing(['pass.json', 'icon.png', 'en.lproj/pass.strings', 'fr.lproj/pass.strings', 'manifest.json', 'signature'], array_keys($files));

        $signed = array_diff_key($files, ['manifest.json' => true, 'signature' => true]);
        self::assertEquals(array_map(
            static fn (string $content): string => hash('sha1', $content), // @phpstan-ignore disallowed.function (the hash Apple reads in a manifest)
            $signed,
        ), json_decode($files['manifest.json'], true));

        self::assertTrue($this->isVerified($files['manifest.json'], $files['signature']));
        self::assertFalse($this->isVerified($files['manifest.json'].' ', $files['signature']));
        self::assertSame([], $this->leftFiles());
    }

    public function testThePassSaysWhatWalletReads(): void
    {
        $files = Archive::files($this->packager()->package(Passes::apple(updates: new UpdateAddress('https://example.org/wallet', str_repeat('a', 64)))));
        $pass = $this->document($files);

        self::assertStringContainsString('"webServiceURL":"https://example.org/wallet"', $files['pass.json'] ?? '');
        self::assertSame(Authority::TYPE, $this->packager()->passTypeIdentifier());
        self::assertSame(1, $pass['formatVersion'] ?? null);
        self::assertSame(Authority::TYPE, $pass['passTypeIdentifier'] ?? null);
        self::assertSame(Authority::TEAM, $pass['teamIdentifier'] ?? null);
        self::assertSame([['format' => 'PKBarcodeFormatQR', 'message' => 'ADMIT-42', 'messageEncoding' => 'iso-8859-1']], $pass['barcodes'] ?? null);
        self::assertSame('https://example.org/wallet', $pass['webServiceURL'] ?? null);
        self::assertSame(str_repeat('a', 64), $pass['authenticationToken'] ?? null);
        self::assertTrue($pass['sharingProhibited'] ?? null);
        self::assertFalse($pass['voided'] ?? null);
        self::assertArrayNotHasKey('expirationDate', $pass);

        $ticket = $pass['eventTicket'] ?? null;
        self::assertIsArray($ticket);
        // The night the clocks change: the hour and the offset are those of the venue.
        self::assertSame([['key' => 'starts', 'label' => 'Starts', 'value' => '2027-03-14T19:30:00-04:00', 'dateStyle' => 'PKDateStyleMedium', 'timeStyle' => 'PKDateStyleShort', 'ignoresTimeZone' => true]], $ticket['primaryFields'] ?? null);
    }

    public function testEveryPartOfAPassIsWritten(): void
    {
        $label = Passes::text('Label', 'Étiquette');
        $field = static fn (string $key): Field => Field::text($key, $label, 'Value', 'back' === $key ? Passes::text('Now %@', 'Maintenant %@') : null);
        $written = static fn (string $key): array => ['key' => $key, 'label' => 'Label', 'value' => 'Value'];
        $pass = new ApplePass(
            PassStyle::EventTicket,
            '42',
            'Example Hall',
            Passes::text('Ticket', 'Billet'),
            array_map(static fn (BarcodeFormat $format): Barcode => new Barcode($format, 'é', '42'), BarcodeFormat::cases()),
            new Fields([$field('header')], [$field('primary')], [$field('secondary')], [$field('auxiliary')], [$field('back')]),
            Artwork::of(['icon.png' => Passes::png()]),
            relevantFrom: new DateTimeImmutable('2027-01-01T10:00:00Z'),
            relevantUntil: new DateTimeImmutable('2027-01-01T12:00:00Z'),
            expiresAt: new DateTimeImmutable('2027-01-02T10:00:00Z'),
            voided: true,
            sharingProhibited: false,
            groupingIdentifier: 'night',
            logoText: Passes::text('Hall', 'Salle'),
            background: Color::fromHex('#ffffff'),
            foreground: Color::fromHex('#000000'),
            label: Color::fromHex('#333333'),
        );
        $barcode = static fn (string $format): array => ['format' => $format, 'message' => 'é', 'messageEncoding' => 'utf-8', 'altText' => '42'];

        self::assertSame([
            'formatVersion' => 1,
            'passTypeIdentifier' => Authority::TYPE,
            'teamIdentifier' => Authority::TEAM,
            'serialNumber' => '42',
            'organizationName' => 'Example Hall',
            'description' => 'Ticket',
            'logoText' => 'Hall',
            'backgroundColor' => 'rgb(255, 255, 255)',
            'foregroundColor' => 'rgb(0, 0, 0)',
            'labelColor' => 'rgb(51, 51, 51)',
            'barcodes' => array_map($barcode, ['PKBarcodeFormatQR', 'PKBarcodeFormatPDF417', 'PKBarcodeFormatAztec', 'PKBarcodeFormatCode128']),
            'relevantDate' => '2027-01-01T10:00:00+00:00',
            'relevantDates' => [['startDate' => '2027-01-01T10:00:00+00:00', 'endDate' => '2027-01-01T12:00:00+00:00']],
            'expirationDate' => '2027-01-02T10:00:00+00:00',
            'voided' => true,
            'sharingProhibited' => false,
            'groupingIdentifier' => 'night',
            'eventTicket' => [
                'headerFields' => [$written('header')],
                'primaryFields' => [$written('primary')],
                'secondaryFields' => [$written('secondary')],
                'auxiliaryFields' => [$written('auxiliary')],
                'backFields' => [['key' => 'back', 'label' => 'Label', 'changeMessage' => 'Now %@', 'value' => 'Value']],
            ],
        ], $this->document(Archive::files($this->packager()->package($pass))));
    }

    public function testAPassTooLargeIsRefused(): void
    {
        $images = [];

        foreach (['icon', 'logo', 'background', 'thumbnail', 'icon@2x', 'logo@2x'] as $name) {
            $images[$name.'.png'] = Passes::png().random_bytes(1_000_000);
        }

        $this->expectException(PassRefused::class);
        $this->packager()->package(new ApplePass(PassStyle::EventTicket, '42', 'Example Hall', Passes::text('Ticket', 'Billet'), [Passes::qr()], new Fields(), Artwork::of($images)));
    }

    public function testAPassMayStartWithoutAnEnd(): void
    {
        $pass = new ApplePass(PassStyle::EventTicket, '42', 'Example Hall', Passes::text('Ticket', 'Billet'), [Passes::qr()], new Fields(), Artwork::of(['icon.png' => Passes::png()]), relevantFrom: new DateTimeImmutable('2027-01-01T10:00:00Z'));

        self::assertSame([['date' => '2027-01-01T10:00:00+00:00']], $this->document(Archive::files($this->packager()->package($pass)))['relevantDates'] ?? null);
    }

    public function testADiskThatRefusesTheFilesIsReported(): void
    {
        foreach ([
            fn (): mixed => WorkDirectory::with($this->directory.'/missing', static fn (string $directory): string => $directory),
            fn (): mixed => WorkDirectory::with($this->directory, static function (string $directory): string {
                WorkDirectory::write($directory.'/missing/a', 'content');

                return $directory;
            }),
        ] as $work) {
            try {
                $work();
                self::fail('The work is refused.');
            } catch (SigningFailed $signingFailed) {
                self::assertStringNotContainsString($this->directory, $signingFailed->getMessage());
            }
        }

        self::assertSame([], $this->leftFiles());
    }

    public function testATextIsSharedOnlyWithItsLike(): void
    {
        $strings = new StringsTable();
        $keys = [
            $strings->key(Passes::text('Order', 'Commande')),
            $strings->key(Passes::text('Order', 'Commande')),
            $strings->key('Order'),
            $strings->key('Order'),
            $strings->key(LocalizedText::of('de', ['de' => 'Order', 'fr' => 'Commande'])),
            $strings->key('a\\b'),
        ];

        self::assertSame(['Order', 'Order', 'Order ', 'Order ', 'Order  ', 'a\\b'], $keys);
        self::assertSame(['en.lproj/pass.strings', 'fr.lproj/pass.strings', 'de.lproj/pass.strings'], array_keys($strings->files()));
        self::assertStringContainsString('"a\\\\b" = "a\\\\b";', $this->strings($strings->files(), 'en'));

        $same = new StringsTable();
        self::assertSame('A', $same->key(LocalizedText::of('en', ['en' => 'A', 'fr' => 'A'])));
        self::assertSame('A ', $same->key(LocalizedText::of('fr', ['en' => 'A', 'fr' => 'A'])));
    }

    public function testTheWorkIsKeptFromTheOtherUsers(): void
    {
        $directory = WorkDirectory::with($this->directory, static function (string $directory): string {
            WorkDirectory::write($directory.'/a', 'content');

            self::assertSame(0o700, 0o777 & (int) fileperms($directory));
            self::assertSame(0o600, 0o777 & (int) fileperms($directory.'/a'));
            self::assertSame('content', WorkDirectory::read($directory.'/a'));

            return $directory;
        });

        self::assertMatchesRegularExpression('#^'.preg_quote($this->directory, '#').'/phil-wallet-[0-9a-f]{32}$#D', $directory);
        self::assertDirectoryDoesNotExist($directory);

        $this->expectException(SigningFailed::class);
        WorkDirectory::read($directory.'/a');
    }

    public function testTheTextsAreEscapedInEachLanguage(): void
    {
        $files = Archive::files($this->packager()->package(Passes::apple()));

        self::assertSame("\"Example Hall\" = \"Example Hall\";\n\"Ticket for the \\\"Big Night\\\"\" = \"Ticket for the \\\"Big Night\\\"\";\n\"Starts\" = \"Starts\";\n", $this->strings($files, 'en'));
        self::assertSame("\"Example Hall\" = \"Example Hall\";\n\"Ticket for the \\\"Big Night\\\"\" = \"Billet de la\\n« Grande nuit » 🎲\";\n\"Starts\" = \"Début\";\n", $this->strings($files, 'fr'));
    }

    public function testATextWrittenLikeAnotherKeepsItsOwnTranslation(): void
    {
        // A person called "Date" is not translated, nor two labels alike in one language mixed up in the other.
        $files = Archive::files($this->packager()->package(Passes::apple([
            Field::text('order', Passes::text('Order', 'Commande'), 'Date'),
            Field::text('date', Passes::text('Date', 'Jour'), '42'),
            Field::text('rank', Passes::text('Order', 'Ordre'), '42'),
        ])));
        $french = $this->strings($files, 'fr');

        self::assertStringContainsString("\"Order\" = \"Commande\";\n\"Date\" = \"Date\";\n\"Date \" = \"Jour\";\n\"42\" = \"42\";\n\"Order \" = \"Ordre\";\n", $french);
    }

    public function testNothingIsLeftWhenTheWorkFails(): void
    {
        $packager = $this->packager();
        $this->authority->remove();

        try {
            $packager->package(Passes::apple());
            self::fail('The intermediate is gone: the signature fails.');
        } catch (SigningFailed) {
            self::assertSame([], $this->leftFiles());
        } finally {
            touch($this->authority->path);
        }
    }

    public function testACertificateThatExpiredSinceSignsNothing(): void
    {
        $packager = $this->packager();
        $this->clock->modify('+31 days');

        $this->expectException(InvalidIdentity::class);
        $packager->package(Passes::apple());
    }

    private function packager(): PassPackager
    {
        return new PassPackager($this->authority->identity($this->clock), $this->clock, $this->directory);
    }

    private function isVerified(string $manifest, string $signature): bool
    {
        $paths = [];

        foreach ([$manifest, $signature] as $content) {
            $path = (string) tempnam(sys_get_temp_dir(), 'phil-wallet-test');
            file_put_contents($path, $content);
            $paths[] = $path;
        }

        try {
            return openssl_cms_verify($paths[0], \OPENSSL_CMS_BINARY | \OPENSSL_CMS_DETACHED, null, [$this->authority->path], null, null, null, $paths[1], \OPENSSL_ENCODING_DER);
        } finally {
            array_map(unlink(...), $paths);
        }
    }

    /**
     * @return list<string>
     */
    private function leftFiles(): array
    {
        return array_values(array_diff(array_filter((array) scandir($this->directory), is_string(...)), ['.', '..']));
    }

    /**
     * @param array<string, string> $files
     *
     * @return array<array-key, mixed>
     */
    private function document(array $files): array
    {
        $pass = json_decode($files['pass.json'] ?? '', true);
        self::assertIsArray($pass);

        return $pass;
    }

    /**
     * @param array<string, string> $files
     */
    private function strings(array $files, string $locale): string
    {
        $file = $files[$locale.'.lproj/pass.strings'] ?? '';
        self::assertStringStartsWith("\xFF\xFE", $file);

        return mb_convert_encoding(substr($file, 2), 'UTF-8', 'UTF-16LE');
    }
}
