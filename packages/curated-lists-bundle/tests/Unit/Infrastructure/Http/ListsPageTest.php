<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Tests\Unit\Infrastructure\Http;

use Phil\CuratedLists\Access;
use Phil\CuratedLists\AnyMemberPolicy;
use Phil\CuratedLists\CuratedLists;
use Phil\CuratedLists\ListDefinition;
use Phil\CuratedListsBundle\Infrastructure\Http\Exception\ChangeRefused;
use Phil\CuratedListsBundle\Infrastructure\Http\ListForm;
use Phil\CuratedListsBundle\Infrastructure\Http\ListsController;
use Phil\CuratedListsBundle\Infrastructure\Http\Pages;
use Phil\CuratedListsBundle\Tests\Unit\Fixture\Members;
use Phil\CuratedListsBundle\Tests\Unit\Fixture\Stage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * The member's lists, and the form of a new one.
 */
#[CoversClass(ListsController::class)]
#[CoversClass(ListForm::class)]
#[CoversClass(Pages::class)]
#[CoversClass(ChangeRefused::class)]
final class ListsPageTest extends TestCase
{
    private const array FORM = ['title' => 'Games', 'description' => '', 'access' => 'private'];

    public function testTheListsTheyOwnAndThoseTheyShare(): void
    {
        $stage = new Stage();
        $own = $stage->list();
        $public = $stage->list('ada', new ListDefinition('Board <b>games</b>', '', Access::Closed));
        $shared = $stage->list('bob', new ListDefinition('Ours', '', Access::Open));
        $stage->list('bob', new ListDefinition('His', '', Access::Open));
        $stage->lists->inviteCollaborator('bob', $shared->id, 'ada');
        $stage->lists->acceptInvitation('ada', $shared->id);

        $response = $stage->get('/lists/');
        $page = new Crawler((string) $response->getContent());

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['no-store, private', 'noindex'], [$response->headers->get('Cache-Control'), $response->headers->get('X-Robots-Tag')]);
        self::assertSame('My lists', $page->filter('title')->text());
        self::assertStringStartsWith('My lists My lists Games · private Board <b>games</b> · closed Lists I curate with others Ours · open New list Title Description (optional) Who sees the list and adds to it Private: its curators only Closed: anyone sees it, its curators add to it Ranked: number its entries Create the list', Stage::text($response));
        self::assertSame(['/lists/'.$own->id, '/lists/'.$public->id, '/lists/'.$shared->id], $page->filter('a')->extract(['href']));
        self::assertSame(['private'], $page->filter('input[name=access][checked]')->extract(['value']));
        self::assertCount(0, $page->filter('input[name=ranked][checked], [role=status], [role=alert], [aria-invalid]'));
    }

    public function testNoListYet(): void
    {
        self::assertStringStartsWith('My lists My lists You have no list yet. New list', Stage::text(new Stage()->get('/lists/')));
    }

    #[TestWith(['deleted', 'The list is deleted.'])]
    #[TestWith(['left', 'You no longer curate the list.'])]
    #[TestWith(['declined', 'You declined the invitation.'])]
    public function testWhatWasJustDone(string $done, string $message): void
    {
        $page = new Crawler((string) new Stage()->get('/lists/?'.$done.'=1')->getContent());

        self::assertSame($message, $page->filter('[role=status]')->text());
        self::assertCount(0, new Crawler((string) new Stage()->get('/lists/?'.$done.'=2')->getContent())->filter('[role=status]'));
        self::assertCount(0, new Crawler((string) new Stage()->post('/lists/?'.$done.'=1', ['title' => ''] + self::FORM)->getContent())->filter('[role=status]'));
    }

    public function testAnInvitationIsShownBeforeItIsAnswered(): void
    {
        $stage = new Stage('bob', new Members(['ghost']));
        $private = $stage->list('ada', new ListDefinition('Board <b>games</b>', "To\nplay"), 'chess');
        $hidden = $stage->list('ghost', new ListDefinition('Haunted', '', Access::Closed));
        $stage->lists->inviteCollaborator('ada', $private->id, 'bob');
        $stage->lists->inviteCollaborator('ghost', $hidden->id, 'bob');

        $response = $stage->get('/lists/');
        $page = new Crawler((string) $response->getContent());

        self::assertStringStartsWith('My lists My lists Invitations If you accept, you see the list, even a private one, and add, annotate, move and remove any of its entries. The people who curate it see your name. You may leave it at any time. Board <b>games</b> · private · A list by ADA To play Accept Decline Haunted · closed Accept Decline Lists I own You have no list yet. New list', Stage::text($response));
        self::assertSame(['Accept to curate “Board <b>games</b>”', 'Decline to curate “Board <b>games</b>”', 'Accept to curate “Haunted”', 'Decline to curate “Haunted”'], $page->filter('button[aria-label]')->extract(['aria-label']));
        self::assertSame([$private->id, $hidden->id], $page->filter('input[name=list]')->extract(['value']));
    }

    public function testAMemberAccepts(): void
    {
        $stage = new Stage('bob');
        $list = $stage->list('ada');
        $stage->lists->inviteCollaborator('ada', $list->id, 'bob');

        foreach (['once', 'sent twice'] as $time) {
            $response = $stage->post('/lists/', ['action' => 'accept', 'list' => $list->id]);

            self::assertSame([303, '/lists/'.$list->id.'?joined=1'], [$response->getStatusCode(), $response->headers->get('Location')], $time);
        }

        self::assertSame(['bob'], $stage->lists->get('ada', $list->id)->collaborators);
        self::assertSame([], $stage->lists->listsOf('bob'));
    }

    public function testAMemberDeclines(): void
    {
        $stage = new Stage('bob');
        $list = $stage->list('ada');
        $stage->lists->inviteCollaborator('ada', $list->id, 'bob');

        foreach (['once', 'sent twice'] as $time) {
            $response = $stage->post('/lists/', ['action' => 'decline', 'list' => $list->id]);

            self::assertSame([303, '/lists/?declined=1'], [$response->getStatusCode(), $response->headers->get('Location')], $time);
        }

        self::assertSame([[], []], [$stage->lists->get('ada', $list->id)->collaborators, $stage->lists->get('ada', $list->id)->invited]);
    }

    #[TestWith(['accept', '01KBQ8Z0000000000000000000'])]
    #[TestWith(['accept', 'no list'])]
    #[TestWith(['decline', 'no list'])]
    public function testAnInvitationThatIsGone(string $action, string $list): void
    {
        $response = new Stage()->post('/lists/', ['action' => $action, 'list' => $list, 'title' => 'Not shown']);
        $page = new Crawler((string) $response->getContent());

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('This invitation no longer exists.', $page->filter('[role=alert]')->text());
        self::assertSame('', $page->filter('input[name=title]')->attr('value'));
        self::assertSame(['private'], $page->filter('input[name=access][checked]')->extract(['value']));
    }

    public function testAnAnswerIsYesOrNo(): void
    {
        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessageIsOrContains('No such change.');

        new Stage()->post('/lists/', ['action' => 'later'] + self::FORM);
    }

    public function testAVisitorSignsInFirst(): void
    {
        $this->expectException(AccessDeniedException::class);

        new Stage(null)->get('/lists/');
    }

    public function testANewList(): void
    {
        $stage = new Stage();
        $response = $stage->post('/lists/', ['title' => ' Games ', 'description' => "To\r\nplay", 'access' => 'closed', 'ranked' => '1']);
        $list = $stage->lists->listsOf('ada')[0];

        self::assertSame([303, '/lists/'.$list->id.'?saved=1'], [$response->getStatusCode(), $response->headers->get('Location')]);
        self::assertSame(['no-store, private', 'noindex'], [$response->headers->get('Cache-Control'), $response->headers->get('X-Robots-Tag')]);
        self::assertEquals(new ListDefinition('Games', "To\nplay", Access::Closed, true), $list->definition);
    }

    #[DataProvider('bounds')]
    public function testTheLongestTextsAreTaken(string $character): void
    {
        $stage = new Stage();
        $stage->post('/lists/', ['title' => str_repeat($character, 100), 'description' => str_repeat($character, 1000), 'access' => 'private']);

        self::assertEquals(new ListDefinition(str_repeat($character, 100), str_repeat($character, 1000)), $stage->lists->listsOf('ada')[0]->definition);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function bounds(): iterable
    {
        yield 'a letter' => ['a'];
        yield 'an accent' => ['é'];
    }

    /**
     * @param array<string, string> $fields
     */
    #[DataProvider('refusals')]
    public function testARefusedFormIsShownAsItWasSent(array $fields, string $field, string $message): void
    {
        $stage = new Stage();
        $sent = $fields + ['title' => 'Games', 'description' => 'To play', 'access' => 'closed', 'ranked' => '1'];
        $response = $stage->post('/lists/', $sent);
        $page = new Crawler((string) $response->getContent());

        self::assertSame(422, $response->getStatusCode());
        self::assertSame($message, $page->filter('#phil-curated-lists-error[role=alert]')->text());
        self::assertSame([$field], $page->filter('[aria-invalid=true][aria-describedby="phil-curated-lists-error"]')->extract(['name']));
        self::assertSame(['closed'], $page->filter('input[name=access][checked]')->extract(['value']));
        self::assertCount(1, $page->filter('input[name=ranked][checked]'));
        self::assertSame([], $stage->lists->listsOf('ada'));

        if (mb_check_encoding($sent[$field], 'UTF-8')) {
            self::assertSame($sent['title'], $page->filter('input[name=title]')->attr('value'));
            self::assertSame($sent['description'], $page->filter('textarea')->text(normalizeWhitespace: false));
        }
    }

    /**
     * @return iterable<string, array{array<string, string>, string, string}>
     */
    public static function refusals(): iterable
    {
        $title = 'The title is 1 to 100 characters on one line.';
        $description = 'The description is up to 1000 characters, without control characters.';

        yield 'no title' => [['title' => ''], 'title', $title];
        yield 'a blank title' => [['title' => '  '], 'title', $title];
        yield 'a title too long' => [['title' => str_repeat('é', 101)], 'title', $title];
        yield 'a title on two lines' => [['title' => "Two\nlines"], 'title', $title];
        yield 'a title that is not UTF-8' => [['title' => "a\xFFb"], 'title', $title];
        yield 'a description too long' => [['description' => str_repeat('é', 1001)], 'description', $description];
        yield 'a description with a bell' => [['description' => "a\x07b"], 'description', $description];
    }

    public function testTheListTooMany(): void
    {
        $stage = new Stage();

        for ($made = 0; $made < CuratedLists::MAX_LISTS; ++$made) {
            $stage->list();
        }

        $response = $stage->post('/lists/', ['title' => 'One more'] + self::FORM);
        $page = new Crawler((string) $response->getContent());

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('You already own 200 lists, the most allowed: delete one first.', $page->filter('[role=alert]')->text());
        self::assertSame('One more', $page->filter('input[name=title]')->attr('value'));
        self::assertCount(0, $page->filter('[aria-invalid]'));
    }

    #[TestWith(['everyone'])]
    #[TestWith([''])]
    #[TestWith(['open'])]
    public function testAnAccessTheFormDoesNotOffer(string $access): void
    {
        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessageIsOrContains('No such access.');

        new Stage()->post('/lists/', ['access' => $access] + self::FORM);
    }

    public function testAPolicyOffersTheOpenAccess(): void
    {
        $stage = new Stage(policy: new AnyMemberPolicy());

        self::assertSame(['private', 'closed', 'open'], new Crawler((string) $stage->get('/lists/')->getContent())->filter('input[name=access]')->extract(['value']));

        $stage->post('/lists/', ['access' => 'open'] + self::FORM);
        self::assertSame(Access::Open, $stage->lists->listsOf('ada')[0]->definition->access);
    }

    #[TestWith(['title'])]
    #[TestWith(['description'])]
    #[TestWith(['access'])]
    #[TestWith(['ranked'])]
    #[TestWith(['action'])]
    #[TestWith(['_token'])]
    public function testAFieldIsOneText(string $field): void
    {
        $this->expectException(BadRequestException::class);

        new Stage()->post('/lists/', [$field => ['nested']] + self::FORM);
    }

    /**
     * @param array<string, string> $fields
     * @param array<string, string> $headers
     */
    #[DataProvider('forgeries')]
    public function testAFormOfAnotherSiteIsRefused(array $fields, array $headers): void
    {
        $stage = new Stage();

        try {
            $stage->post('/lists/', $fields + self::FORM, $headers);
            self::fail('The form is not from here.');
        } catch (BadRequestHttpException $badRequestHttpException) {
            self::assertSame('The form expired: load the page again.', $badRequestHttpException->getMessage());
            self::assertSame([], $stage->lists->listsOf('ada'));
        }
    }

    /**
     * @return iterable<string, array{array<string, string>, array<string, string>}>
     */
    public static function forgeries(): iterable
    {
        yield 'no token' => [['_token' => ''], []];
        yield 'another token' => [['_token' => 'token-of-login'], []];
        yield 'a good token from another site' => [[], ['Sec-Fetch-Site' => 'cross-site']];
    }

    public function testAFormOfTheSiteSaysSo(): void
    {
        self::assertSame(303, new Stage()->post('/lists/', self::FORM, ['Sec-Fetch-Site' => 'same-origin'])->getStatusCode());
    }
}
