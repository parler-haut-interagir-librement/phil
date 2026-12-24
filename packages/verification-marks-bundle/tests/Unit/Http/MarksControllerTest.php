<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Tests\Unit\Http;

use Override;
use Phil\VerificationMarks\Kind;
use Phil\VerificationMarks\SubjectRef;
use Phil\VerificationMarksBundle\Infrastructure\Http\Access;
use Phil\VerificationMarksBundle\Infrastructure\Http\MarksController;
use Phil\VerificationMarksBundle\Infrastructure\Http\MarksGuard;
use Phil\VerificationMarksBundle\Infrastructure\Http\Pages;
use Phil\VerificationMarksBundle\Infrastructure\Http\Refusal;
use Phil\VerificationMarksBundle\Infrastructure\Twig\VerificationMarksExtension;
use Phil\VerificationMarksBundle\Tests\Unit\Fixture\Site;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

#[CoversClass(MarksController::class)]
#[CoversClass(Access::class)]
#[CoversClass(MarksGuard::class)]
#[CoversClass(Pages::class)]
#[CoversClass(Refusal::class)]
#[CoversClass(VerificationMarksExtension::class)]
final class MarksControllerTest extends TestCase
{
    private const string SITE = 'https://site.example.net/about';

    private Site $site;

    #[Override]
    protected function setUp(): void
    {
        $this->site = new Site();
        $this->site->signIn('ada');
    }

    public function testAVisitorIsSentToSignIn(): void
    {
        $this->site->signIn(null);

        $this->expectException(AccessDeniedException::class);

        $this->site->controller->index();
    }

    public function testAMemberTheLibraryRefusesIsSentToSignIn(): void
    {
        $this->site->signIn('ada@example.com');

        $this->expectException(AccessDeniedException::class);

        $this->site->controller->index();
    }

    public function testTheIndexWithoutMarksOffersEachForm(): void
    {
        $response = $this->site->controller->index();
        $html = (string) $response->getContent();

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertStringContainsString('<title>Your verification marks</title>', $html);
        self::assertStringContainsString('Your account holds no mark yet.', $html);
        self::assertStringContainsString('action="/verification/link"', $html);
        self::assertStringContainsString('action="/verification/domain"', $html);
        self::assertStringContainsString('action="/verification/automated"', $html);
        self::assertSame(1, preg_match('/name="_token" value="([^"]+)"/', $html, $token));
        self::assertTrue($this->site->guard->isTrusted($token[1]));
        self::assertStringNotContainsString('role="alert"', $html);
    }

    public function testWithoutProfilesNoLinkIsOffered(): void
    {
        $site = new Site(profiles: false);
        $site->signIn('ada');

        self::assertStringNotContainsString('action="/verification/link"', (string) $site->controller->index()->getContent());

        $this->expectException(NotFoundHttpException::class);

        $site->controller->link($site->post(['site' => self::SITE]));
    }

    public function testALinkBackConfirmsTheSite(): void
    {
        $this->site->web->answer(self::SITE, Site::linkingBack('ada'));

        $response = $this->site->controller->link($this->site->post(['site' => self::SITE]));

        self::assertSame(Response::HTTP_SEE_OTHER, $response->getStatusCode());
        self::assertSame('/verification/', $response->headers->get('Location'));
        self::assertTrue($this->site->marks->has(Site::member('ada'), Kind::Link));

        $html = (string) $this->site->controller->index()->getContent();

        self::assertStringContainsString('Site confirmed: <a href="'.self::SITE.'" rel="me nofollow noopener">'.self::SITE.'</a>', $html);
        self::assertStringContainsString('since 2026-06-01', $html);
        self::assertStringContainsString('Why take off '.self::SITE.' (optional)', $html);
        self::assertStringNotContainsString('Your account holds no mark yet.', $html);
    }

