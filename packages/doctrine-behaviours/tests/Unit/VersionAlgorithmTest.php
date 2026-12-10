<?php

declare(strict_types=1);

namespace Phil\DoctrineBehaviours\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManager;
use Override;
use Phil\DoctrineBehaviours\AllowVersionRestore;
use Phil\DoctrineBehaviours\Contract\VersionCipher;
use Phil\DoctrineBehaviours\Exception\InvalidVersionedState;
use Phil\DoctrineBehaviours\ListedPersonalFields;
use Phil\DoctrineBehaviours\PersonalFieldPolicy;
use Phil\DoctrineBehaviours\Tests\Unit\Fixtures\Database;
use Phil\DoctrineBehaviours\Tests\Unit\Fixtures\Entity\Profile;
use Phil\DoctrineBehaviours\Tests\Unit\Fixtures\MutableBlame;
use Phil\DoctrineBehaviours\Tests\Unit\Fixtures\ReversingCipher;
use Phil\DoctrineBehaviours\Versions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Clock\MockClock;

/**
 * A sealed value names the algorithm that sealed it, bound to its context: the cipher in place or a former one opens
 * it, an unknown or swapped name is refused, and a value sealed before the name opens as it did.
 */
#[CoversClass(Versions::class)]
#[CoversClass(InvalidVersionedState::class)]
final class VersionAlgorithmTest extends TestCase
{
    private const array PERSONAL = [Profile::class => ['name', 'email']];

    private MockClock $clock;

    private EntityManager $manager;

    #[Override]
    protected function setUp(): void
    {
        $this->clock = new MockClock(new DateTimeImmutable('2026-12-10 08:00', new DateTimeZone('America/Toronto')));
        $this->manager = Database::entityManager($this->clock, new MutableBlame('ada'));
    }

    public function testAFormerCipherOpensTheVersionsItSealed(): void
    {
        $former = new ReversingCipher('reverse.v1', 'old');
        $profile = $this->frozenProfile($former);

        $current = new ReversingCipher('reverse.v2', 'new');
        $versions = $this->versions($current, [$former]);
        $profile->name = 'Grace';
        $this->manager->flush();
        $versions->restore($profile, 1);

        self::assertSame(['Ada', 'ada@example.org'], [$profile->name, $profile->email]);
        self::assertSame([Versions::SEALED => $current->seal('"Grace"', 'phil_record_version.v2|reverse.v2|profile|p|2|name'), Versions::ALGORITHM => 'reverse.v2'], $this->rawState(2)['name'], 'the cipher in place seals the next version');
    }

    public function testAVersionSealedWithAnAlgorithmNoCipherNamesIsRefused(): void
    {
        $profile = $this->frozenProfile(new ReversingCipher('reverse.v1'));

        $this->expectException(InvalidVersionedState::class);
        $this->expectExceptionMessageIsOrContains('A version of '.Profile::class.' holds "name" sealed with the algorithm "reverse.v1", which no VersionCipher given names.');
        $this->versions(new ReversingCipher('reverse.v2'), [new ReversingCipher('reverse.v3')])->restore($profile, 1);
    }

    public function testANameThatIsNotAStringIsRefused(): void
    {
        $this->frozenProfile(new ReversingCipher());
        $profile = $this->rewrittenName(static fn (array $sealed): array => [...$sealed, Versions::ALGORITHM => 1]);

        $this->expectException(InvalidVersionedState::class);
        $this->expectExceptionMessageIsOrContains('holds "name" sealed with the algorithm "int"');
        $this->versions(new ReversingCipher())->restore($profile, 1);
    }

