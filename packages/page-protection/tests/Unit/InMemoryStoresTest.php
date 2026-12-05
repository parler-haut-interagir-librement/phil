<?php

declare(strict_types=1);

namespace Phil\PageProtection\Tests\Unit;

use DateTimeImmutable;
use Phil\PageProtection\Gesture;
use Phil\PageProtection\InMemoryInclusions;
use Phil\PageProtection\InMemoryProtectionStore;
use Phil\PageProtection\Protection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InMemoryProtectionStore::class)]
#[CoversClass(InMemoryInclusions::class)]
final class InMemoryStoresTest extends TestCase
{
    public function testOneProtectionForEachSubjectAndGesture(): void
    {
        $store = new InMemoryProtectionStore();
        $edit = $this->protection('page:1', Gesture::Edit, 'autoconfirmed');
        $move = $this->protection('page:1', Gesture::Move);
        $store->save($edit);
        $store->save($move);

        $changed = $this->protection('page:1', Gesture::Edit, 'sysop');
        $store->save($changed);

        self::assertSame($changed, $store->find('page:1', Gesture::Edit));
        self::assertSame($move, $store->find('page:1', Gesture::Move));
        self::assertNull($store->find('page:1', Gesture::Delete));
        self::assertNull($store->find('page:2', Gesture::Edit));
        self::assertSame([$changed, $move], $store->ofSubjects(['page:1']));
    }

    public function testSeveralSubjectsAreReadAtOnce(): void
    {
        $store = new InMemoryProtectionStore();
        $one = $this->protection('page:1', Gesture::Edit);
        $two = $this->protection('page:2', Gesture::Delete);
        $three = $this->protection('page:3', Gesture::Edit);
        $store->save($one);
        $store->save($two);
        $store->save($three);

        self::assertSame([$one, $three], $store->ofSubjects(['page:1', 'page:3', 'page:4']));
        self::assertSame([], $store->ofSubjects([]));
    }

    public function testARemovedProtectionIsGone(): void
    {
        $store = new InMemoryProtectionStore();
        $move = $this->protection('page:1', Gesture::Move);
        $store->save($this->protection('page:1', Gesture::Edit));
        $store->save($move);
        $store->remove('page:1', Gesture::Edit);

        self::assertNull($store->find('page:1', Gesture::Edit));
        self::assertSame([$move], $store->ofSubjects(['page:1']));

        $store->remove('page:1', Gesture::Move);
        $store->remove('page:9', Gesture::Move);

        self::assertSame([], $store->ofSubjects(['page:1']));
        self::assertSame([], $store->expired(new DateTimeImmutable('2999-01-01'), 10));
    }

    public function testTheEndedProtectionsComeOldestEndFirstUpToTheLimit(): void
    {
        $store = new InMemoryProtectionStore();
        $late = $this->protection('page:1', Gesture::Edit, until: '2026-12-05');
        $early = $this->protection('page:2', Gesture::Edit, until: '2026-12-03');
        $middle = $this->protection('page:3', Gesture::Move, until: '2026-12-04');
        $store->save($late);
        $store->save($early);
        $store->save($middle);
        $store->save($this->protection('page:4', Gesture::Edit));
        $store->save($this->protection('page:5', Gesture::Edit, until: '2026-12-09'));

        self::assertSame([$early, $middle, $late], $store->expired(new DateTimeImmutable('2026-12-05'), 10));
        self::assertSame([$early, $middle], $store->expired(new DateTimeImmutable('2026-12-05'), 2));
        self::assertSame([$early], $store->expired(new DateTimeImmutable('2026-12-03'), 10));
    }

    public function testAMemberIsReplacedAndTheProtectionsStay(): void
    {
        $store = new InMemoryProtectionStore();
        $store->save($this->protection('page:1', Gesture::Edit));
        $store->save($this->protection('page:1', Gesture::Move));

        $other = new Protection('page:2', Gesture::Edit, 'sysop', 'Spam', 'other', new DateTimeImmutable('2026-12-01'));
        $store->save($other);

        self::assertSame(2, $store->replaceMember('admin', 'erased-1'));
        self::assertSame('erased-1', $store->find('page:1', Gesture::Edit)?->protectedBy);
        self::assertSame('erased-1', $store->find('page:1', Gesture::Move)?->protectedBy);
        self::assertSame($other, $store->find('page:2', Gesture::Edit));
        self::assertSame(0, $store->replaceMember('admin', 'erased-1'));
    }

    public function testTheIncludersAreFoundEachOnce(): void
    {
        $inclusions = new InMemoryInclusions(['template:a' => ['page:1']])
            ->with('template:a', 'page:2', 'page:1')
            ->with('template:b', 'page:2', 'page:3');

        self::assertSame(['page:1', 'page:2'], $inclusions->includersOf(['template:a']));
        self::assertSame(['page:1', 'page:2', 'page:3'], $inclusions->includersOf(['template:a', 'template:b', 'page:9']));
        self::assertSame([], $inclusions->includersOf([]));
        self::assertSame([], new InMemoryInclusions()->includersOf(['template:a']));
    }

    public function testIncludersGivenByNameAddToTheFormerOnes(): void
    {
        $inclusions = new InMemoryInclusions()->with('template:a', first: 'page:1')->with('template:a', first: 'page:2');

        self::assertSame(['page:1', 'page:2'], $inclusions->includersOf(['template:a']));
    }

    public function testAddingInclusionsKeepsTheFormerOnes(): void
    {
        $inclusions = new InMemoryInclusions();
        $with = $inclusions->with('template:a', 'page:1');

        self::assertSame([], $inclusions->includersOf(['template:a']));
        self::assertSame(['page:1'], $with->includersOf(['template:a']));
    }

    private function protection(string $subject, Gesture $gesture, string $level = 'sysop', ?string $until = null): Protection
    {
        return new Protection($subject, $gesture, $level, 'Edit war', 'admin', new DateTimeImmutable('2026-12-01'), null === $until ? null : new DateTimeImmutable($until));
    }
}
