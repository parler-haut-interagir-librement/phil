<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Tests\Unit\Infrastructure\Http;

use DateTimeImmutable;
use DateTimeZone;
use Override;
use Phil\ShareLinks\ShareLink;
use Phil\ShareLinks\Visitor;
use Phil\ShareLinksBundle\Infrastructure\Http\LinkAddress;
use Phil\ShareLinksBundle\Infrastructure\Http\ManageController;
use Phil\ShareLinksBundle\Infrastructure\Http\Pages;
use Phil\ShareLinksBundle\Tests\Unit\Fixture\Web;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

#[CoversClass(ManageController::class)]
#[CoversClass(Pages::class)]
#[CoversClass(LinkAddress::class)]
final class ManageControllerTest extends TestCase
{
    private Web $web;

    private ManageController $controller;

    private string $timezone;

    #[Override]
    protected function setUp(): void
    {
        $this->web = new Web();
        $this->controller = $this->web->manage();
        $this->timezone = date_default_timezone_get();
        date_default_timezone_set('America/Toronto');
    }

    #[Override]
    protected function tearDown(): void
    {
        date_default_timezone_set($this->timezone);
    }

    public function testAResourceWithoutLinksSaysSoAndOffersTheForm(): void
    {
        $response = $this->controller->index('document', 'handbook');
        $html = (string) $response->getContent();

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertStringContainsString('No link shares this resource yet.', $html);
        self::assertStringContainsString('action="/admin/share-links/document/handbook"', $html);
        self::assertStringContainsString('<input type="hidden" name="_token" value="valid">', $html);
        self::assertStringNotContainsString('<table>', $html);
    }

    public function testTheLinksAreListedWithTheirStateAndVisits(): void
    {
        $now = $this->web->clock->now();
        $this->web->links->create('l-1', 'Beta testers', Web::handbook(), 'owner', $now, password: 'p', includeDescendants: true);
        $active = $this->web->links->create('l-2', 'Press <daily>', Web::handbook(), 'owner', $now, neverExpires: true);
        $this->web->links->create('l-3', 'Old partner', Web::handbook(), 'owner', $now);
        $this->web->links->revoke('l-3', 'owner', $now);
        $this->web->links->open($active->token, Web::handbook(), $now, visitor: new Visitor('192.0.2.1', 'Firefox'));

        $html = (string) $this->controller->index('document', 'handbook')->getContent();

        self::assertStringContainsString('<th scope="row">Beta testers (and what it holds) (password)</th>', $html);
        self::assertStringContainsString('<time datetime="2027-01-15T05:00:00-05:00">2027-01-15 05:00</time>', $html);
        self::assertStringContainsString('<th scope="row">Press &lt;daily&gt;</th>', $html);
        self::assertStringContainsString('<td>Never</td>', $html);
        self::assertStringContainsString('1 openings, 1 visitors', $html);
        self::assertStringContainsString('<td>Revoked</td>', $html);
        self::assertStringContainsString('action="/admin/share-links/document/handbook/links/l-2/revoke"', $html);
        self::assertStringNotContainsString('links/l-3/revoke', $html);
        self::assertStringContainsString('Revoke “Press &lt;daily&gt;”', $html);
    }

    public function testALinkIsCreatedAndItsAddressShownOnce(): void
    {
        $response = $this->controller->create($this->form([
            'label' => ' Beta testers ',
            'expires_on' => '2027-01-31',
            'password' => 'open sesame',
            'include_descendants' => '1',
            'alert_threshold' => ' 25 ',
            'prefix' => ' beta ',
        ]), 'document', 'handbook');
        $html = (string) $response->getContent();

        self::assertSame(Response::HTTP_CREATED, $response->getStatusCode());
        self::assertSame(1, preg_match('~value="https://docs\.example/s/beta\.([A-Za-z0-9_-]{43})"~', $html, $match));
        $link = $this->only();
        self::assertSame($link->tokenHash, $this->web->tokens->hash($match[1]));
        self::assertSame('Beta testers', $link->label);
        self::assertSame('owner', $link->createdBy);
        self::assertEquals(new DateTimeImmutable('2027-02-01 00:00:00', new DateTimeZone('America/Toronto')), $link->expiresAt);
        self::assertTrue($link->includesDescendants);
        self::assertSame(25, $link->alertThreshold);
        self::assertTrue(password_verify('open sesame', (string) $link->passwordHash));
        self::assertSame(32, \strlen($link->id));
        self::assertStringContainsString('Here is the address of “Beta testers”.', $html);
        self::assertStringContainsString('href="/admin/share-links/document/handbook"', $html);
    }

    public function testALinkWithoutOptionsLastsTheDefaultLifetime(): void
    {
        $response = $this->controller->create($this->form(['label' => 'Beta testers']), 'document', 'handbook');

        self::assertMatchesRegularExpression('~value="https://docs\.example/s/[A-Za-z0-9_-]{43}"~', (string) $response->getContent());
        $link = $this->only();
        self::assertEquals(new DateTimeImmutable('2027-01-15 10:00:00', new DateTimeZone('UTC')), $link->expiresAt);
        self::assertNull($link->passwordHash);
        self::assertNull($link->alertThreshold);
        self::assertFalse($link->includesDescendants);
    }