    public function testASwappedNameDoesNotOpen(): void
    {
        $this->frozenProfile(new ReversingCipher('reverse.v1'));
        $profile = $this->rewrittenName(static fn (array $sealed): array => [...$sealed, Versions::ALGORITHM => 'reverse.v2']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('The value does not open under the key "" and this context.');
        $this->versions(new ReversingCipher('reverse.v2'), [new ReversingCipher('reverse.v1')])->restore($profile, 1);
    }

    public function testAValueSealedBeforeTheNameOpensWithTheCipherThatSealedIt(): void
    {
        foreach ([[new ReversingCipher('reverse.v1', 'old'), []], [new ReversingCipher('reverse.v2', 'new'), [new ReversingCipher('reverse.v1', 'old')]], [new ReversingCipher('reverse.v1', 'old'), [new ReversingCipher('reverse.v0', 'older')]]] as $index => [$cipher, $former]) {
            $profile = $this->unnamedProfile('p'.$index, new ReversingCipher('reverse.v1', 'old'));
            $this->versions($cipher, $former)->restore($profile, 1);

            self::assertSame(['Ada', 'ada@example.org'], [$profile->name, $profile->email], 'set '.$index);
        }
    }

    public function testAValueSealedBeforeTheNameThatNoCipherOpensFailsWithTheLastOnesException(): void
    {
        $profile = $this->unnamedProfile('p', new ReversingCipher('reverse.v1', 'old'));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('The value does not open under the key "oldest" and this context.');
        $this->versions(new ReversingCipher('reverse.v3', 'new'), [new ReversingCipher('reverse.v2', 'older'), new ReversingCipher('reverse.v0', 'oldest')])->restore($profile, 1);
    }

    public function testFormerCiphersAloneOpenWhatTheyNameAndSealNothing(): void
    {
        $former = new ReversingCipher('reverse.v1');
        $profile = $this->frozenProfile($former);
        $versions = new Versions($this->manager, $this->clock, new AllowVersionRestore(), new ListedPersonalFields(self::PERSONAL), PersonalFieldPolicy::Exclude, null, [$former]);
        $profile->name = 'Grace';
        $this->manager->flush();
        $versions->restore($profile, 1);

        self::assertSame('Ada', $profile->name);
        self::assertArrayNotHasKey('name', $this->rawState(2), 'a former cipher never seals');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidAlgorithms(): iterable
    {
        yield 'empty' => [''];
        yield 'uppercase' => ['Reverse'];
        yield 'separator of the context' => ['a|b'];
        yield 'space' => ['a b'];
        yield 'line feed after' => ["a\n"];
        yield 'line feed before' => ["\na"];
        yield 'sixty-five' => [str_repeat('a', 65)];
    }

    #[DataProvider('invalidAlgorithms')]
    public function testACipherNamesItsAlgorithmWithinItsAlphabet(string $algorithm): void
    {
        foreach ([[new ReversingCipher($algorithm), []], [new ReversingCipher(), [new ReversingCipher($algorithm)]]] as [$cipher, $former]) {
            try {
                $this->versions($cipher, $former);
                self::fail('Accepted.');
            } catch (InvalidVersionedState $invalidVersionedState) {
                self::assertSame(\sprintf('A VersionCipher names its algorithm with 1 to 64 lowercase letters, digits, ".", "_" or "-", "%s" is not such a name.', $algorithm), $invalidVersionedState->getMessage());
            }
        }
    }

    public function testTheWholeAlphabetIsAccepted(): void
    {
        $this->versions(new ReversingCipher(str_repeat('a', 64)), [new ReversingCipher('z'), new ReversingCipher('0.9_x-y')]);

        $this->expectNotToPerformAssertions();
    }

    public function testTwoCiphersOfTheSameAlgorithmAreRefused(): void
    {
        $this->expectException(InvalidVersionedState::class);
        $this->expectExceptionMessageIsOrContains('Two VersionCipher name the algorithm "reverse.v1": a sealed value would not say which one opens it.');
        $this->versions(new ReversingCipher('reverse.v2'), [new ReversingCipher('reverse.v1'), new ReversingCipher('reverse.v1', 'other')]);
    }

    /**
     * @param list<VersionCipher> $former
     */
    private function versions(VersionCipher $cipher, array $former = []): Versions
    {
        return new Versions($this->manager, $this->clock, new AllowVersionRestore(), new ListedPersonalFields(self::PERSONAL), PersonalFieldPolicy::Encrypt, $cipher, $former);
    }

    private function frozenProfile(VersionCipher $cipher, string $id = 'p'): Profile
    {
        $profile = new Profile($id, 'Ada', 'ada@example.org', 'Bio');
        $this->versions($cipher)->freeze($profile);

        return $profile;
    }

    /**
     * A version as 0.3 sealed it: no name beside the value, and none in its context.
     */
    private function unnamedProfile(string $id, VersionCipher $cipher): Profile
    {
        $this->frozenProfile(new ReversingCipher(), $id);

        return $this->rewritten($id, static function (array $state) use ($id, $cipher): array {
            foreach (['name' => 'Ada', 'email' => 'ada@example.org'] as $field => $value) {
                $state[$field] = [Versions::SEALED => $cipher->seal(json_encode($value, \JSON_THROW_ON_ERROR), \sprintf('phil_record_version|profile|%s|1|%s', $id, $field))];
            }

            return $state;
        });
    }

    /**
     * @param callable(array<string, mixed>): array<string, mixed> $rewrite
     */
    private function rewrittenName(callable $rewrite): Profile
    {
        return $this->rewritten('p', static function (array $state) use ($rewrite): array {
            self::assertIsArray($state['name']);

            /** @var array<string, mixed> $name */
            $name = $state['name'];
            $state['name'] = $rewrite($name);

            return $state;
        });
    }

    /**
     * The profile, read again after its first version is rewritten in the table.
     *
     * @param callable(array<string, mixed>): array<string, mixed> $rewrite
     */
    private function rewritten(string $id, callable $rewrite): Profile
    {
        $state = $rewrite($this->rawState(1, $id));
        $this->manager->getConnection()->update('phil_record_version', ['state' => json_encode($state, \JSON_THROW_ON_ERROR)], ['subject_id' => $id, 'version_number' => 1]);
        $this->manager->clear();
        $profile = $this->manager->find(Profile::class, $id);
        self::assertInstanceOf(Profile::class, $profile);
        $profile->name = 'Grace';

        return $profile;
    }

    /**
     * @return array<string, mixed>
     */
    private function rawState(int $number, string $id = 'p'): array
    {
        $state = $this->manager->getConnection()->fetchOne('SELECT state FROM phil_record_version WHERE subject_id = ? AND version_number = ?', [$id, $number]);
        self::assertIsString($state);
        $decoded = json_decode($state, true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }
}
