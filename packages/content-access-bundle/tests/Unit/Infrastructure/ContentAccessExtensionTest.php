<?php

declare(strict_types=1);

namespace Phil\ContentAccessBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\ContentAccess\AccessDecider;
use Phil\ContentAccess\AccessPolicy;
use Phil\ContentAccess\Entitlement\Grant;
use Phil\ContentAccess\Entitlement\InMemoryEntitlements;
use Phil\ContentAccess\PreviewCut;
use Phil\ContentAccessBundle\Application\ContentAccess;
use Phil\ContentAccessBundle\Infrastructure\Security\TokenViewers;
use Phil\ContentAccessBundle\Infrastructure\Twig\ContentAccessExtension;
use Phil\ContentAccessBundle\Tests\Fixtures\Article;
use Phil\ContentAccessBundle\Tests\Fixtures\Policies;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Twig\Environment;
use Twig\Extension\AttributeExtension;
use Twig\Loader\ArrayLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;
use Twig\TwigFunction;

#[CoversClass(ContentAccessExtension::class)]
final class ContentAccessExtensionTest extends TestCase
{
    private const array BLOCKS = [
        ['type' => 'paragraph', 'data' => ['text' => 'Free part']],
        ['type' => 'access-cut'],
        ['type' => 'paragraph', 'data' => ['text' => 'Paid part']],
    ];

    private const string TEMPLATE = <<<'TWIG'
        {%- set decision = content_access(content) -%}
        {{ decision.access.value }}:{% for block in content_visible_blocks(decision, blocks) %}[{{ block.data.text }}]{% endfor %}
        TWIG;

    public function testItNamesThreeFunctions(): void
    {
        $names = array_map(static fn (TwigFunction $function): string => $function->getName(), new AttributeExtension(ContentAccessExtension::class)->getFunctions());

        self::assertSame(['content_access', 'content_visible_blocks', 'content_access_structured_data'], $names);
    }

    public function testATemplateRendersOnlyTheBlocksTheViewerReads(): void
    {
        self::assertSame('full:[Free part][Paid part]', $this->render('ada', self::TEMPLATE, ['content' => Policies::feature('tier:gold')]));
        self::assertSame('preview:[Free part]', $this->render('bob', self::TEMPLATE, ['content' => new Article('a', Policies::feature('tier:gold'))]));
        self::assertSame('locked:', $this->render('bob', self::TEMPLATE, ['content' => Policies::feature('tier:gold', false)]));
    }

    public function testTheFactsOfTheTemplateReachTheRule(): void
    {
        $template = '{{ content_access(content, {"lesson.done": done}).access.value }}';

        self::assertSame('full', $this->render('bob', $template, ['content' => Policies::fact('lesson.done'), 'done' => true]));
        self::assertSame('hidden', $this->render('bob', $template, ['content' => Policies::fact('lesson.done'), 'done' => null]));
    }

    public function testTheStructuredDataAreTheSameForEveryone(): void
    {
        $template = '{{ content_access_structured_data(content)|json_encode|raw }}';
        $expected = '{"isAccessibleForFree":false,"hasPart":[{"@type":"WebPageElement","isAccessibleForFree":false,"cssSelector":".reserved"}]}';

        self::assertSame($expected, $this->render('ada', $template, ['content' => Policies::feature('tier:gold')]));
        self::assertSame($expected, $this->render('bob', $template, ['content' => new Article('a', Policies::feature('tier:gold'))]));
        self::assertSame('{"isAccessibleForFree":true}', $this->render('bob', $template, ['content' => AccessPolicy::public()]));
    }

    /**
     * @param array<string, mixed> $context
     */
    private function render(string $user, string $template, array $context): string
    {
        $twig = new Environment(new ArrayLoader(['page' => $template]), ['strict_variables' => true, 'autoescape' => 'html']);
        $extension = $this->extension($user);
        $twig->addExtension(new AttributeExtension(ContentAccessExtension::class));
        $twig->addRuntimeLoader(new FactoryRuntimeLoader([ContentAccessExtension::class => static fn (): ContentAccessExtension => $extension]));

        return $twig->render('page', [...$context, 'blocks' => self::BLOCKS]);
    }

    private function extension(string $user): ContentAccessExtension
    {
        $clock = new MockClock('2026-11-28 10:00:00 UTC');
        $tokens = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken(new InMemoryUser($user, null, ['ROLE_USER']), 'main', ['ROLE_USER']));

        $entitlements = new InMemoryEntitlements()->with('ada', new Grant('tier:gold', new DateTimeImmutable('2026-01-01 UTC')));

        return new ContentAccessExtension(new ContentAccess(new AccessDecider($entitlements, $clock), new TokenViewers($tokens), new PreviewCut(), $clock));
    }
}
