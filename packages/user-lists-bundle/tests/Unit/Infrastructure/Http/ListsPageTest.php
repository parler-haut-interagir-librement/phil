<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Tests\Unit\Infrastructure\Http;

use Phil\UserLists\ListDefinition;
use Phil\UserLists\RepliesPolicy;
use Phil\UserLists\UserLists;
use Phil\UserLists\Visibility;
use Phil\UserListsBundle\Infrastructure\Http\Exception\ChangeRefused;
use Phil\UserListsBundle\Infrastructure\Http\ListForm;
use Phil\UserListsBundle\Infrastructure\Http\ListsController;
use Phil\UserListsBundle\Infrastructure\Http\Pages;
use Phil\UserListsBundle\Tests\Unit\Fixture\Feed;
use Phil\UserListsBundle\Tests\Unit\Fixture\Stage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * The member's lists, and the form of a new one.
 */
#[CoversClass(ChangeRefused::class)]
#[CoversClass(ListForm::class)]
#[CoversClass(ListsController::class)]
#[CoversClass(Pages::class)]
final class ListsPageTest extends TestCase
{
    public function testAVisitorSignsInFirst(): void
    {
        $this->expectException(AccessDeniedException::class);

        new Stage(null)->get('/lists/');
    }

    public function testNoListYet(): void
    {
        $response = new Stage()->get('/lists/');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['no-store, private', 'noindex'], [$response->headers->get('Cache-Control'), $response->headers->get('X-Robots-Tag')]);
        self::assertStringContainsString('You have no list yet.', Stage::text($response));
        self::assertStringNotContainsString('Download my lists', Stage::text($response));
        self::assertStringNotContainsString('The list is deleted.', Stage::text($response));

