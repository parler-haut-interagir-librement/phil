<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Tests\Unit\Http;

use Phil\VerificationMarks\Exception\ChallengeNotFound;
use Phil\VerificationMarks\Exception\InvalidMark;
use Phil\VerificationMarks\Exception\MarkLimitReached;
use Phil\VerificationMarks\Exception\MarkNotFound;
use Phil\VerificationMarks\Exception\NotAllowed;
use Phil\VerificationMarks\Exception\ProofNotFound;
use Phil\VerificationMarks\SubjectRef;
use Phil\VerificationMarksBundle\Application\Exception\ProofUnreachable;
use Phil\VerificationMarksBundle\Application\Exception\StandingMarkExists;
use Phil\VerificationMarksBundle\Infrastructure\Http\Access;
use Phil\VerificationMarksBundle\Infrastructure\Http\Refusal;
use Phil\VerificationMarksBundle\Infrastructure\Routing\RouteProfileAddresses;
use Phil\VerificationMarksBundle\Infrastructure\Security\TokenMemberDirectory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;

#[CoversClass(Refusal::class)]
#[CoversClass(Access::class)]
#[CoversClass(TokenMemberDirectory::class)]
#[CoversClass(RouteProfileAddresses::class)]
final class PiecesTest extends TestCase
{
    public function testEachRefusalItsMessageAndStatus(): void
    {
        $cases = [
            [ProofNotFound::linkBack(), 'refused.proof_not_found', Response::HTTP_UNPROCESSABLE_ENTITY],
            [ProofUnreachable::dns('example.org'), 'refused.unreachable', Response::HTTP_UNPROCESSABLE_ENTITY],
            [ChallengeNotFound::for('example.org'), 'refused.challenge', Response::HTTP_CONFLICT],
            [MarkLimitReached::for('member:ada', 50), 'refused.limit', Response::HTTP_CONFLICT],
            [StandingMarkExists::for('member:ada', 'link'), 'refused.exists', Response::HTTP_CONFLICT],
            [MarkNotFound::for('x'), 'refused.mark_not_found', Response::HTTP_NOT_FOUND],
            [NotAllowed::for('bob'), 'refused.not_allowed', Response::HTTP_FORBIDDEN],
            [InvalidMark::because('No.'), 'refused.invalid', Response::HTTP_UNPROCESSABLE_ENTITY],
            [new RuntimeException('Other.'), 'refused.invalid', Response::HTTP_UNPROCESSABLE_ENTITY],
        ];

        foreach ($cases as [$exception, $message, $status]) {
            $refusal = Refusal::of($exception);

            self::assertSame([$message, $status], [$refusal->message, $refusal->status], $exception::class);
        }

        self::assertSame(['refused.untrusted', Response::HTTP_FORBIDDEN], [Refusal::untrusted()->message, Refusal::untrusted()->status]);
        self::assertSame(['refused.unknown_member', Response::HTTP_UNPROCESSABLE_ENTITY], [Refusal::unknownMember()->message, Refusal::unknownMember()->status]);
        self::assertSame('phil_verification_marks', Refusal::DOMAIN);
    }

    public function testEveryMessageOfARefusalIsTranslated(): void
    {
        foreach (['en', 'fr'] as $language) {
            $catalog = require \dirname(__DIR__, 3).'/translations/phil_verification_marks.'.$language.'.php';
            self::assertIsArray($catalog);

            foreach (['proof_not_found', 'unreachable', 'challenge', 'limit', 'exists', 'mark_not_found', 'not_allowed', 'invalid', 'untrusted', 'unknown_member'] as $key) {
                self::assertArrayHasKey('refused.'.$key, $catalog, $language);
            }
        }
    }

    public function testTheAccessOfTheMemberSignedIn(): void
    {
        $tokens = new TokenStorage();
        $access = new Access(new TokenMemberDirectory($tokens), 'author');
        $tokens->setToken(new UsernamePasswordToken(new InMemoryUser('ada', null), 'main'));

        self::assertSame('ada', $access->member());
        self::assertSame('author:ada', $access->subject()->key());
        self::assertSame('author:bob', $access->named(' bob ')?->key());
        self::assertNull($access->named(''));
        self::assertNull($access->named('bob@example.com'));
        self::assertSame('member:ada', new Access(new TokenMemberDirectory($tokens))->subject()->key());
    }

    public function testTheDirectoryKnowsNobodyWithoutAToken(): void
    {
        $tokens = new TokenStorage();
        $directory = new TokenMemberDirectory($tokens);

        self::assertNull($directory->current());

        $tokens->setToken(new NullToken());

        self::assertNull($directory->current());
    }

    public function testTheProfileAtItsRoute(): void
    {
        $routes = new RouteCollection();
        $routes->add('profile', new Route('/@{handle}', requirements: ['handle' => '[a-z0-9-]+']));

        $urls = new UrlGenerator($routes, new RequestContext(host: 'example.com', scheme: 'https'));

        self::assertSame('https://example.com/@ada', new RouteProfileAddresses($urls, 'profile', 'handle')->of(new SubjectRef('member', 'ada')));
        self::assertNull(new RouteProfileAddresses($urls, 'profile', 'handle')->of(new SubjectRef('member', 'Ada Lovelace')));
        self::assertNull(new RouteProfileAddresses($urls, 'missing', 'handle')->of(new SubjectRef('member', 'ada')));
    }
}
