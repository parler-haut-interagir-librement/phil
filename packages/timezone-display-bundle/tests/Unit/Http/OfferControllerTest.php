<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplayBundle\Tests\Unit\Http;

use DateTimeZone;
use Phil\TimezoneDisplayBundle\Infrastructure\Http\OfferController;
use Phil\TimezoneDisplayBundle\Tests\Unit\Fixture\Site;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

#[CoversClass(OfferController::class)]
final class OfferControllerTest extends TestCase
{
    public function testAcceptingSavesTheBrowsersZoneAndGoesBack(): void
    {
        $site = new Site();
        $response = ($site->controller)($site->answer(['_token' => $site->guard->token(), 'answer' => 'accept', 'time_zone' => 'Asia/Calcutta', '_target' => '/events/7?day=2']));

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame(303, $response->getStatusCode());
        self::assertSame('/events/7?day=2', $response->getTargetUrl());
        self::assertSame('Asia/Calcutta', $site->store->zoneOf('ada')?->getName());
    }

    public function testDecliningRecordsTheRefusalAndSavesNoZone(): void
    {
        $site = new Site();
        $response = ($site->controller)($site->answer(['_token' => $site->guard->token(), 'answer' => 'decline', 'time_zone' => 'Asia/Calcutta', '_target' => '/']));

        self::assertSame(303, $response->getStatusCode());
        self::assertTrue($site->store->hasDeclined('ada'));
        self::assertNull($site->store->zoneOf('ada'));
    }

    public function testATargetOutsideTheSiteComesBackHome(): void
    {
        $site = new Site();
        $response = ($site->controller)($site->answer(['_token' => $site->guard->token(), 'answer' => 'decline', '_target' => '//elsewhere.example/']));

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame('/', $response->getTargetUrl());
    }

    public function testAnAnswerWithoutItsTokenIsRefusedAndChangesNothing(): void
    {
        $site = new Site();

        try {
            ($site->controller)($site->answer(['answer' => 'accept', 'time_zone' => 'Asia/Calcutta']));
            self::fail('An answer without its token was taken.');
        } catch (AccessDeniedHttpException $accessDeniedHttpException) {
            self::assertSame('The form of the time zone offer came without its CSRF token.', $accessDeniedHttpException->getMessage());
        }

        self::assertNull($site->store->zoneOf('ada'));
    }

    public function testAZoneThatIsNotAnIanaNameIsUnprocessable(): void
    {
        $site = new Site();

        try {
            ($site->controller)($site->answer(['_token' => $site->guard->token(), 'answer' => 'accept', 'time_zone' => 'PST']));
            self::fail('An abbreviation was taken.');
        } catch (UnprocessableEntityHttpException $unprocessableEntityHttpException) {
            self::assertSame('The time zone sent is not an IANA time zone name, such as America/Toronto.', $unprocessableEntityHttpException->getMessage());
            self::assertNotNull($unprocessableEntityHttpException->getPrevious());
        }

        self::assertNull($site->store->zoneOf('ada'));
    }

    public function testAnUnknownAnswerIsUnprocessable(): void
    {
        $site = new Site();

        $this->expectException(UnprocessableEntityHttpException::class);
        $this->expectExceptionMessageIs('The answer to the time zone offer is "accept" or "decline".');

        ($site->controller)($site->answer(['_token' => $site->guard->token(), 'answer' => 'later']));
    }

    public function testAVisitorWithoutAnAccountOrAnAccountWithAZoneGoesBackWithNothingSaved(): void
    {
        $site = new Site();
        $site->store->save('ada', new DateTimeZone('Europe/Paris'));

        ($site->controller)($site->answer(['_token' => $site->guard->token(), 'answer' => 'accept', 'time_zone' => 'Asia/Tokyo']));

        self::assertSame('Europe/Paris', $site->store->zoneOf('ada')?->getName());

        $site->current->account = null;
        $response = ($site->controller)($site->answer(['_token' => $site->guard->token(), 'answer' => 'decline']));

        self::assertSame(303, $response->getStatusCode());
    }
}
