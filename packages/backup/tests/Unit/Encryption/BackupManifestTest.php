<?php

declare(strict_types=1);

namespace Phil\Backup\Tests\Unit\Encryption;

use Phil\Backup\Encryption\BackupComponent;
use Phil\Backup\Encryption\BackupManifest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The manifest an encrypted file states of its set: eighteen bytes, every other value refused.
 */
#[CoversClass(BackupManifest::class)]
#[CoversClass(BackupComponent::class)]
final class BackupManifestTest extends TestCase
{
    public function testASetHasARandomIdentifierSharedByItsFiles(): void
    {
        $database = BackupManifest::create(true);
        $media = $database->of(BackupComponent::Media);

        self::assertSame(16, \strlen($database->set));
        self::assertNotSame($database->set, BackupManifest::create(true)->set);
        self::assertSame([BackupComponent::Database, true], [$database->component, $database->withMedia]);
        self::assertSame([$database->set, BackupComponent::Media, true], [$media->set, $media->component, $media->withMedia]);
        self::assertFalse(BackupManifest::create(false)->of(BackupComponent::Media)->withMedia);
        self::assertSame(['database file', 'media archive'], [BackupComponent::Database->describe(), BackupComponent::Media->describe()]);
    }

    public function testItsBytesRoundTrip(): void
    {
        $manifest = BackupManifest::create(true);

        self::assertSame($manifest->set."\x01\x01", $manifest->encode());
        self::assertSame(BackupManifest::LENGTH, \strlen($manifest->encode()));
        self::assertEquals($manifest, BackupManifest::decode($manifest->encode()));
        $media = BackupManifest::create(false)->of(BackupComponent::Media);
        self::assertSame("\x02\x00", substr($media->encode(), 16));
        self::assertEquals($media, BackupManifest::decode($media->encode()));

        $decoded = BackupManifest::decode(str_repeat('s', 16)."\x02\x00");
        self::assertSame([str_repeat('s', 16), BackupComponent::Media, false], [$decoded?->set, $decoded?->component, $decoded?->withMedia]);
    }

    public function testAnyOtherValueIsNone(): void
    {
        $set = str_repeat('s', 16);

        foreach ([
            'too short' => $set."\x01",
            'too long' => $set."\x01\x01\x00",
            'no role' => $set."\x00\x01",
            'an unknown role' => $set."\x03\x01",
            'a flag of two' => $set."\x01\x02",
            'a flag of one in text' => $set."\x011",
        ] as $case => $bytes) {
            self::assertNull(BackupManifest::decode($bytes), $case);
        }
    }
}
