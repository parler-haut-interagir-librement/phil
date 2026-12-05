<?php

declare(strict_types=1);

namespace Phil\SecretsRotation\Tests\Unit;

use DateTimeImmutable;
use Phil\SecretsRotation\Exception\InvalidKeyRing;
use Phil\SecretsRotation\Key;
use Phil\SecretsRotation\KeyRing;
use Phil\SecretsRotation\KeyRingDocument;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(KeyRingDocument::class)]
final class KeyRingDocumentTest extends TestCase
{
    public function testARingIsWrittenAndReadBack(): void
    {
        $ring = $this->ring();
        $document = KeyRingDocument::encode($ring);
        $read = KeyRingDocument::decode($document);

        self::assertSame($document, KeyRingDocument::encode($read));
        self::assertSame('app', $read->secret);
        self::assertSame(7, $read->revision);
        self::assertSame(12, $read->nextVersion);
        self::assertSame([4, 5, 3, 1], KeyRingTest::versions($read->keys()));
        self::assertSame(KeyRingTest::material(5), $read->staged()?->material());
        self::assertEquals(new DateTimeImmutable('2026-12-04T12:00:00.123456+00:00'), $read->get(3)?->compromisedAt);
        self::assertEquals($ring->get(1)?->demotedAt, $read->get(1)?->demotedAt);
        self::assertStringEndsWith("\n", $document);
        self::assertStringContainsString('"format": 1', $document);
        self::assertStringContainsString('"secret": "app"', $document);
        self::assertStringContainsString('"material": "'.base64_encode(KeyRingTest::material(4)).'"', $document);
        self::assertStringContainsString('"compromisedAt": "2026-12-04T12:00:00.123456+00:00"', $document);
        self::assertStringContainsString('"compromisedAt": null', $document);
        self::assertStringNotContainsString('\/', KeyRingDocument::encode(new KeyRing('app', 1, [Key::current(1, str_repeat('/', 30).'?', KeyTest::at('10:00'))])));
    }

    public function testAPendingKeyIsWrittenWithoutStageNorPromotion(): void
    {
        $ring = new KeyRing('app', 2, [KeyRingTest::current(1), KeyRingTest::pending(2)]);
        $read = KeyRingDocument::decode(KeyRingDocument::encode($ring));

        self::assertSame(2, $read->pending()?->version);
        self::assertNull($read->pending()->stagedAt);
        self::assertSame(KeyRingDocument::encode($ring), KeyRingDocument::encode($read));
    }

    public function testADocumentHolds256KibAtMost(): void
    {
        $this->expectException(InvalidKeyRing::class);
        $this->expectExceptionMessageIs('A key ring document holds 262144 bytes at most.');

        KeyRingDocument::decode(str_pad(KeyRingDocument::encode($this->ring()), KeyRingDocument::MAX_BYTES + 1));
    }

    public function testADocumentOfExactly256KibIsRead(): void
    {
        self::assertSame(7, KeyRingDocument::decode(str_pad(KeyRingDocument::encode($this->ring()), KeyRingDocument::MAX_BYTES))->revision);
    }

