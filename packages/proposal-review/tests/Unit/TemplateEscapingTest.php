<?php

declare(strict_types=1);

namespace Phil\ProposalReview\Tests\Unit;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Speaker text is rendered escaped, never through `|raw` or with autoescaping turned off: pretalx's stored XSS
 * (GHSA-5948-5q78-cvg6) came from an organiser template that trusted it. The package's templates and the Twig shown in
 * the code blocks of its documentation are read, so that a template added later or an example copied into an
 * application fails here.
 */
#[CoversNothing]
final class TemplateEscapingTest extends TestCase
{
    /**
     * `raw` as a filter inside `{{ }}`, `{% apply raw %}`, `{% filter raw %}` and `{% autoescape false %}`, with any
     * spacing; `|raw` outside `{{ }}` is prose that names the filter.
     */
    private const string UNESCAPED = '/\{\{(?:(?!\}\}).)*\|\s*raw\b|\{%-?\s*(?:apply|filter)\s+raw\b|\{%-?\s*autoescape\s+false\b/is';

    public function testNoTemplateOrExampleRendersTextUnescaped(): void
    {
        $offenders = [];

        foreach ($this->templatesAndDocs(\dirname(__DIR__, 2)) as $path) {
            if (1 === preg_match(self::UNESCAPED, $this->twigOf($path, (string) file_get_contents($path)))) {
                $offenders[] = $path;
            }
        }

        self::assertSame([], $offenders, 'Render speaker text escaped: no |raw, no autoescape false.');
    }

    #[DataProvider('unescapedForms')]
    public function testTheCheckCatchesEachUnescapedForm(string $twig): void
    {
        self::assertMatchesRegularExpression(self::UNESCAPED, $twig);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unescapedForms(): iterable
    {
        yield 'filter' => ['{{ proposal.abstract|raw }}'];
        yield 'spaced filter' => ['{{ proposal.abstract | raw }}'];
        yield 'after another filter' => ['{{ speaker.bio|nl2br|raw }}'];
        yield 'upper case' => ['{{ talk.title|RAW }}'];
        yield 'over two lines' => ["{{ speaker.bio\n    |raw }}"];
        yield 'apply block' => ['{% apply raw %}{{ bio }}{% endapply %}'];
        yield 'trimmed filter block' => ['{%- filter raw %}{{ bio }}{% endfilter %}'];
        yield 'autoescape off' => ['{% autoescape false %}{{ bio }}{% endautoescape %}'];
    }

    public function testTheCheckLeavesEscapedTextAlone(): void
    {
        foreach (['{{ proposal.abstract }}', '{{ speaker.bio|e }}', '{{ draw|raw_count }}', '{% autoescape "html" %}{% endautoescape %}', 'the raw scores', 'never `|raw`', '{{ bio }} then |raw'] as $twig) {
            self::assertDoesNotMatchRegularExpression(self::UNESCAPED, $twig, $twig);
        }
    }

    public function testTheDocsAreReadInTheirCodeBlocksOnly(): void
    {
        $markdown = "Never `{% autoescape false %}`.\n\n```twig\n{{ bio }}\n```\n\n```twig\n{{ bio|raw }}\n```\n";

        self::assertSame("{{ bio }}\n\n{{ bio|raw }}\n", $this->twigOf('doc/usage.md', $markdown));
        self::assertSame($markdown, $this->twigOf('templates/show.html.twig', $markdown));
        self::assertMatchesRegularExpression(self::UNESCAPED, $this->twigOf('doc/usage.md', $markdown));
        self::assertDoesNotMatchRegularExpression(self::UNESCAPED, $this->twigOf('doc/usage.md', "Never `{% autoescape false %}`.\n"));
    }

    public function testTheTemplatesAndTheDocsAreRead(): void
    {
        $directory = sys_get_temp_dir().'/proposal-review-'.bin2hex(random_bytes(4));
        mkdir($directory.'/templates/review', 0o777, true);
        mkdir($directory.'/vendor/other', 0o777, true);
        mkdir($directory.'/src', 0o777, true);
        $files = ['templates/review/show.html.twig', 'README.md', 'vendor/other/page.html.twig', 'src/Board.php'];

        foreach ($files as $file) {
            file_put_contents($directory.'/'.$file, '{{ x|raw }}');
        }

        try {
            $read = array_map(static fn (string $path): string => substr($path, \strlen($directory) + 1), $this->templatesAndDocs($directory));
            sort($read);

            self::assertSame(['README.md', 'templates/review/show.html.twig'], $read);
        } finally {
            foreach ($files as $file) {
                unlink($directory.'/'.$file);
            }

            foreach (['templates/review', 'templates', 'vendor/other', 'vendor', 'src', ''] as $folder) {
                rmdir($directory.'/'.$folder);
            }
        }
    }

    /**
     * What may hold Twig: a whole template, or the fenced code blocks of a Markdown file, whose prose may name `|raw`.
     */
    private function twigOf(string $path, string $contents): string
    {
        if (!str_ends_with($path, '.md')) {
            return $contents;
        }

        preg_match_all('/^```[^\n]*\n(.*?)^```/ms', $contents, $blocks);

        return implode("\n", $blocks[1]);
    }

    /**
     * The Twig templates and the Markdown files of a package, its dependencies left out.
     *
     * @return list<string>
     */
    private function templatesAndDocs(string $directory): array
    {
        $paths = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));

        /** @var SplFileInfo $file */
        foreach ($files as $file) {
            $path = $file->getPathname();

            if (!str_contains($path, '/vendor/') && 1 === preg_match('/\.(?:twig|md)$/D', $path)) {
                $paths[] = $path;
            }
        }

        return $paths;
    }
}
