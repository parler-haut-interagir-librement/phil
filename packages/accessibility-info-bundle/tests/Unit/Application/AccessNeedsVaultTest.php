<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfoBundle\Tests\Unit\Application;

use Closure;
use Override;
use Phil\AccessibilityInfo\Feature;
use Phil\AccessibilityInfoBundle\Application\AccessNeedsVault;
use Phil\AccessibilityInfoBundle\Domain\Exception\InvalidAccessNeeds;
use Phil\AccessibilityInfoBundle\Domain\Exception\UnreadableAccessNeeds;
use Phil\AccessibilityInfoBundle\Domain\ValueObject\AccessNeeds;
use Phil\AccessibilityInfoBundle\Domain\ValueObject\InfoKey;
use Phil\AccessibilityInfoBundle\Infrastructure\Memory\InMemoryAccessNeedsStore;
use Phil\AccessibilityInfoBundle\Tests\Unit\Fixture\ContextSealer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(AccessNeedsVault::class)]
#[CoversClass(UnreadableAccessNeeds::class)]
final class AccessNeedsVaultTest extends TestCase
{
    private InMemoryAccessNeedsStore $store;

    private AccessNeedsVault $vault;

    private InfoKey $salon;

    #[Override]
    protected function setUp(): void
    {
        $this->store = new InMemoryAccessNeedsStore();
        $this->vault = new AccessNeedsVault($this->store, new ContextSealer());
        $this->salon = InfoKey::of('salon');
    }

    public function testTheNeedsAreKeptSealedAndReadBack(): void
    {
        $needs = AccessNeeds::of([Feature::QuebecSignLanguage], true, 'Front row');
        $this->vault->declare($this->salon, 'ada', $needs);

        self::assertEquals($needs, $this->vault->of($this->salon, 'ada'));
        self::assertNull($this->vault->of($this->salon, 'grace'));
        self::assertNull($this->vault->of(InfoKey::of('other'), 'ada'));
        self::assertSame(
            base64_encode('phil_accessibility_info.access_needs:salon:ada')."\n".'{"features":["lsq"],"support_person":true,"note":"Front row"}',
            $this->store->get($this->salon, 'ada'),
        );
    }

    public function testDeclaringNoNeedWithdrawsTheOldOnes(): void
    {
        $this->vault->declare($this->salon, 'ada', AccessNeeds::of([Feature::Braille]));
        $this->vault->declare($this->salon, 'ada', AccessNeeds::of([]));

        self::assertNull($this->store->get($this->salon, 'ada'));
    }

    public function testTheParticipantWithdrawsTheirNeeds(): void
    {
        $this->vault->declare($this->salon, 'ada', AccessNeeds::of([Feature::Braille]));
        $this->vault->declare($this->salon, 'grace', AccessNeeds::of([Feature::Braille]));
        $this->vault->withdraw($this->salon, 'ada');

        self::assertNull($this->vault->of($this->salon, 'ada'));
        self::assertNotNull($this->vault->of($this->salon, 'grace'));
    }

    public function testAllOpensTheNeedsOfEachParticipant(): void
    {
        $braille = AccessNeeds::of([Feature::Braille]);
        $companion = AccessNeeds::of([], true);
        $this->vault->declare($this->salon, 'grace', $braille);
        $this->vault->declare($this->salon, '42', $companion);
        $this->vault->declare(InfoKey::of('other'), 'ada', $braille);

        self::assertEquals(['42' => $companion, 'grace' => $braille], $this->vault->all($this->salon));
        self::assertSame([], $this->vault->all(InfoKey::of('empty')));
    }

    public function testNeedsMovedToAnotherParticipantDoNotOpen(): void
    {
        $this->vault->declare($this->salon, 'ada', AccessNeeds::of([Feature::Braille]));
        $this->store->put($this->salon, 'grace', (string) $this->store->get($this->salon, 'ada'));

        $this->expectException(UnreadableAccessNeeds::class);

        $this->vault->of($this->salon, 'grace');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notNeeds(): iterable
    {
        yield 'not JSON' => ['{'];
        yield 'JSON of something else' => ['{"name":"Ada"}'];
    }

    #[DataProvider('notNeeds')]
    public function testSomethingElseSealedIsUnreadable(string $plaintext): void
    {
        $this->store->put($this->salon, 'ada', new ContextSealer()->seal($plaintext, 'phil_accessibility_info.access_needs:salon:ada'));

        try {
            $this->vault->all($this->salon);
            self::fail('The needs are unreadable.');
        } catch (UnreadableAccessNeeds $unreadableAccessNeeds) {
            self::assertSame('Sealed access needs open on something other than access needs.', $unreadableAccessNeeds->getMessage());
            self::assertNotNull($unreadableAccessNeeds->getPrevious());
        }
    }

    public function testAParticipantIdentifierIsAtMost191Characters(): void
    {
        $longest = str_repeat('é', 191);
        $this->vault->declare($this->salon, $longest, AccessNeeds::of([Feature::Braille]));

        self::assertNotNull($this->vault->of($this->salon, $longest));
    }

    /**
     * @return iterable<string, array{Closure(AccessNeedsVault, InfoKey, string): mixed}>
     */
    public static function operations(): iterable
    {
        yield 'declare' => [static function (AccessNeedsVault $vault, InfoKey $key, string $participant): mixed {
            $vault->declare($key, $participant, AccessNeeds::of([Feature::Braille]));

            return null;
        }];
        yield 'of' => [static fn (AccessNeedsVault $vault, InfoKey $key, string $participant): mixed => $vault->of($key, $participant)];
        yield 'everythingOf' => [static fn (AccessNeedsVault $vault, InfoKey $key, string $participant): mixed => $vault->everythingOf($participant)];
        yield 'forget' => [static fn (AccessNeedsVault $vault, InfoKey $key, string $participant): mixed => $vault->forget($participant)];
        yield 'withdraw' => [static function (AccessNeedsVault $vault, InfoKey $key, string $participant): mixed {
            $vault->withdraw($key, $participant);

            return null;
        }];
    }

    /**
     * @param Closure(AccessNeedsVault, InfoKey, string): mixed $operation
     */
    #[DataProvider('operations')]
    public function testAnEmptyParticipantIsRefused(Closure $operation): void
    {
        $this->expectException(InvalidAccessNeeds::class);
        $this->expectExceptionMessageIsOrContains('A participant identifier is 1 to 191 characters.');

        $operation($this->vault, $this->salon, '');
    }

    /**
     * @param Closure(AccessNeedsVault, InfoKey, string): mixed $operation
     */
    #[DataProvider('operations')]
    public function testATooLongParticipantIsRefused(Closure $operation): void
    {
        $this->expectException(InvalidAccessNeeds::class);

        $operation($this->vault, $this->salon, str_repeat('é', 192));
    }
}
