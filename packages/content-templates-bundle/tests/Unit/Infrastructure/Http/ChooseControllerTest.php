<?php

declare(strict_types=1);

namespace Phil\ContentTemplatesBundle\Tests\Unit\Infrastructure\Http;

use Phil\ContentTemplates\Field;
use Phil\ContentTemplates\Purpose;
use Phil\ContentTemplates\Scope;
use Phil\ContentTemplates\Template;
use Phil\ContentTemplatesBundle\Infrastructure\Http\ChooseController;
use Phil\ContentTemplatesBundle\Infrastructure\Http\Pages;
use Phil\ContentTemplatesBundle\Tests\Unit\Fixture\Web;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

#[CoversClass(ChooseController::class)]
#[CoversClass(Pages::class)]
final class ChooseControllerTest extends TestCase
{
    private Web $web;

    protected function setUp(): void
    {
        $this->web = new Web();
        $board = Scope::container('committee', 'board');
        $this->web->store->save(Template::of(
            'minutes',
            'Minutes',
            Purpose::Content,
            "# Minutes of {{ today }}\n\nTime: {{ time }}, by {{ author.name }}\n{{#each decisions}}\n- {{ decision }}\n{{/each}}",
            [
                Field::text('time', 'Time', 'When it starts', required: true),
                Field::rows('decisions', 'Decisions', [Field::text('decision', 'Decision')]),
            ],
            $board,
            description: 'One per meeting <b>of the board</b>.',
            guides: ['Who was absent?'],
        ));
        $this->web->store->save(Template::of('agenda', 'Agenda', Purpose::Content, 'Agenda <script>', scope: $board));
        $this->web->store->save(Template::of('blank', 'Blank page', Purpose::Content, ''));
        $this->web->store->save(Template::of('refund', 'Refund', Purpose::SupportReply, 'Refunded.'));
    }

    public function testTheTemplatesSideBySideWithThePreviewOfTheFirst(): void
    {
        $html = $this->choose(new Request(), 'content', 'committee', 'board');

        self::assertStringContainsString('<h1>Start from a template</h1>', $html);
        self::assertSame(['Agenda', 'Minutes', 'Blank page'], $this->links($html));
        self::assertStringContainsString('href="/templates/content/committee/board?template=agenda" aria-current="page">Agenda</a>', $html);
        self::assertStringContainsString('<h2 id="phil-content-templates-preview">Preview of Agenda</h2>', $html);
        self::assertStringContainsString('<pre>Agenda &lt;script&gt;</pre>', $html);
        self::assertStringContainsString('<p>One per meeting &lt;b&gt;of the board&lt;/b&gt;.</p>', $html);
        self::assertStringContainsString('<a href="/new?template=agenda&amp;purpose=content&amp;type=committee&amp;id=board">Use Agenda</a>', $html);
        self::assertStringNotContainsString('<em>Default</em>', $html);
        self::assertStringNotContainsString('What you will fill in', $html);
        self::assertStringNotContainsString('never published', $html);
    }

    public function testTheDefaultIsSelectedAtFirst(): void
    {
        $this->web->library->setDefault(Purpose::Content, Scope::container('committee', 'board'), 'minutes');
        $html = $this->choose(new Request(), 'content', 'committee', 'board');

        self::assertStringContainsString('aria-current="page">Minutes</a>', $html);
        self::assertStringContainsString("Minutes</a>\n                            <em>Default</em>", $html);
        self::assertSame(1, substr_count($html, '<em>Default</em>'));
        self::assertStringContainsString("<pre># Minutes of 2026-12-16\n\nTime: \\[Time\\], by \\[author.name\\]\n- \\[Decision\\]\n</pre>", $html);
        self::assertStringContainsString('<dt>Time (required)</dt>', $html);
        self::assertStringContainsString('<dd>When it starts</dd>', $html);
        self::assertStringContainsString('<dt>Decisions</dt>', $html);
        self::assertSame(1, substr_count($html, '<dd>'));
        self::assertStringContainsString('<li>Who was absent?</li>', $html);
    }

    public function testTheTemplateAskedForIsSelected(): void
    {
        $this->web->library->setDefault(Purpose::Content, Scope::container('committee', 'board'), 'minutes');
        $html = $this->choose(new Request(['template' => 'blank']), 'content', 'committee', 'board');

        self::assertStringContainsString('aria-current="page">Blank page</a>', $html);
        self::assertSame(1, substr_count($html, 'aria-current'));
        self::assertStringContainsString('<pre></pre>', $html);
        self::assertStringContainsString('/new?template=blank&amp;', $html);
    }

    public function testATemplateNotOfferedThereIsNotSelected(): void
    {
        $html = $this->choose(new Request(['template' => 'refund']), 'content');

        self::assertSame(['Blank page'], $this->links($html));
        self::assertStringContainsString('href="/templates/content?template=blank" aria-current="page"', $html);
        self::assertStringContainsString('<a href="/new?template=blank&amp;purpose=content">Use Blank page</a>', $html);
    }

