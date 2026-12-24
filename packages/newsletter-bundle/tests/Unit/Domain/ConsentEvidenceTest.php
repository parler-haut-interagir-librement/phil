<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Tests\Unit\Domain;

use Phil\NewsletterBundle\Domain\Enum\ConsentSource;
use Phil\NewsletterBundle\Domain\Enum\ImpliedConsent;
use Phil\NewsletterBundle\Domain\Exception\InvalidNewsletterValue;
use Phil\NewsletterBundle\Domain\ValueObject\ConsentEvidence;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConsentEvidence::class)]
final class ConsentEvidenceTest extends TestCase
{
    public function testTheTextAndTheVersionAreKeptUpToTheirLimits(): void
    {
        $evidence = new ConsentEvidence(ConsentSource::Form, str_repeat('é', 2000), str_repeat('é', 64));

        self::assertSame([2000, 64], [mb_strlen((string) $evidence->wording), mb_strlen((string) $evidence->formVersion)]);
    }

    public function testATextOrAReasonProvesAConsent(): void
    {
        self::assertTrue(new ConsentEvidence(ConsentSource::Form, 'Send me the news.')->provesConsent());
        self::assertTrue(new ConsentEvidence(ConsentSource::Application, implied: ImpliedConsent::BusinessRelationship)->provesConsent());
        self::assertFalse(new ConsentEvidence(ConsentSource::Application, formVersion: '3')->provesConsent());
    }

    public function testAConsentIsNotBothExpressAndImplied(): void
    {
        $this->expectExceptionObject(InvalidNewsletterValue::because('A consent is express, with the text the person agreed to, or implied, with its reason: not both.'));

        new ConsentEvidence(ConsentSource::Application, 'Send me the news.', implied: ImpliedConsent::DisclosedAddress);
    }

    /**
     * @return iterable<string, array{?string, ?string, string}>
     */
    public static function refused(): iterable
    {
        yield 'a blank text' => [' ', null, 'The text of a consent is UTF-8 text of 1 to 2000 characters.'];
        yield 'a text too long' => [str_repeat('a', 2001), null, 'The text of a consent is UTF-8 text of 1 to 2000 characters.'];
        yield 'a text that is not UTF-8' => ["\xE9", null, 'The text of a consent is UTF-8 text of 1 to 2000 characters.'];
        yield 'an empty version' => [null, '', 'The form version of a consent is UTF-8 text of 1 to 64 characters.'];
        yield 'a version too long' => ['a', str_repeat('a', 65), 'The form version of a consent is UTF-8 text of 1 to 64 characters.'];
    }

    #[DataProvider('refused')]
    public function testATextOrAVersionThatProvesNothingIsRefused(?string $wording, ?string $version, string $message): void
    {
        $this->expectExceptionObject(InvalidNewsletterValue::because($message));

        new ConsentEvidence(ConsentSource::Form, $wording, $version);
    }
}
