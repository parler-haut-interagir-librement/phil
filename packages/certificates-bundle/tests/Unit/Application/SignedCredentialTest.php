<?php

declare(strict_types=1);

namespace Phil\CertificatesBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\CertificatesBundle\Application\Awarding;
use Phil\CertificatesBundle\Application\CertificatePdf;
use Phil\CertificatesBundle\Application\Courses;
use Phil\CertificatesBundle\Application\SignedCredential;
use Phil\CertificatesBundle\Domain\ValueObject\Attainment;
use Phil\CertificatesBundle\Infrastructure\Http\RegisterController;
use Phil\CertificatesBundle\Tests\Unit\Support\FixedUrls;
use Phil\CertificatesBundle\Tests\Unit\Support\InMemoryCertificates;
use Phil\CertificatesBundle\Tests\Unit\Support\InMemoryCourses;
use Phil\CertificatesBundle\Tests\Unit\Support\Kit;
use Phil\CertificatesBundle\Tests\Unit\Support\PdfStreams;
use Phil\CertificatesBundle\Tests\Unit\Support\Register;
use Phil\CertificatesBundle\Tests\Unit\Support\Translations;
use Phil\OpenBadges\CredentialIssuer;
use Phil\OpenBadgesBundle\Application\Securing;
use Phil\PagedMedia\Pdf\Metadata;
use Phil\PagedMedia\Pdf\PageSize;
use Phil\PagedMediaBundle\Application\PagedMedia;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(SignedCredential::class)]
#[CoversClass(CertificatePdf::class)]
#[CoversClass(RegisterController::class)]
final class SignedCredentialTest extends TestCase
{
    #[DataProvider('securings')]
    public function testACertificateKeepsTheNameItsCourseHadWhenItWasAwarded(string $securing): void
    {
        $clock = new MockClock(new DateTimeImmutable('2026-11-08 10:00:00 UTC'));
        $repository = new InMemoryCourses();
        $repository->save(Kit::firstAid());

        $courses = new Courses($repository);
        $certificates = new InMemoryCertificates();
        $awarding = new Awarding($courses, $certificates, new CredentialIssuer(Kit::issuer(), Kit::signer(), Kit::METHOD), new Securing(Kit::signer(), Kit::METHOD, $securing, $clock), new FixedUrls(), $clock);
        $certificate = $awarding->award('first-aid', 'Ada Lovelace', 'https://ada.example.org', new Attainment(80));
        $courses->revise('first-aid', 'Advanced rescue', 'New.', 'Pass.');

        self::assertSame('First aid', SignedCredential::courseName($certificate));

        $page = (string) Register::controller($repository, $certificates, $clock)->certificate($certificate->code->value)->getContent();
        self::assertStringContainsString('>First aid</a>', $page);
        self::assertStringNotContainsString('Advanced rescue', $page);

        $pdf = new CertificatePdf(new PagedMedia(), new FixedUrls(), Translations::translator(), Kit::issuer(), PageSize::letter(), bake: false)->document($certificate, 'en')->render();
        self::assertStringContainsString('/Title '.Metadata::text('Certificate of completion — First aid').' ', $pdf);
        self::assertStringContainsString('(First aid)', PdfStreams::of($pdf));
        self::assertStringNotContainsString('Advanced rescue', PdfStreams::of($pdf));

        $renewal = $awarding->recertify($certificate->code->value, 'https://ada.example.org', new Attainment(80));
        self::assertSame('Advanced rescue', SignedCredential::courseName($renewal));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function securings(): iterable
    {
        yield 'a token' => [Securing::JWT];
        yield 'a document with its proof' => [Securing::DATA_INTEGRITY];
    }

    /**
     * @return iterable<string, array{string, array<array-key, mixed>}>
     */
    public static function namelessCredentials(): iterable
    {
        yield 'no token' => ['header.payload.signature', []];
        yield 'no JSON' => ['{', []];
        yield 'no subject' => ['{"name":"x"}', []];
        yield 'a subject that is no object' => ['{"credentialSubject":"Ada"}', []];
        yield 'no achievement' => ['{"credentialSubject":{"id":"did:example:ada"}}', ['id' => 'did:example:ada']];
        yield 'an achievement that is no object' => ['{"credentialSubject":{"achievement":"First"}}', ['achievement' => 'First']];
        yield 'no name' => ['{"credentialSubject":{"achievement":{"id":"x"}}}', ['achievement' => ['id' => 'x']]];
        yield 'an empty name' => ['{"credentialSubject":{"achievement":{"name":""}}}', ['achievement' => ['name' => '']]];
        yield 'a name that is no text' => ['{"credentialSubject":{"achievement":{"name":3}}}', ['achievement' => ['name' => 3]]];
    }

    /**
     * @param array<array-key, mixed> $subject
     */
    #[DataProvider('namelessCredentials')]
    public function testACredentialThatDoesNotNameTheCourseLeavesItsNameNow(string $credential, array $subject): void
    {
        $certificate = Kit::awarded(credential: $credential);

        self::assertSame($subject, SignedCredential::subject($certificate));
        self::assertSame('First aid', SignedCredential::courseName($certificate));
    }
}