    public function testAPageWithoutTheLinkIsRefused(): void
    {
        $this->site->web->answer(self::SITE, '<p>Nothing</p>');

        $response = $this->site->controller->link($this->site->post(['site' => self::SITE]));

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        self::assertStringContainsString('<p data-slot="alert" class="isWarning" role="alert">The proof was not found: check the link or the value, then try again.</p>', (string) $response->getContent());
    }

    public function testASiteDownIsUnreachable(): void
    {
        $this->site->web->down(self::SITE);

        $response = $this->site->controller->link($this->site->post(['site' => self::SITE]));

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        self::assertStringContainsString('The site or the domain could not be read.', (string) $response->getContent());
    }

    public function testAnAddressThatIsNoneIsInvalid(): void
    {
        $response = $this->site->controller->link($this->site->post(['site' => 'not an address']));

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        self::assertStringContainsString('A value is not valid.', (string) $response->getContent());
    }

    public function testAFormFromAnotherSiteIsRefused(): void
    {
        $this->site->web->answer(self::SITE, Site::linkingBack('ada'));

        foreach ([
            fn (): Response => $this->site->controller->link($this->site->post(['site' => self::SITE], 'forged')),
            fn (): Response => $this->site->controller->domain($this->site->post(['domain' => 'example.org'], 'forged')),
            fn (): Response => $this->site->controller->automated($this->site->post([], 'forged')),
        ] as $post) {
            $response = $post();

            self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
            self::assertStringContainsString('The form expired.', (string) $response->getContent());
        }

        self::assertSame([], $this->site->marks->historyOf(Site::member('ada')));
        self::assertSame([], $this->site->web->asked);
        self::assertNull($this->site->checks->pendingChallenge(Site::member('ada'), 'example.org'));
    }

    public function testADomainIsProvenThroughItsChallenge(): void
    {
        $response = $this->site->controller->domain($this->site->post(['domain' => 'EXAMPLE.org']));

        self::assertSame(Response::HTTP_SEE_OTHER, $response->getStatusCode());
        self::assertSame('/verification/domain/example.org', $response->headers->get('Location'));

        $challenge = $this->site->checks->pendingChallenge(Site::member('ada'), 'example.org');
        self::assertNotNull($challenge);
        $html = (string) $this->site->controller->showDomain('example.org')->getContent();

        self::assertStringContainsString('<title>Prove example.org</title>', $html);
        self::assertStringContainsString('<code>_verification-mark.example.org</code>', $html);
        self::assertStringContainsString('<code>https://example.org/.well-known/verification-mark.txt</code>', $html);
        self::assertStringContainsString('<code>'.$challenge->proof->value().'</code>', $html);
        self::assertStringContainsString('<time datetime="2026-06-08T10:00:00+00:00">2026-06-08 10:00</time>', $html);
        self::assertStringContainsString('action="/verification/domain/example.org/confirm"', $html);

        $refused = $this->site->controller->confirmDomain($this->site->post(), 'example.org');

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $refused->getStatusCode());
        self::assertStringContainsString('The proof was not found', (string) $refused->getContent());
        self::assertStringContainsString('<code>'.$challenge->proof->value().'</code>', (string) $refused->getContent());

        $this->site->dns->set('_verification-mark.example.org', [$challenge->proof->value()]);
        $confirmed = $this->site->controller->confirmDomain($this->site->post(), 'example.org');