    public function testALinkThatNeverExpiresIgnoresTheDate(): void
    {
        $this->controller->create($this->form(['label' => 'Board', 'never_expires' => '1', 'expires_on' => '2027-01-31']), 'document', 'handbook');

        self::assertNull($this->only()->expiresAt);
    }

    /**
     * @param array<string, string> $fields
     */
    #[TestWith([['label' => '']])]
    #[TestWith([['label' => 'Board', 'expires_on' => '2027-02-30']])]
    #[TestWith([['label' => 'Board', 'expires_on' => '31/01/2027']])]
    #[TestWith([['label' => 'Board', 'expires_on' => '2026-12-15']])]
    #[TestWith([['label' => 'Board', 'alert_threshold' => '0']])]
    #[TestWith([['label' => 'Board', 'alert_threshold' => '1.5']])]
    #[TestWith([['label' => 'Board', 'alert_threshold' => '1000000000']])]
    #[TestWith([['label' => 'Board', 'prefix' => 'Board']])]
    public function testAFormThatBreaksARuleCreatesNothing(array $fields): void
    {
        $response = $this->controller->create($this->form($fields), 'document', 'handbook');

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        self::assertStringContainsString('<p class="isError" role="alert" id="phil-share-links-error">The link was not created', (string) $response->getContent());
        self::assertSame([], $this->web->links->linksFor(Web::handbook()));
    }

    public function testAPasswordTooLongCreatesNothing(): void
    {
        $response = $this->controller->create($this->form(['label' => 'Board', 'password' => str_repeat('a', 4097)]), 'document', 'handbook');

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        self::assertSame([], $this->web->links->linksFor(Web::handbook()));
    }

    public function testTheLargestThresholdIsAccepted(): void
    {
        $this->controller->create($this->form(['label' => 'Board', 'alert_threshold' => '999999999']), 'document', 'handbook');

        self::assertSame(999_999_999, $this->only()->alertThreshold);
    }

    public function testNoLinkWhereSharingIsTurnedOff(): void
    {
        $this->web->policy->off = ['document/handbook'];

        $response = $this->controller->create($this->form(['label' => 'Board']), 'document', 'handbook');

        self::assertSame(Response::HTTP_CONFLICT, $response->getStatusCode());
        self::assertStringContainsString('Sharing is turned off', (string) $response->getContent());
    }

    public function testAFormWithoutItsTokenChangesNothing(): void
    {
        $this->web->links->create('l-1', 'Beta testers', Web::handbook(), 'owner', $this->web->clock->now());

        $created = $this->controller->create(Request::create('/', 'POST', ['label' => 'Board', '_token' => 'stale']), 'document', 'handbook');
        $revoked = $this->controller->revoke(Request::create('/', 'POST'), 'document', 'handbook', 'l-1');

        self::assertSame(Response::HTTP_FORBIDDEN, $created->getStatusCode());
        self::assertStringContainsString('The page was out of date.', (string) $created->getContent());
        self::assertSame(Response::HTTP_FORBIDDEN, $revoked->getStatusCode());
        self::assertCount(1, $this->web->links->linksFor(Web::handbook()));
        self::assertNull($this->only()->revokedAt);
    }

    public function testALinkIsRevokedAndThePageShownAgain(): void
    {
        $this->web->links->create('l-1', 'Beta testers', Web::handbook(), 'owner', $this->web->clock->now());

        $response = $this->controller->revoke($this->form([]), 'document', 'handbook', 'l-1');

        self::assertSame(Response::HTTP_SEE_OTHER, $response->getStatusCode());
        self::assertSame('/admin/share-links/document/handbook', $response->headers->get('Location'));
        self::assertSame('owner', $this->only()->revokedBy);
    }

    public function testALinkOfAnotherResourceIsNotRevokedFromThisOne(): void
    {
        $this->web->voter->owned[] = 'document/chapter-1';
        $this->web->links->create('l-1', 'Beta testers', Web::handbook(), 'owner', $this->web->clock->now());

        try {
            $this->controller->revoke($this->form([]), 'document', 'chapter-1', 'l-1');
            self::fail('The link of the handbook was revoked from its chapter.');
        } catch (NotFoundHttpException) {
            self::assertNull($this->only()->revokedAt);
        }
    }

    public function testOnlyTheOwnerManagesTheLinks(): void
    {
        $this->expectException(AccessDeniedException::class);

        $this->controller->index('document', 'chapter-1');
    }

    public function testNobodySignedInManagesNothing(): void
    {
        $this->web->session->setToken(null);

        $this->expectException(AccessDeniedException::class);

        $this->controller->create($this->form(['label' => 'Board']), 'document', 'handbook');
    }

    public function testAResourceOfAnotherFormIsNotFound(): void
    {
        $this->expectException(NotFoundHttpException::class);

        $this->controller->index('Document', 'handbook');
    }

    /**
     * @param array<string, string> $fields
     */
    private function form(array $fields): Request
    {
        return Request::create('/admin/share-links/document/handbook', 'POST', ['_token' => 'valid', ...$fields]);
    }

    private function only(): ShareLink
    {
        $links = $this->web->links->linksFor(Web::handbook());
        self::assertCount(1, $links);

        return $links[0];
    }
}
