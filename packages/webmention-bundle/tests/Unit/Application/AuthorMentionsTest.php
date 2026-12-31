<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Tests\Unit\Application;

use Phil\WebmentionBundle\Application\AddressSubjects;
use Phil\WebmentionBundle\Application\AuthorMentions;
use Phil\WebmentionBundle\Application\Mentions;
use Phil\WebmentionBundle\Domain\Contract\MentionStore;
use Phil\WebmentionBundle\Domain\Mention;
use Phil\WebmentionBundle\Domain\MentionKind;
use Phil\WebmentionBundle\Domain\ValueObject\Author;
use Phil\WebmentionBundle\Infrastructure\Memory\InMemoryMentionStore;
use Phil\WebmentionBundle\Tests\Fixtures\Web;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(AuthorMentions::class)]
#[CoversClass(AddressSubjects::class)]
final class AuthorMentionsTest extends TestCase
{
    #[TestWith(['https://ada.example/', 'https://ada.example/notes/1', true])]
    #[TestWith(['https://ada.example/', 'https://ada.example/?p=1', true])]
    #[TestWith(['https://ada.example/', 'http://ada.example/', true])]
    #[TestWith(['https://ada.example/', 'https://ada.example:8443/', false])]
    #[TestWith(['https://ada.example/', 'https://www.ada.example/', false])]
    #[TestWith(['https://host.example/~ada', 'https://host.example/~ada', true])]
    #[TestWith(['https://host.example/~ada', 'https://host.example/~ada/notes', true])]
    #[TestWith(['https://host.example/~ada/', 'https://host.example/%7Eada#bio', true])]
    #[TestWith(['https://host.example/~ada', 'https://host.example/~adam', false])]
    #[TestWith(['https://host.example/~ada', 'https://host.example/', false])]
    #[TestWith(['https://host.example/ada', 'https://host.example/blog/ada', false])]
    #[TestWith(['https://host.example/?author=3', 'https://host.example/?author=3', true])]
    #[TestWith(['https://host.example/?author=3', 'https://host.example/?author=4', false])]
    #[TestWith(['https://host.example/?author=3', 'https://host.example/', false])]
    #[TestWith(['https://host.example/?author=3', 'https://host.example/notes?author=3', false])]
    public function testAnAddressCoversWhatIsUnderIt(string $address, string $page, bool $covered): void
    {
        $subject = [Web::url($address)];

        self::assertCount($covered ? 1 : 0, $this->mentions(Web::mention($page))->of($subject), 'by its source');
        self::assertCount($covered ? 1 : 0, $this->mentions($this->by(Web::mention(), $page))->of($subject), 'by its author');
    }

    public function testEveryPageOfTheStoreIsRead(): void
    {
        $store = new InMemoryMentionStore();

        foreach (range(1, 501) as $number) {
            $store->save(Web::mention(id: \sprintf('%032x', $number)));
        }

        $mentions = new AuthorMentions($store, new Mentions($store));
        self::assertCount(501, $mentions->of([Web::url('https://other.example/'), Web::url('https://source.example/')]));

        $mentions->forget([Web::url('https://other.example/')]);
        self::assertCount(500, $store->after(null, 500));
        $mentions->forget([Web::url('https://source.example/')]);
        self::assertSame([], $store->after(null, 1));
    }

    public function testNoAddressHasNoMention(): void
    {
        $store = $this->createMock(MentionStore::class);
        $store->expects($this->never())->method('after');

        self::assertSame([], new AuthorMentions($store, new Mentions($store))->of([]));
    }

    public function testASubjectIsReadAsAnAddress(): void
    {
        self::assertEquals([Web::url('https://ada.example/')], new AddressSubjects()->addressesOf('https://ada.example'));
        self::assertSame([], new AddressSubjects()->addressesOf('user:42'));
        self::assertSame([], new AddressSubjects()->addressesOf('http://localhost/'));
    }

    private function mentions(Mention $mention): AuthorMentions
    {
        $store = new InMemoryMentionStore();
        $store->save($mention);

        return new AuthorMentions($store, new Mentions($store));
    }

    private function by(Mention $mention, string $author): Mention
    {
        return $mention->verified(MentionKind::Reply, Author::of('Ada', $author), 'Hello', null, true, Web::at());
    }
}
