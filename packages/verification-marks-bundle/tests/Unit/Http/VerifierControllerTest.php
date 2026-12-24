<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Tests\Unit\Http;

use Override;
use Phil\VerificationMarks\Kind;
use Phil\VerificationMarks\SubjectRef;
use Phil\VerificationMarksBundle\Infrastructure\Http\Access;
use Phil\VerificationMarksBundle\Infrastructure\Http\Refusal;
use Phil\VerificationMarksBundle\Infrastructure\Http\VerifierController;
use Phil\VerificationMarksBundle\Tests\Unit\Fixture\Site;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authorization\Voter\AuthenticatedVoter;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

#[CoversClass(VerifierController::class)]
#[CoversClass(Access::class)]
#[CoversClass(Refusal::class)]
final class VerifierControllerTest extends TestCase
{
    private Site $site;

    #[Override]
    protected function setUp(): void
    {
        $this->site = new Site();
        $this->site->signIn('verifier-1');
    }

    public function testAVisitorIsSentToSignIn(): void
    {
        $this->site->signIn(null);

        foreach ([
            fn (): Response => $this->site->verifier->show(new Request()),
            fn (): Response => $this->site->verifier->grant($this->site->post(['member' => 'ada', 'statement' => 'Author'])),
        ] as $page) {
            try {
                $page();
                self::fail('A visitor was served.');
            } catch (AccessDeniedException) {
            }
        }

        self::assertSame([], $this->site->marks->historyOf(Site::member('ada')));
    }

    public function testThePageOffersTheThreeForms(): void
    {
        $response = $this->site->verifier->show(new Request());
        $html = (string) $response->getContent();

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertStringContainsString('<title>Verify accounts</title>', $html);
        self::assertStringContainsString('action="/verification/verify/grant"', $html);
        self::assertStringContainsString('action="/verification/verify/recognize"', $html);
        self::assertStringContainsString('action="/verification/verify/revoke"', $html);
        self::assertStringNotContainsString('role="status"', $html);
        self::assertStringNotContainsString('role="alert"', $html);
    }

    public function testOnlyAKnownOutcomeIsAnnounced(): void
    {
        self::assertStringContainsString('<p data-slot="alert" class="isSuccess" role="status">The mark was granted.</p>', (string) $this->site->verifier->show(new Request(['done' => 'granted']))->getContent());
        self::assertStringContainsString('The member was recognized.', (string) $this->site->verifier->show(new Request(['done' => 'recognized']))->getContent());
        self::assertStringContainsString('The mark was revoked.', (string) $this->site->verifier->show(new Request(['done' => 'revoked']))->getContent());
        self::assertStringNotContainsString('role="status"', (string) $this->site->verifier->show(new Request(['done' => '<script>']))->getContent());
    }

    public function testAVerifierGrantsAMark(): void
    {
        $response = $this->site->verifier->grant($this->site->post(['member' => ' ada ', 'statement' => 'Author of the book']));

        self::assertSame(Response::HTTP_SEE_OTHER, $response->getStatusCode());
        self::assertSame('/verification/verify?done=granted', $response->headers->get('Location'));
        $marks = $this->site->marks->marksOf(Site::member('ada'));
        self::assertCount(1, $marks);
        self::assertSame(Kind::Granted, $marks[0]->kind);
        self::assertSame('verifier-1', $marks[0]->issuer);
        self::assertSame('Author of the book', $marks[0]->claim);
    }

    public function testAMarkGivenMeanwhileByAnotherRequestIsTold(): void
    {
        $site = new Site(racing: true);
        $site->signIn('verifier-1');

        $response = $site->verifier->grant($site->post(['member' => 'ada', 'statement' => 'Author of the book']));

        self::assertSame(Response::HTTP_CONFLICT, $response->getStatusCode());
        self::assertStringContainsString('This mark was just given.', (string) $response->getContent());
    }

    public function testAMemberNotTrustedIsRefused(): void
    {
        $this->site->signIn('bob');

        $response = $this->site->verifier->grant($this->site->post(['member' => 'ada', 'statement' => 'Author of the book']));

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
        self::assertStringContainsString('You may not do this.', (string) $response->getContent());
        self::assertSame([], $this->site->marks->historyOf(Site::member('ada')));
    }

    public function testAVagueStatementIsInvalid(): void
    {
        $response = $this->site->verifier->grant($this->site->post(['member' => 'ada', 'statement' => 'Verified']));

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        self::assertStringContainsString('A value is not valid.', (string) $response->getContent());
    }

    public function testAnUnknownMemberIsTold(): void
    {
        foreach (['', '   ', 'ada@example.com'] as $member) {
            $response = $this->site->verifier->grant($this->site->post(['member' => $member, 'statement' => 'Author']));

            self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode(), $member);
            self::assertStringContainsString('No member goes by that name.', (string) $response->getContent());
        }

