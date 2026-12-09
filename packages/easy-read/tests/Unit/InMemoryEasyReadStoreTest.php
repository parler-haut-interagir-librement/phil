<?php

declare(strict_types=1);

namespace Phil\EasyRead\Tests\Unit;

use DateTimeImmutable;
use Phil\EasyRead\Audience;
use Phil\EasyRead\ContentRef;
use Phil\EasyRead\InMemoryEasyReadStore;
use Phil\EasyRead\Level;
use Phil\EasyRead\Review;
use Phil\EasyRead\ReviewerRole;
use Phil\EasyRead\Status;
use Phil\EasyRead\Version;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InMemoryEasyReadStore::class)]
final class InMemoryEasyReadStoreTest extends TestCase
{
    public function testAVersionIsFoundAndReplaced(): void
    {
        $store = new InMemoryEasyReadStore();
        $version = $this->version('01JEXAMPKE0000000000000001', 'page:1');

        self::assertNull($store->find($version->id));

        $store->save($version);
        self::assertSame($version, $store->find($version->id));

        $replaced = $version->with(Status::InReview, $version->updatedAt);
        $store->save($replaced);
        self::assertSame($replaced, $store->find($version->id));
        self::assertSame([$replaced], $store->versionsOf(new ContentRef('page', '1'), 10, 0));
    }

    public function testTheVersionsOfAContentItemAreReadInOrderByPage(): void
    {
        $store = new InMemoryEasyReadStore();
        $a = $this->version('01JEXAMPKE0000000000000001', 'page:1');
        $other = $this->version('01JEXAMPKE0000000000000002', 'page:2');
        $b = $this->version('01JEXAMPKE0000000000000003', 'page:1');
        $c = $this->version('01JEXAMPKE0000000000000004', 'page:1');

        foreach ([$a, $other, $b, $c] as $version) {
            $store->save($version);
        }

        $page = new ContentRef('page', '1');

        self::assertSame([$a, $b, $c], $store->versionsOf($page, 10, 0));
        self::assertSame([$b], $store->versionsOf($page, 1, 1));
        self::assertSame([$b, $c], $store->versionsOf($page, 2, 1));
        self::assertSame([], $store->versionsOf($page, 1, 3));
    }

    public function testTheValidatedVersionIsFoundByContentLevelAndLocale(): void
    {
        $store = new InMemoryEasyReadStore();
        $validated = $this->version('01JEXAMPKE0000000000000001', 'page:1', Status::Validated);
        $store->save($this->version('01JEXAMPKE0000000000000002', 'page:1', Status::Superseded));
        $store->save($this->version('01JEXAMPKE0000000000000003', 'page:1', Status::Validated, Level::EasyRead));
        $store->save($this->version('01JEXAMPKE0000000000000004', 'page:1', Status::Validated, Level::PlainLanguage, 'en'));
        $store->save($this->version('01JEXAMPKE0000000000000005', 'page:2', Status::Validated));
        $store->save($validated);

        self::assertSame($validated, $store->findValidated(new ContentRef('page', '1'), Level::PlainLanguage, 'fr'));
        self::assertNull($store->findValidated(new ContentRef('page', '3'), Level::PlainLanguage, 'fr'));
        self::assertNull($store->findValidated(new ContentRef('page', '1'), Level::PlainLanguage, 'de'));
    }

    public function testAMembersVersionsAreFoundAndForgotten(): void
    {
        $store = new InMemoryEasyReadStore();
        $written = $this->version('01JEXAMPKE0000000000000001', 'page:1', author: 'ana');
        $reviewed = $this->version('01JEXAMPKE0000000000000002', 'page:1', author: 'bo', reviewer: 'ana');
        $other = $this->version('01JEXAMPKE0000000000000003', 'page:2', author: 'bo');

        foreach ([$written, $reviewed, $other] as $version) {
            $store->save($version);
        }

        self::assertSame([$written, $reviewed], $store->versionsInvolving('ana'));

        $store->forgetMember('ana');

        self::assertSame([], $store->versionsInvolving('ana'));
        self::assertNull($store->find($written->id)?->author);
        self::assertNull($store->find($reviewed->id)?->reviews[0]->reviewer);
        self::assertSame('bo', $store->find($reviewed->id)?->author);
        self::assertSame([$reviewed->id, $other->id], array_map(static fn (Version $version): string => $version->id, $store->versionsInvolving('bo')));
    }

    public function testAContentItemIsForgotten(): void
    {
        $store = new InMemoryEasyReadStore();
        $store->save($this->version('01JEXAMPKE0000000000000001', 'page:1'));

        $other = $this->version('01JEXAMPKE0000000000000002', 'page:2');
        $store->save($other);
        $store->forgetContent(new ContentRef('page', '1'));

        self::assertNull($store->find('01JEXAMPKE0000000000000001'));
        self::assertSame($other, $store->find($other->id));
        self::assertSame([$other], $store->versionsOf(new ContentRef('page', '2'), 10, 0));
    }

    private function version(string $id, string $content, Status $status = Status::Draft, Level $level = Level::PlainLanguage, string $locale = 'fr', string $author = 'ana', ?string $reviewer = null): Version
    {
        $at = new DateTimeImmutable('2026-12-05T10:00:00+00:00');

        return new Version(
            $id,
            ContentRef::fromKey($content),
            $level,
            $locale,
            new Audience('Parents', ['Long sentences']),
            'Vous recevez une lettre.',
            'r1',
            $author,
            null,
            $status,
            $at,
            $at,
            [],
            null === $reviewer ? [] : [new Review($reviewer, ReviewerRole::Editor, true, null, $at)],
        );
    }
}