    public function testThePreviewIsInTheTimezoneAndLocaleOfThePage(): void
    {
        $this->web->store->save(Template::of('day', 'Day', Purpose::SupportReply, ['en' => 'On {{ today }}', 'fr' => 'Le {{ today }}']));
        $request = new Request(['template' => 'day']);
        $request->setLocale('fr_CA');

        $html = $this->web->chooser(null, 'Asia/Tokyo')->choose($request, 'support-reply')->getContent();

        self::assertIsString($html);
        self::assertStringContainsString('<pre lang="fr">Le 2026-12-17</pre>', $html);
        self::assertStringNotContainsString('/new', $html);
        self::assertStringNotContainsString('Use Day', $html);
    }

    /**
     * @param non-empty-array<string, string>|string $body
     */
    #[DataProvider('previewLanguages')]
    public function testThePreviewSaysItsLanguage(array|string $body, string $pre): void
    {
        $this->web->store->save(Template::of('day', 'Day', Purpose::SupportReply, $body));
        $request = new Request(['template' => 'day']);
        $request->setLocale('fr_CA');

        self::assertStringContainsString($pre, (string) $this->web->chooser()->choose($request, 'support-reply')->getContent());
    }

    /**
     * @return iterable<string, array{non-empty-array<string, string>|string, string}>
     */
    public static function previewLanguages(): iterable
    {
        yield 'another language, for want of its own' => [['en' => 'Hello'], '<pre lang="en">Hello</pre>'];
        yield 'a language of a region' => [['en' => 'Hello', 'fr_CA' => 'Bonjour'], '<pre lang="fr-ca">Bonjour</pre>'];
        yield 'every language' => ['Bonjour', '<pre>Bonjour</pre>'];
    }

    public function testNothingOffered(): void
    {
        $html = $this->choose(new Request(), 'moderation-reply');

        self::assertStringContainsString('<h1>Moderation replies</h1>', $html);
        self::assertStringContainsString('<p>No template is offered here yet.</p>', $html);
        self::assertStringNotContainsString('<pre>', $html);
    }

    public function testThePageInFrench(): void
    {
        $web = new Web('fr');
        $web->store->save(Template::of('a', 'Accueil', Purpose::SupportReply, 'Bonjour', [Field::text('n', 'Nom', required: true)], guides: ['Qui ?']));

        $html = $web->chooser()->choose(new Request(), 'support-reply')->getContent();

        self::assertIsString($html);
        self::assertStringContainsString('<title>Gabarits</title>', $html);
        self::assertStringContainsString('<h1>Réponses types</h1>', $html);
        self::assertStringContainsString('Aperçu de Accueil', $html);
        self::assertStringContainsString('Nom (obligatoire)', $html);
        self::assertStringContainsString('Questions pour vous guider, jamais publiées', $html);
        self::assertStringContainsString('Employer Accueil', $html);
    }

    public function testPickingWhereTheVoterRefusesIsDenied(): void
    {
        $this->expectException(AccessDeniedException::class);
        $this->choose(new Request(), 'content', 'committee', 'other');
    }

    public function testTheGlobalScopeIsAskedOfTheVoterToo(): void
    {
        $this->web->voter->open = ['committee:board'];

        $this->expectException(AccessDeniedException::class);
        $this->choose(new Request(), 'content');
    }

    public function testAnUnknownPurposeIsNotFound(): void
    {
        $this->expectException(NotFoundHttpException::class);
        $this->choose(new Request(), 'blog');
    }

    public function testAContainerThatCannotBeIsNotFound(): void
    {
        $this->expectException(NotFoundHttpException::class);
        $this->choose(new Request(), 'content', 'committee', "board\x00");
    }

    public function testATypeWithoutIdentifierIsTheGlobalScope(): void
    {
        self::assertSame(['Blank page'], $this->links($this->choose(new Request(), 'content', 'committee')));
    }

    public function testTheRoutes(): void
    {
        self::assertSame('/templates/support-reply', $this->web->urls->generate(ChooseController::CHOOSE, ['purpose' => 'support-reply']));
        self::assertSame('/templates/moderation-reply/team/42', $this->web->urls->generate(ChooseController::CHOOSE_IN, ['purpose' => 'moderation-reply', 'type' => 'team', 'id' => '42']));
    }

    private function choose(Request $request, string $purpose, ?string $type = null, ?string $id = null): string
    {
        $response = $this->web->chooser()->choose($request, $purpose, $type, $id);
        self::assertSame(200, $response->getStatusCode());
        $html = $response->getContent();
        self::assertIsString($html);

        return $html;
    }

    /**
     * @return list<string> the labels of the templates listed, in order
     */
    private function links(string $html): array
    {
        preg_match_all('#<a href="/templates/[^"]*"(?: aria-current="page")?>([^<]*)</a>#', $html, $matches);

        return $matches[1];
    }
}