        $response = $this->site->verifier->recognize($this->site->post(['member' => '', 'organization' => 'organization:o1']));

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        self::assertStringContainsString('No member goes by that name.', (string) $response->getContent());
    }

    public function testASpokespersonRecognizesAMember(): void
    {
        $this->site->signIn('spokesperson-1');

        $response = $this->site->verifier->recognize($this->site->post(['member' => 'ada', 'organization' => 'organization:o1']));

        self::assertSame(Response::HTTP_SEE_OTHER, $response->getStatusCode());
        self::assertSame('/verification/verify?done=recognized', $response->headers->get('Location'));
        self::assertSame('organization:o1', $this->site->marks->marksOf(Site::member('ada'))[0]->claim);

        $refused = $this->site->verifier->recognize($this->site->post(['member' => 'ada', 'organization' => 'organization:o2']));

        self::assertSame(Response::HTTP_FORBIDDEN, $refused->getStatusCode());

        $invalid = $this->site->verifier->recognize($this->site->post(['member' => 'ada', 'organization' => 'o1']));

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $invalid->getStatusCode());
    }

    public function testAVerifierRevokesAMark(): void
    {
        $mark = $this->site->marks->grant('verifier-1', Site::member('ada'), 'Author of the book');

        $response = $this->site->verifier->revoke($this->site->post(['mark' => $mark->id, 'reason' => 'Not the author.']));

        self::assertSame(Response::HTTP_SEE_OTHER, $response->getStatusCode());
        self::assertSame('/verification/verify?done=revoked', $response->headers->get('Location'));
        $revoked = $this->site->marks->mark($mark->id);
        self::assertSame('verifier-1', $revoked->revokedBy);
        self::assertSame('Not the author.', $revoked->revocationReason);

        $again = $this->site->verifier->revoke($this->site->post(['mark' => $mark->id, 'reason' => 'Twice.']));

        self::assertSame(Response::HTTP_NOT_FOUND, $again->getStatusCode());
        self::assertStringContainsString('No standing mark has this identifier.', (string) $again->getContent());
    }

    public function testARevocationNeedsAReasonAndTheRight(): void
    {
        $mark = $this->site->marks->recognizeMember('spokesperson-1', Site::member('ada'), new SubjectRef('organization', 'o1'));

        self::assertSame(Response::HTTP_FORBIDDEN, $this->site->verifier->revoke($this->site->post(['mark' => $mark->id, 'reason' => 'No.']))->getStatusCode());

        $this->site->signIn('spokesperson-1');

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $this->site->verifier->revoke($this->site->post(['mark' => $mark->id, 'reason' => '']))->getStatusCode());
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $this->site->verifier->revoke($this->site->post(['mark' => 'nothing', 'reason' => 'No.']))->getStatusCode());
        self::assertTrue($this->site->marks->mark($mark->id)->isStanding());
    }

    public function testEachFormNeedsASignInOfTheLastTwoHours(): void
    {
        $mark = $this->site->marks->grant('verifier-1', Site::member('bob'), 'Author of the book');
        $this->site->signIn('verifier-1', 7201);

        foreach ([
            fn (): Response => $this->site->verifier->grant($this->site->post(['member' => 'ada', 'statement' => 'Author'])),
            fn (): Response => $this->site->verifier->recognize($this->site->post(['member' => 'ada', 'organization' => 'organization:o1'])),
            fn (): Response => $this->site->verifier->revoke($this->site->post(['mark' => $mark->id, 'reason' => 'Not the author.'])),
        ] as $post) {
            try {
                $post();
                self::fail('A sign-in of long ago was taken.');
            } catch (AccessDeniedException $denied) {
                self::assertSame('Granting or revoking a mark needs a recent sign-in.', $denied->getMessage());
                self::assertSame([AuthenticatedVoter::IS_AUTHENTICATED_RECENTLY], $denied->getAttributes());
                self::assertSame(AuthenticatedVoter::IS_AUTHENTICATED_RECENTLY, $denied->getAccessDecision()?->votes[0]->reAuthenticationAttribute);
            }
        }

        self::assertSame([], $this->site->marks->historyOf(Site::member('ada')));
        self::assertTrue($this->site->marks->mark($mark->id)->isStanding());
        self::assertSame(Response::HTTP_OK, $this->site->verifier->show(new Request())->getStatusCode());
    }

    public function testASignInOfTwoHoursAgoIsStillRecent(): void
    {
        $this->site->signIn('verifier-1', 7200);

        self::assertSame(Response::HTTP_SEE_OTHER, $this->site->verifier->grant($this->site->post(['member' => 'ada', 'statement' => 'Author of the book']))->getStatusCode());
    }

    public function testAFormFromAnotherSiteIsRefused(): void
    {
        foreach ([
            fn (): Response => $this->site->verifier->grant($this->site->post(['member' => 'ada', 'statement' => 'Author'], 'forged')),
            fn (): Response => $this->site->verifier->recognize($this->site->post(['member' => 'ada', 'organization' => 'organization:o1'], 'forged')),
            fn (): Response => $this->site->verifier->revoke($this->site->post(['mark' => '01JD5Z0000000000000000000Z', 'reason' => 'No.'], 'forged')),
        ] as $post) {
            $response = $post();

            self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
            self::assertStringContainsString('The form expired.', (string) $response->getContent());
        }

        self::assertSame([], $this->site->marks->historyOf(Site::member('ada')));
    }

    public function testThePageInFrench(): void
    {
        $site = new Site('fr');
        $site->signIn('verifier-1');

        $html = (string) $site->verifier->show(new Request(['done' => 'granted']))->getContent();

        self::assertStringContainsString('<title>Vérifier des comptes</title>', $html);
        self::assertStringContainsString('La marque est accordée.', $html);
    }
}
