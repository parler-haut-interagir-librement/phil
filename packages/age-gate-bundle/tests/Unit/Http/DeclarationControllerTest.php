<?php

declare(strict_types=1);

namespace Phil\AgeGateBundle\Tests\Unit\Http;

use Phil\AgeGate\Exception\InvalidAgeSignal;
use Phil\AgeGateBundle\Infrastructure\Http\DeclarationController;
use Phil\AgeGateBundle\Tests\Unit\Fixture\Site;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

#[CoversClass(DeclarationController::class)]
final class DeclarationControllerTest extends TestCase
{
    public function testTheBracketChosenIsKeptAndTheVisitorGoesBack(): void
    {
        $site = new Site();
        $response = ($site->controller)($site->answer(['_token' => $site->guard->token(), 'age_bracket' => '18+', '_target' => '/tables/7?seats=4']));

        self::assertSame(303, $response->getStatusCode());
        self::assertSame('/tables/7?seats=4', $response->getTargetUrl());
        self::assertSame('18+', $site->store->load()?->bracket->key());
    }

    public function testAnsweringAgainUndoesNoRefusal(): void
    {
        $site = new Site();
        ($site->controller)($site->answer(['_token' => $site->guard->token(), 'age_bracket' => '14-17']));
        $response = ($site->controller)($site->answer(['_token' => $site->guard->token(), 'age_bracket' => '18+']));

        self::assertSame(303, $response->getStatusCode());
        self::assertSame('/', $response->getTargetUrl());
        self::assertSame('14-17', $site->store->load()?->bracket->key());
    }

    public function testATargetOutsideTheSiteComesBackHome(): void
    {
        $site = new Site();
        $response = ($site->controller)($site->answer(['_token' => $site->guard->token(), 'age_bracket' => '18+', '_target' => '//elsewhere.example/']));

        self::assertSame('/', $response->getTargetUrl());
    }

    public function testAnAnswerWithoutItsTokenIsRefusedAndKeepsNothing(): void
    {
        $site = new Site();

        try {
            ($site->controller)($site->answer(['_token' => 'forged', 'age_bracket' => '18+']));
            self::fail('An answer without its token was taken.');
        } catch (AccessDeniedHttpException $accessDeniedHttpException) {
            self::assertSame('The age form came without its CSRF token.', $accessDeniedHttpException->getMessage());
        }

        self::assertNull($site->store->load());
    }

    public function testABracketTheSiteDoesNotOfferIsUnprocessable(): void
    {
        $site = new Site();

        try {
            ($site->controller)($site->answer(['_token' => $site->guard->token(), 'age_bracket' => '21+']));
            self::fail('A bracket the site does not offer was taken.');
        } catch (UnprocessableEntityHttpException $unprocessableEntityHttpException) {
            self::assertSame('The answer is not one of the age brackets offered.', $unprocessableEntityHttpException->getMessage());
            self::assertInstanceOf(InvalidAgeSignal::class, $unprocessableEntityHttpException->getPrevious());
        }

        self::assertNull($site->store->load());
    }
}
