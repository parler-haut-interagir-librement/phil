<?php

declare(strict_types=1);

namespace Phil\SecretsRotationBundle\Tests\Unit\Application;

use Phil\SecretsRotation\Exception\UnknownSecret;
use Phil\SecretsRotationBundle\Application\KeyRings;
use Phil\SecretsRotationBundle\Tests\Fixtures\Rings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(KeyRings::class)]
final class KeyRingsTest extends TestCase
{
    public function testTheCurrentMaterialComesFirstAndThePreviousOnesStillVerify(): void
    {
        $rings = new Rings();
        $keyRings = new KeyRings($rings->rotator);
        $first = $rings->rotator->initialize('cookies')->current()->material();

        self::assertSame([$first], $keyRings->materials('cookies'));

        $rings->rotator->create('cookies');
        $rings->rotator->stage('cookies');
        $rings->rotator->promote('cookies');

        $second = $keyRings->current('cookies');

        self::assertNotSame($first, $second);
        self::assertSame([$second, $first], $keyRings->materials('cookies'));
        self::assertSame(3, $keyRings->ring('cookies')->nextVersion);
    }

    public function testACompromisedKeyNoLongerVerifies(): void
    {
        $rings = new Rings();
        $keyRings = new KeyRings($rings->rotator);
        $leaked = $rings->rotator->initialize('cookies')->current()->material();

        $rings->rotator->compromise('cookies');

        self::assertNotContains($leaked, $keyRings->materials('cookies'));
        self::assertCount(1, $keyRings->materials('cookies'));
    }

    public function testWhatACompromisedKeyWroteIsStillRead(): void
    {
        $rings = new Rings();
        $keyRings = new KeyRings($rings->rotator);
        $leaked = $rings->rotator->initialize('cookies')->current()->material();
        $rings->rotator->compromise('cookies');
        $rings->rotator->create('cookies');

        self::assertSame([$keyRings->current('cookies'), $leaked], $keyRings->readingMaterials('cookies'), 'without the pending key');
        self::assertSame([$keyRings->current('cookies')], $keyRings->materials('cookies'));
    }

    public function testReadingNeverInitializesARing(): void
    {
        $rings = new Rings();

        try {
            new KeyRings($rings->rotator)->materials('cookies');
            self::fail('An uninitialized ring is read.');
        } catch (UnknownSecret) {
            self::assertNull($rings->store->load('cookies'));
        }
    }
}
