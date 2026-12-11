<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Tests\Unit\Infrastructure\Comments;

use Phil\Resource\ResourceReference;
use Phil\WebmentionBundle\Domain\MentionKind;
use Phil\WebmentionBundle\Domain\ValueObject\Author;
use Phil\WebmentionBundle\Infrastructure\Comments\MentionAuthors;
use Phil\WebmentionBundle\Infrastructure\Memory\InMemoryMentionStore;
use Phil\WebmentionBundle\Tests\Fixtures\Web;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(MentionAuthors::class)]
final class MentionAuthorsTest extends TestCase
{
    private function nameOf(?Author $author, string $reference = 'webmention:'.Web::ID): ?string
    {
        $store = new InMemoryMentionStore();
        $store->save(Web::mention()->verified(MentionKind::Reply, $author, '', null, true, Web::at()));

        return new MentionAuthors($store)->name(ResourceReference::fromString($reference));
    }

    public function testTheAuthorIsNamedByTheirHCard(): void
    {
        self::assertSame('Ada', $this->nameOf(Author::of('Ada', 'https://ada.example/')));
    }

    public function testAnAuthorWithoutNameIsTheirAddress(): void
    {
        self::assertSame('ada.example', $this->nameOf(Author::of('', 'https://ada.example/')));
    }

    public function testAReplyWithoutAuthorIsItsSource(): void
    {
        self::assertSame('source.example/notes/1', $this->nameOf(null));
    }

    public function testAnotherAuthorIsNotOneOfTheMentions(): void
    {
        self::assertNull($this->nameOf(Author::of('Ada', null), 'user:'.Web::ID));
        self::assertNull($this->nameOf(Author::of('Ada', null), 'webmention:'.str_repeat('f', 32)));
    }
}
