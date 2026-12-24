<?php

declare(strict_types=1);

namespace Phil\EmailTemplatesBundle\Tests\Unit\Application;

use Phil\EmailTemplatesBundle\Application\CommercialTemplates;
use Phil\EmailTemplatesBundle\Application\EmailComposer;
use Phil\EmailTemplatesBundle\Application\Rendering\EmailRenderer;
use Phil\EmailTemplatesBundle\Application\Rendering\RenderOptions;
use Phil\EmailTemplatesBundle\Domain\Exception\RenderingFailed;
use Phil\EmailTemplatesBundle\Domain\Exception\SenderNotIdentified;
use Phil\EmailTemplatesBundle\Domain\ValueObject\Locale;
use Phil\EmailTemplatesBundle\Domain\ValueObject\SenderIdentity;
use Phil\EmailTemplatesBundle\Domain\ValueObject\Site;
use Phil\EmailTemplatesBundle\Domain\ValueObject\TemplateKey;
use Phil\EmailTemplatesBundle\Infrastructure\Twig\TwigLayout;
use Phil\EmailTemplatesBundle\Tests\Fixtures\Stage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CommercialTemplates::class)]
#[CoversClass(EmailRenderer::class)]
#[CoversClass(SenderNotIdentified::class)]
#[CoversClass(TwigLayout::class)]
final class CommercialTemplatesTest extends TestCase
{
    public function testACommercialEmailShowsItsSenderInBothParts(): void
    {
        $email = $this->stage()->renderer->render('welcome', ['name' => 'Ada']);

        self::assertStringContainsString("Fish &amp; Co<br>1 Main Street<br>\nMontréal<br>514 555-0100", $email->html);
        self::assertStringEndsWith("Fish & Co\n1 Main Street\nMontréal\n514 555-0100\n", $email->text);
        self::assertSame(1, substr_count($email->text, 'Fish & Co'));
    }

    public function testATextPartWrittenByHandGetsTheSenderAtItsEnd(): void
    {
        self::assertSame("Code: 7\n\nFish & Co\n1 Main Street\nMontréal\n514 555-0100\n", $this->stage()->renderer->render('plain')->text);
    }

    public function testAnyOtherEmailIsLeftAsItIs(): void
    {
        $email = $this->stage()->renderer->render('ticket', $this->samples('ticket'));

        self::assertStringNotContainsString('Fish', $email->html.$email->text);
        self::assertStringNotContainsString('<tr class="phil-email-footer">', $email->html);
    }

    public function testNoSiteSendsUnderTheNameOfAnother(): void
    {
        $shop = new SenderIdentity('Shop', '2 Main Street', 'shop@example.com');
        $renderer = $this->stage(new CommercialTemplates(['plain'], ['main' => $this->sender(), 'shop' => $shop]))->renderer;

        self::assertStringEndsWith("Shop\n2 Main Street\nshop@example.com\n", $renderer->render('plain', [], new RenderOptions(Site::fromString('shop')))->text);
        self::assertStringContainsString('Fish & Co', $renderer->render('plain')->text);

        $this->expectException(SenderNotIdentified::class);
        $renderer->render('plain', [], new RenderOptions(Site::fromString('other')));
    }

    public function testACommercialEmailWithoutSenderIsNotSentButStillPreviewed(): void
    {
        $stage = $this->stage(new CommercialTemplates(['plain'], ['shop' => $this->sender()]));
        $template = $stage->resolver->resolve(TemplateKey::fromString('plain'), Site::shared(), Locale::fromString('en'));
        self::assertSame("Code: 7\n", $stage->renderer->renderSamples($template, Site::shared())->text);
        self::assertSame('Plain 7', new EmailComposer($stage->renderer)->compose('plain', options: new RenderOptions(Site::fromString('shop')))->getSubject());

        foreach (['main' => 'by the site "main" without its sender', '' => 'without its sender'] as $site => $words) {
            try {
                new EmailComposer($stage->renderer)->compose('plain', options: new RenderOptions(Site::fromString($site)));
                self::fail('The email was composed.');
            } catch (SenderNotIdentified $senderNotIdentified) {
                self::assertSame('The commercial template "plain" is not sent '.$words.': set phil_email_templates.commercial.sites for each site, or commercial.sender when the application has one site only, with its name, mailing_address and contact.', $senderNotIdentified->getMessage());
            }
        }
    }

    public function testALayoutThatDoesNotShowTheSenderInFullIsRefusedWhateverTheTextPartSays(): void
    {
        $stage = new Stage(commercial: new CommercialTemplates(['plain', 'welcome'], ['main' => new SenderIdentity('Code', '7', 'x')]), layout: '@Fixtures/anonymous.html.twig');

        self::assertStringEndsWith("Code\n7\nx\n", $stage->renderer->render('plain')->text, 'The body of the email names the address.');

        foreach (['plain' => [], 'welcome' => ['name' => 'Ada']] as $key => $values) {
            $stage = new Stage(commercial: new CommercialTemplates([$key], ['main' => $this->sender()]), layout: '@Fixtures/anonymous.html.twig');

            try {
                $stage->renderer->render($key, $values);
                self::fail('The layout was accepted.');
            } catch (RenderingFailed $renderingFailed) {
                self::assertSame('The layout of the commercial template "'.$key.'" does not show its sender: write the name, the mailing_address and the contact of "sender".', $renderingFailed->getMessage());
            }
        }
    }

    private function stage(?CommercialTemplates $commercial = null): Stage
    {
        return new Stage(commercial: $commercial ?? new CommercialTemplates(['welcome', 'plain'], ['main' => $this->sender()]));
    }

    private function sender(): SenderIdentity
    {
        return new SenderIdentity('Fish & Co', "1 Main Street\nMontréal", '514 555-0100');
    }

    /**
     * @return array<string, mixed>
     */
    private function samples(string $key): array
    {
        return $this->stage()->resolver->resolve(TemplateKey::fromString($key), Site::shared(), Locale::fromString('en'))->definition->schema->samples();
    }
}