        $page = new Crawler((string) $response->getContent());
        self::assertSame('private', $page->filter('input[name=visibility][checked]')->attr('value'));
        self::assertSame('', $page->filter('#phil-user-lists-title')->attr('value'));
        self::assertCount(0, $page->filter('[name=replies_policy], [name=exclusive], [role=alert], [aria-invalid]'));
    }

    public function testTheListsWithHowManyMembersEachHolds(): void
    {
        $stage = new Stage();
        $friends = $stage->list('ada', 'Friends <3', 'bob', 'cleo');
        $stage->list('ada', new ListDefinition('Players', visibility: Visibility::Shared), 'bob');
        $stage->list('bob', 'Not hers');

        $response = $stage->get('/lists/');

        self::assertStringContainsString('My lists Friends <3 · 2 members · private Players · 1 member · shared Download my lists (JSON) New list', Stage::text($response));
        self::assertSame('/lists/'.$friends->id, new Crawler((string) $response->getContent())->filter('main ul a')->first()->attr('href'));
    }

    public function testAListIsDeleted(): void
    {
        self::assertStringContainsString('The list is deleted.', Stage::text(new Stage()->get('/lists/?deleted=1')));
    }

    public function testANewList(): void
    {
        $stage = new Stage();
        $response = $stage->post('/lists/', ['title' => ' Players ', 'description' => "On\r\nThursday", 'visibility' => 'shared', 'exclusive' => '1', 'replies_policy' => 'none']);

        $list = $stage->lists->listsOf('ada')[0];
        self::assertSame([303, '/lists/'.$list->id.'?saved=1'], [$response->getStatusCode(), $response->headers->get('Location')]);
        self::assertSame(['no-store, private', 'noindex'], [$response->headers->get('Cache-Control'), $response->headers->get('X-Robots-Tag')]);
        self::assertEquals(new ListDefinition('Players', "On\nThursday", Visibility::Shared), $list->definition, 'Without a feed, its settings are not read.');
    }

    public function testTheSettingsOfTheFeed(): void
    {
        $stage = new Stage(feed: new Feed());

        $page = new Crawler((string) $stage->get('/lists/')->getContent());
        self::assertSame('list', $page->filter('input[name=replies_policy][checked]')->attr('value'));
        self::assertCount(0, $page->filter('input[name=exclusive][checked]'));

        $stage->post('/lists/', ['title' => 'Players', 'visibility' => 'private', 'exclusive' => '1', 'replies_policy' => 'none']);
        $stage->post('/lists/', ['title' => 'Others', 'visibility' => 'private', 'replies_policy' => 'followed']);

        self::assertEquals(new ListDefinition('Players', exclusive: true, repliesPolicy: RepliesPolicy::None), $stage->lists->listsOf('ada')[0]->definition);
        self::assertEquals(new ListDefinition('Others', repliesPolicy: RepliesPolicy::Followed), $stage->lists->listsOf('ada')[1]->definition);
    }

    public function testTheLongestTitleAndDescription(): void
    {
        $stage = new Stage();
        $stage->post('/lists/', ['title' => str_repeat('é', 100), 'description' => str_repeat('é', 500), 'visibility' => 'private']);

        self::assertCount(1, $stage->lists->listsOf('ada'));
    }

    /**
     * @param array<string, string> $fields
     */
    #[DataProvider('refusals')]
    public function testARefusalShowsWhatWasSentWithTheReason(array $fields, string $reason, string $field): void
    {
        $stage = new Stage(feed: new Feed());
        $response = $stage->post('/lists/', $fields + ['title' => 'Players', 'description' => 'On Thursday', 'visibility' => 'shared', 'exclusive' => '1', 'replies_policy' => 'none']);
        $page = new Crawler((string) $response->getContent());

        self::assertSame(422, $response->getStatusCode());
        self::assertSame($reason, $page->filter('[role=alert]')->text());
        self::assertSame([$field], $page->filter('[aria-invalid=true][aria-describedby="phil-user-lists-error"]')->extract(['name']));
        self::assertSame($fields['title'] ?? 'Players', $page->filter('#phil-user-lists-title')->attr('value'));
        self::assertSame(['shared', 'none', '1'], $page->filter('input[checked]')->extract(['value']));
        self::assertSame([], $stage->lists->listsOf('ada'));
    }

    /**
     * @return iterable<string, array{array<string, string>, string, string}>
     */
    public static function refusals(): iterable
    {
        $title = 'The title is 1 to 100 characters on one line.';
        $description = 'The description is up to 500 characters, without control characters.';

        yield 'an empty title' => [['title' => ''], $title, 'title'];
        yield 'a title too long' => [['title' => str_repeat('a', 101)], $title, 'title'];
        yield 'a title on two lines' => [['title' => "a\nb"], $title, 'title'];
        yield 'a description too long' => [['description' => str_repeat('a', 501)], $description, 'description'];
        yield 'a description with a control character' => [['description' => "a\x07b"], $description, 'description'];
    }

    public function testTheDescriptionSentIsShownAgain(): void
    {
        $response = new Stage()->post('/lists/', ['title' => '', 'description' => 'On <b>Thursday</b>', 'visibility' => 'private']);

        self::assertSame('On <b>Thursday</b>', new Crawler((string) $response->getContent())->filter('textarea')->text());
    }

    public function testTheHundredthListIsTheLast(): void
    {
        $stage = new Stage();

        for ($i = 1; $i < UserLists::MAX_LISTS; ++$i) {
            $stage->list('ada', 'List '.$i);
        }

        self::assertSame(303, $stage->post('/lists/', ['title' => 'The hundredth', 'visibility' => 'private'])->getStatusCode());
        $response = $stage->post('/lists/?deleted=1', ['title' => 'One more', 'visibility' => 'private']);

        self::assertSame(422, $response->getStatusCode());
        self::assertStringContainsString('You already keep 100 lists, the most allowed: delete one first.', Stage::text($response));
        self::assertStringNotContainsString('The list is deleted.', Stage::text($response));
        self::assertSame('One more', new Crawler((string) $response->getContent())->filter('#phil-user-lists-title')->attr('value'));
    }

    /**
     * @param array<string, string> $fields
     * @param array<string, string> $headers
     */
    #[DataProvider('badForms')]
    public function testAFormNobodyWasShownIsRefused(array $fields, array $headers, string $message): void
    {
        $stage = new Stage(feed: new Feed());

        try {
            $stage->post('/lists/', $fields + ['title' => 'Players', 'visibility' => 'private', 'replies_policy' => 'none'], $headers);
            self::fail('The form is refused.');
        } catch (BadRequestHttpException $badRequestHttpException) {
            self::assertSame($message, $badRequestHttpException->getMessage());
            self::assertSame([], $stage->lists->listsOf('ada'));
        }
    }

    /**
     * @return iterable<string, array{array<string, string>, array<string, string>, string}>
     */
    public static function badForms(): iterable
    {
        $expired = 'The form expired: load the page again.';

        yield 'without a token' => [['_token' => ''], [], $expired];
        yield 'with a wrong token' => [['_token' => 'token-of-another'], [], $expired];
        yield 'from another site' => [[], ['Sec-Fetch-Site' => 'cross-site'], $expired];
        yield 'an unknown visibility' => [['visibility' => 'public'], [], 'No such visibility.'];
        yield 'an unknown choice of replies' => [['replies_policy' => 'all'], [], 'No such choice of replies.'];
    }

    public function testAFormOfTheSiteItself(): void
    {
        self::assertSame(303, new Stage()->post('/lists/', ['title' => 'Players', 'visibility' => 'private'], ['Sec-Fetch-Site' => 'same-origin'])->getStatusCode());
    }

    public function testATitleSentAsAnArrayIsRefused(): void
    {
        $this->expectException(BadRequestException::class);

        new Stage()->post('/lists/', ['title' => ['Players'], 'visibility' => 'private']);
    }

    public function testThePageInFrench(): void
    {
        $stage = new Stage(feed: new Feed());
        $stage->translator->setLocale('fr');
        $stage->list('ada', 'Amis', 'bob');

        self::assertStringContainsString('Mes listes Amis · 1 membre · privée', Stage::text($stage->get('/lists/')));
    }
}
