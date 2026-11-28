<?php

declare(strict_types=1);

namespace Phil\ContentAccessBundle\Tests\Unit\Infrastructure;

use Phil\ContentAccess\Access;
use Phil\ContentAccess\Decision;
use Phil\ContentAccess\Reason;
use Phil\ContentAccessBundle\Infrastructure\Http\DecisionResponses;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

#[CoversClass(DecisionResponses::class)]
final class DecisionResponsesTest extends TestCase
{
    private DecisionResponses $responses;

    protected function setUp(): void
    {
        $this->responses = new DecisionResponses();
    }

    /**
     * @return iterable<string, array{Access}>
     */
    public static function visible(): iterable
    {
        yield 'full' => [Access::Full];
        yield 'preview' => [Access::Preview];
        yield 'locked' => [Access::Locked];
    }

    #[DataProvider('visible')]
    public function testAVisibleContentPasses(Access $access): void
    {
        $decision = new Decision($access, Reason::RuleFailed, true);

        $this->responses->assertVisible($decision);

        self::assertTrue($decision->isVisible());
    }

    public function testAHiddenContentIsAnsweredAsAMissingOne(): void
    {
        try {
            $this->responses->assertVisible(new Decision(Access::Hidden, Reason::RuleFailed, true));
            self::fail('A hidden content passed.');
        } catch (NotFoundHttpException $notFoundHttpException) {
            self::assertSame('', $notFoundHttpException->getMessage());
            self::assertSame(404, $notFoundHttpException->getStatusCode());
            self::assertSame([], $notFoundHttpException->getHeaders());
        }
    }

    public function testAPersonalDecisionIsNeverKeptInASharedCacheNorStored(): void
    {
        $response = new Response();
        $response->setPublic();
        $response->setSharedMaxAge(600);
        $response->setMaxAge(300);

        self::assertSame($response, $this->responses->cache($response, new Decision(Access::Full, Reason::Member, true)));
        self::assertTrue($response->headers->hasCacheControlDirective('private'));
        self::assertFalse($response->headers->hasCacheControlDirective('public'));
        self::assertFalse($response->headers->hasCacheControlDirective('s-maxage'));
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
    }

    public function testADecisionForEveryoneKeepsTheHeaders(): void
    {
        $response = new Response();
        $response->setPublic();
        $response->setSharedMaxAge(600);

        self::assertSame($response, $this->responses->cache($response, new Decision(Access::Full, Reason::EarlyAccessEnded, false)));

        self::assertSame('600', $response->headers->getCacheControlDirective('s-maxage'));
        self::assertTrue($response->headers->hasCacheControlDirective('public'));
        self::assertFalse($response->headers->hasCacheControlDirective('no-store'));
    }
}