        self::assertSame(Response::HTTP_SEE_OTHER, $confirmed->getStatusCode());
        self::assertSame('/verification/', $confirmed->headers->get('Location'));
        self::assertStringContainsString('Domain proven: example.org', (string) $this->site->controller->index()->getContent());
    }

    public function testADomainThatIsNoneIsRefused(): void
    {
        $response = $this->site->controller->domain($this->site->post(['domain' => 'http://example.org/']));

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        self::assertStringContainsString('A value is not valid.', (string) $response->getContent());
    }

    public function testAChallengeConfirmedFromAnotherSiteIsRefused(): void
    {
        $challenge = $this->site->marks->startDomainProof(Site::member('ada'), 'example.org');
        $this->site->dns->set('_verification-mark.example.org', [$challenge->proof->value()]);

        $response = $this->site->controller->confirmDomain($this->site->post([], 'forged'), 'example.org');

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
        self::assertStringContainsString('<code>'.$challenge->proof->value().'</code>', (string) $response->getContent());
        self::assertFalse($this->site->marks->has(Site::member('ada'), Kind::Domain));
    }

    public function testAnUnreadableDomainIsUnreachable(): void
    {
        $this->site->marks->startDomainProof(Site::member('ada'), 'example.org');
        $this->site->dns->fail('_verification-mark.example.org');

        $response = $this->site->controller->confirmDomain($this->site->post(), 'example.org');

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        self::assertStringContainsString('could not be read', (string) $response->getContent());
    }

    public function testNoPageForADomainWithoutItsChallenge(): void
    {
        $this->site->marks->startDomainProof(Site::member('bob'), 'example.org');
        $this->site->marks->startDomainProof(Site::member('ada'), 'example.com');

        foreach (['example.org', 'EXAMPLE.com', 'not a domain', ''] as $domain) {
            try {
                $this->site->controller->showDomain($domain);
                self::fail('A page was shown for '.$domain);
            } catch (NotFoundHttpException) {
            }

            try {
                $this->site->controller->confirmDomain($this->site->post(), $domain);
                self::fail('A domain was confirmed for '.$domain);
            } catch (NotFoundHttpException) {
            }
        }

        $this->site->clock->modify('+7 days');

        $this->expectException(NotFoundHttpException::class);

        $this->site->controller->showDomain('example.com');
    }

    public function testTheAccountDeclaredAutomated(): void
    {
        $response = $this->site->controller->automated($this->site->post());

        self::assertSame(Response::HTTP_SEE_OTHER, $response->getStatusCode());
        self::assertTrue($this->site->marks->isAutomated(Site::member('ada')));

        $html = (string) $this->site->controller->index()->getContent();

        self::assertStringContainsString('Automated account: no person writes here', $html);
        self::assertStringNotContainsString('action="/verification/automated"', $html);
        self::assertStringContainsString('Why take off Automated account (optional)', $html);
    }

    public function testAMarkTakenOffByItsSubject(): void
    {
        $mark = $this->site->marks->declareAutomated(Site::member('ada'));
        $granted = $this->site->marks->grant('verifier-1', Site::member('ada'), 'Author of the book');

        $response = $this->site->controller->revoke($this->site->post(['reason' => '  ']), $mark->id);
        $this->site->controller->revoke($this->site->post(['reason' => ' Not mine. ']), $granted->id);

        self::assertSame(Response::HTTP_SEE_OTHER, $response->getStatusCode());
        self::assertSame(MarksController::TAKEN_OFF, $this->site->marks->mark($mark->id)->revocationReason);
        self::assertNull($this->site->marks->mark($mark->id)->revokedBy);
        self::assertSame('Not mine.', $this->site->marks->mark($granted->id)->revocationReason);
        self::assertSame('Taken off by its subject.', MarksController::TAKEN_OFF);
    }

    public function testATakeOffFromAnotherSiteIsRefused(): void
    {
        $mark = $this->site->marks->declareAutomated(Site::member('ada'));

        $response = $this->site->controller->revoke($this->site->post([], 'forged'), $mark->id);

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
        self::assertTrue($this->site->marks->mark($mark->id)->isStanding());
    }

    public function testAReasonTooLongIsInvalid(): void
    {
        $mark = $this->site->marks->declareAutomated(Site::member('ada'));

        $response = $this->site->controller->revoke($this->site->post(['reason' => str_repeat('a', 201)]), $mark->id);

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        self::assertTrue($this->site->marks->mark($mark->id)->isStanding());
    }

    public function testNoMarkOfAnotherNorARevokedOneNorNoneIsTakenOff(): void
    {
        $other = $this->site->marks->declareAutomated(Site::member('bob'));
        $revoked = $this->site->marks->revoke($this->site->marks->declareAutomated(Site::member('ada'))->id, 'No.');

        foreach ([$other->id, $revoked->id, '01JD5Z0000000000000000000Z', 'nothing'] as $mark) {
            try {
                $this->site->controller->revoke($this->site->post(), $mark);
                self::fail('A mark was taken off: '.$mark);
            } catch (NotFoundHttpException) {
            }
        }

        self::assertTrue($this->site->marks->mark($other->id)->isStanding());
    }

    public function testTheLimitOfTheMarksIsTold(): void
    {
        for ($n = 0; $n < 50; ++$n) {
            $this->site->marks->grant('verifier-1', Site::member('ada'), 'Statement '.$n);
        }

        $response = $this->site->controller->automated($this->site->post());

        self::assertSame(Response::HTTP_CONFLICT, $response->getStatusCode());
        self::assertStringContainsString('The account holds as many marks as it may.', (string) $response->getContent());
    }

    public function testThePagesInFrench(): void
    {
        $site = new Site('fr');
        $site->signIn('ada');
        $site->marks->grant('verifier-1', Site::member('ada'), 'Autrice du livre');
        $site->marks->forgetMember('verifier-1');
        $site->marks->recognizeMember('spokesperson-1', Site::member('ada'), new SubjectRef('organization', 'o1'));

        $html = (string) $site->controller->index()->getContent();

        self::assertStringContainsString('<title>Vos marques de vérification</title>', $html);
        self::assertStringContainsString('Autrice du livre, confirmé par un ancien vérificateur', $html);
        self::assertStringContainsString('Membre de organization:o1', $html);
        self::assertStringContainsString('depuis le 2026-06-01', $html);
    }

    public function testAnOrganizationShowsTheNameItIsGiven(): void
    {
        $site = new Site(names: true);
        $site->signIn('ada');
        $site->marks->recognizeMember('spokesperson-1', Site::member('ada'), new SubjectRef('organization', 'o1'));
        $site->marks->recognizeMember('spokesperson-2', Site::member('ada'), new SubjectRef('organization', 'o2'));

        $html = (string) $site->controller->index()->getContent();

        self::assertStringContainsString('Member of Org One', $html);
        self::assertStringContainsString('Member of organization:o2', $html);
        self::assertSame('Org One', $site->twig->createTemplate("{{ verification_mark_organization('organization:o1') }}")->render());
        self::assertSame('o1', $site->twig->createTemplate("{{ verification_mark_organization('o1') }}")->render(), 'A key the library refuses shows as it is.');
        self::assertSame('organization:o1', $this->site->twig->createTemplate("{{ verification_mark_organization('organization:o1') }}")->render(), 'Nobody names it.');
    }

    public function testTheMarksOfASubjectInAnyTemplate(): void
    {
        $this->site->marks->grant('verifier-1', Site::member('ada'), 'Author of the book');
        $this->site->marks->declareAutomated(Site::member('bob'));

        $twig = $this->site->twig;
        $template = $twig->createTemplate("{{ include('@PhilVerificationMarks/_marks.html.twig', {marks: verification_marks(type, id)}) }}|{{ is_automated_account(type, id) ? 'robot' : 'person' }}");

        $ada = $template->render(['type' => 'member', 'id' => 'ada']);

        self::assertStringContainsString('<li class="phil-verification-mark" data-kind="granted">Author of the book, confirmed by verifier-1 <time', $ada);
        self::assertStringEndsWith('|person', $ada);
        self::assertStringEndsWith('|robot', $template->render(['type' => 'member', 'id' => 'bob']));
        self::assertSame('|person', $template->render(['type' => 'member', 'id' => 'cy']));
        self::assertSame('|person', $template->render(['type' => 'Member', 'id' => 'bob']));
        self::assertSame('|person', $template->render(['type' => 'member', 'id' => 'bob@example.com']));
    }
}
