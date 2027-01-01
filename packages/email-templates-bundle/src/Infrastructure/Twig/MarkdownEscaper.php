<?php

declare(strict_types=1);

namespace Phil\EmailTemplatesBundle\Infrastructure\Twig;

use Override;
use Twig\Environment;
use Twig\Extension\AbstractExtension;
use Twig\Node\Expression\ConstantExpression;
use Twig\Node\Node;
use Twig\Runtime\EscaperRuntime;
use Twig\TwigFilter;

/**
 * The `escape` filter of the sandbox, which Twig's automatic escaping calls too: in a Markdown body, the punctuation of a
 * value becomes character references as well, so that a name given by a visitor is read as text and never as a link, an
 * image or a heading. What the template writes itself stays Markdown.
 *
 * Markdown reads the references back everywhere but in code, where `inCode()` does.
 */
final class MarkdownEscaper extends AbstractExtension
{
    private const string PUNCTUATION = '/[\\\\`*_{}\[\]()#+.!|~=:@-]/';

    /** A reference of this class as an HTML of Markdown code shows it: the leading zeros tell it from any other. */
    private const string REFERENCE_IN_CODE = '/&amp;(#0{4}\d{2,3};)/';

    #[Override]
    public function getFilters(): array
    {
        $options = ['needs_environment' => true, 'needs_context' => true, 'is_safe_callback' => $this->safeFor(...)];

        return [
            new TwigFilter('escape', $this->escape(...), $options),
            new TwigFilter('e', $this->escape(...), $options),
        ];
    }

    public static function inCode(string $html): string
    {
        return preg_replace_callback(
            '~<code\b[^>]*+>.*?</code>~s',
            static fn (array $code): string => preg_replace(self::REFERENCE_IN_CODE, '&$1', $code[0]) ?? $code[0],
            $html,
        ) ?? $html;
    }

    /**
     * @param array<array-key, mixed> $context
     */
    private function escape(Environment $environment, array $context, mixed $string, string $strategy = 'html', ?string $charset = null, bool $autoescape = false): mixed
    {
        $escaped = $environment->getRuntime(EscaperRuntime::class)->escape($string, $strategy, $charset, $autoescape);
        $stash = $context[RenderStash::CONTEXT_NAME] ?? null;

        if ('html' !== $strategy || !\is_string($escaped) || !$stash instanceof RenderStash || RenderMode::Markdown !== $stash->mode) {
            return $escaped;
        }

        return $this->reference($escaped);
    }

    /**
     * The strategy a call names is the one its result is safe for, as with the filter of Twig.
     *
     * @return list<mixed>
     */
    private function safeFor(Node $arguments): array
    {
        foreach ($arguments as $strategy) {
            return $strategy instanceof ConstantExpression ? [$strategy->getAttribute('value')] : [];
        }

        return ['html'];
    }

    /**
     * The references the HTML escaping wrote, `&#039;` among them, are left whole.
     */
    private function reference(string $html): string
    {
        return preg_replace_callback(
            '/&(?:\w+|#\d+);(*SKIP)(*FAIL)|'.substr(self::PUNCTUATION, 1),
            static fn (array $match): string => \sprintf('&#0000%d;', \ord($match[0])),
            $html,
        ) ?? $html;
    }
}