    /**
     * @param callable(array<string, mixed>): mixed $change
     */
    #[DataProvider('brokenDocuments')]
    public function testABrokenDocumentIsRefused(callable $change, string $message): void
    {
        $data = json_decode(KeyRingDocument::encode($this->ring()), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        $this->expectException(InvalidKeyRing::class);
        $this->expectExceptionMessageIs($message);

        /** @var array<string, mixed> $data */
        KeyRingDocument::decode(json_encode($change($data), \JSON_THROW_ON_ERROR));
    }

    /**
     * @return iterable<string, array{callable(array<string, mixed>): mixed, string}>
     */
    public static function brokenDocuments(): iterable
    {
        $fields = 'The key ring document holds exactly the fields format, secret, revision, nextVersion, keys.';
        $ring = 'The key ring document holds a secret name, a revision, a next version and a list of keys.';
        $key = 'Key 0 of the document holds a version, a state and a base64 material.';
        $moment = 'Key 0 of the document holds a moment that is not of the form Y-m-d\TH:i:s.uP.';

        yield 'not an object' => [static fn (array $data): string => 'ring', 'The key ring document is an object.'];
        yield 'a missing field' => [static fn (array $data): array => array_diff_key($data, ['format' => true]), $fields];
        yield 'an unknown field' => [static fn (array $data): array => [...$data, 'extra' => 1], $fields];
        yield 'a list' => [array_values(...), $fields];
        yield 'another format' => [static fn (array $data): array => ['format' => 2] + $data, 'The key ring document is in format 1.'];
        yield 'a format as text' => [static fn (array $data): array => ['format' => '1'] + $data, 'The key ring document is in format 1.'];
        yield 'a secret not text' => [static fn (array $data): array => ['secret' => 1] + $data, $ring];
        yield 'a revision not an integer' => [static fn (array $data): array => ['revision' => '7'] + $data, $ring];
        yield 'a next version not an integer' => [static fn (array $data): array => ['nextVersion' => 1.5] + $data, $ring];
        yield 'keys not a list' => [static fn (array $data): array => ['keys' => ['a' => 1]] + $data, $ring];
        yield 'keys not an array' => [static fn (array $data): array => ['keys' => 'none'] + $data, $ring];
        yield 'a key not an object' => [static fn (array $data): array => ['keys' => ['key']] + $data, 'Key 0 of the document is an object.'];
        yield 'a key with an unknown field' => [self::key(static fn (array $key): array => [...$key, 'extra' => 1]), 'Key 0 of the document holds exactly the fields version, state, material, createdAt, stagedAt, promotedAt, demotedAt, compromisedAt.'];
        yield 'a version as text' => [self::key(static fn (array $key): array => ['version' => '4'] + $key), $key];
        yield 'an unknown state' => [self::key(static fn (array $key): array => ['state' => 'retired'] + $key), $key];
        yield 'a state not text' => [self::key(static fn (array $key): array => ['state' => 1] + $key), $key];
        yield 'a material not base64' => [self::key(static fn (array $key): array => ['material' => '***'] + $key), $key];
        yield 'a material not text' => [self::key(static fn (array $key): array => ['material' => 12] + $key), $key];
        yield 'no creation moment' => [self::key(static fn (array $key): array => ['createdAt' => null] + $key), 'Key 0 of the document holds its creation moment.'];
        yield 'a moment without microseconds' => [self::key(static fn (array $key): array => ['createdAt' => '2026-12-04T10:00:00+00:00'] + $key), $moment];
        yield 'a moment not text' => [self::key(static fn (array $key): array => ['stagedAt' => 5] + $key), $moment];
        yield 'a moment out of range' => [self::key(static fn (array $key): array => ['createdAt' => '2026-13-04T10:00:00.000000+00:00'] + $key), $moment];
        yield 'a broken rule' => [self::key(static fn (array $key): array => ['state' => 'pending'] + $key), 'Key 4 is pending but its stage, promotion and demotion moments do not match that state.'];
        yield 'a broken ring' => [static fn (array $data): array => ['secret' => 'A'] + $data, 'A key ring belongs to a secret name; got "A".'];
    }

    public function testADocumentThatIsNotJsonIsRefused(): void
    {
        $this->expectException(InvalidKeyRing::class);
        $this->expectExceptionMessageMatches('/^The key ring document is not JSON: Syntax error( near location 1:2)?\.$/');

        KeyRingDocument::decode('{');
    }

    public function testADocumentNestedTooDeepIsRefused(): void
    {
        $this->expectException(InvalidKeyRing::class);
        $this->expectExceptionMessageMatches('/^The key ring document is not JSON: Maximum stack depth exceeded( near location 1:23)?\.$/');

        KeyRingDocument::decode('{"keys": [{"version": [1]}]}');
    }

    public function testTheFourLevelsOfADocumentAreRead(): void
    {
        $this->expectException(InvalidKeyRing::class);
        $this->expectExceptionMessageIsOrContains('The key ring document holds exactly the fields');

        KeyRingDocument::decode('{"keys": [{"version": 1}]}');
    }

    /**
     * @param callable(array<string, mixed>): array<string, mixed> $change
     *
     * @return callable(array<string, mixed>): array<string, mixed>
     */
    private static function key(callable $change): callable
    {
        return static function (array $data) use ($change): array {
            /** @var list<array<string, mixed>> $keys */
            $keys = $data['keys'];
            $keys[0] = $change($keys[0]);

            return ['keys' => $keys] + $data;
        };
    }

    private function ring(): KeyRing
    {
        return new KeyRing('app', 7, [
            KeyRingTest::current(4),
            KeyRingTest::staged(5),
            KeyRingTest::current(3)->compromised(new DateTimeImmutable('2026-12-04T12:00:00.123456+00:00')),
            KeyRingTest::previous(1),
        ], 12);
    }
}
