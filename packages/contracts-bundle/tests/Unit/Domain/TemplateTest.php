<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Tests\Unit\Domain;

use Phil\ContractsBundle\Domain\Exception\ContractRefused;
use Phil\ContractsBundle\Domain\Template\ContractTemplate;
use Phil\ContractsBundle\Domain\Template\DocumentFormat;
use Phil\ContractsBundle\Domain\Template\SigningOrder;
use Phil\ContractsBundle\Domain\Template\TemplateCatalog;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ContractTemplate::class)]
#[CoversClass(DocumentFormat::class)]
#[CoversClass(TemplateCatalog::class)]
#[CoversClass(ContractRefused::class)]
final class TemplateTest extends TestCase
{
    public function testATemplateKeepsWhatItIsGiven(): void
    {
        $template = new ContractTemplate('a', 1, 'T', DocumentFormat::Html, 'b', ['x'], SigningOrder::Parallel, 366, 120);

        self::assertSame(['a', 1, 'T', DocumentFormat::Html, 'b', ['x'], SigningOrder::Parallel, 366, 120], [$template->code, $template->version, $template->title, $template->format, $template->body, $template->roles, $template->order, $template->signingDays, $template->termMonths]);
    }

    public function testTheDefaults(): void
    {
        $template = new ContractTemplate('a', 1, 'T', DocumentFormat::Text, 'b', ['x']);

        self::assertSame([SigningOrder::Sequential, 30, null], [$template->order, $template->signingDays, $template->termMonths]);
    }

    /**
     * @return iterable<string, array{string, int, string, string, list<string>, int, int|null}>
     */
    public static function boundaries(): iterable
    {
        yield 'a code of 64 characters' => ['a'.str_repeat('-', 63), 1, 'T', 'b', ['x'], 1, 1];
        yield 'a code of digits, dots and underscores' => ['0.a_b', 1, 'T', 'b', ['x'], 1, 1];
        yield 'a title of 255 characters' => ['a', 1, str_repeat('é', 255), 'b', ['x'], 1, 1];
        yield 'a role of 32 characters' => ['a', 1, 'T', 'b', ['a'.str_repeat('_', 30).'-'], 1, 1];
        yield 'a role with digits' => ['a', 1, 'T', 'b', ['a9'], 1, 1];
        yield 'a year of signing and ten years of term' => ['a', 1, 'T', 'b', ['x'], 366, 120];
    }

    /**
     * @param list<string> $roles
     */
    #[DataProvider('boundaries')]
    public function testTheBoundariesAreAccepted(string $code, int $version, string $title, string $body, array $roles, int $signingDays, ?int $termMonths): void
    {
        self::assertSame($code, new ContractTemplate($code, $version, $title, DocumentFormat::Text, $body, $roles, SigningOrder::Sequential, $signingDays, $termMonths)->code);
    }

    /**
     * @return iterable<string, array{string, int, string, string, list<string>, int, int|null, string}>
     */
    public static function invalid(): iterable
    {
        yield 'an empty code' => ['', 1, 'T', 'b', ['x'], 30, null, 'its code is 1 to 64'];
        yield 'a code of 65 characters' => ['a'.str_repeat('b', 64), 1, 'T', 'b', ['x'], 30, null, 'its code is 1 to 64'];
        yield 'a code in capitals' => ['A', 1, 'T', 'b', ['x'], 30, null, 'its code is 1 to 64'];
        yield 'a code starting with a dash' => ['-a', 1, 'T', 'b', ['x'], 30, null, 'its code is 1 to 64'];
        yield 'a code with a trailing line' => ["a\n", 1, 'T', 'b', ['x'], 30, null, 'its code is 1 to 64'];
        yield 'a version 0' => ['a', 0, 'T', 'b', ['x'], 30, null, 'its version is 1 or more'];
        yield 'a blank title' => ['a', 1, ' ', 'b', ['x'], 30, null, 'its title is 1 to 255'];
        yield 'a title of 256 characters' => ['a', 1, str_repeat('é', 256), 'b', ['x'], 30, null, 'its title is 1 to 255'];
        yield 'a blank body' => ['a', 1, 'T', "\n ", ['x'], 30, null, 'its body is empty'];
        yield 'no role' => ['a', 1, 'T', 'b', [], 30, null, 'it names its signing roles, each once'];
        yield 'a role twice' => ['a', 1, 'T', 'b', ['x', 'x'], 30, null, 'it names its signing roles, each once'];
        yield 'a role in capitals' => ['a', 1, 'T', 'b', ['x', 'Y'], 30, null, 'the role "Y" is not'];
        yield 'a role starting with a digit' => ['a', 1, 'T', 'b', ['9'], 30, null, 'the role "9" is not'];
        yield 'a role of 33 characters' => ['a', 1, 'T', 'b', [str_repeat('a', 33)], 30, null, 'is not 1 to 32'];
        yield 'a role with a trailing line' => ['a', 1, 'T', 'b', ["x\n"], 30, null, 'is not 1 to 32'];
        yield 'no day to sign' => ['a', 1, 'T', 'b', ['x'], 0, null, '1 to 366 days to sign'];
        yield 'more than a year to sign' => ['a', 1, 'T', 'b', ['x'], 367, null, '1 to 366 days to sign'];
        yield 'a term of no month' => ['a', 1, 'T', 'b', ['x'], 30, 0, 'its term is 1 to 120 months'];
        yield 'a term over ten years' => ['a', 1, 'T', 'b', ['x'], 30, 121, 'its term is 1 to 120 months'];
    }

    /**
     * @param list<string> $roles
     */
    #[DataProvider('invalid')]
    public function testAnInvalidTemplateIsRefused(string $code, int $version, string $title, string $body, array $roles, int $signingDays, ?int $termMonths, string $why): void
    {
        $this->expectException(ContractRefused::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('The contract template "%s" is invalid: ', $code));
        $this->expectExceptionMessageIsOrContains($why);

        new ContractTemplate($code, $version, $title, DocumentFormat::Text, $body, $roles, SigningOrder::Sequential, $signingDays, $termMonths);
    }

    public function testTheFieldsAreReadOnceInTheirOrder(): void
    {
        $template = new ContractTemplate('a', 1, 'T', DocumentFormat::Text, '{{ b }} {{a}} {{  b  }} {{ c.d_9 }} {{ 9 }} {{ e-f }} { g }', ['x']);

        self::assertSame(['b', 'a', 'c.d_9'], $template->fields());
    }

    public function testAFieldNameIsAtMost64Characters(): void
    {
        $long = 'a'.str_repeat('b', 63);
        $template = new ContractTemplate('a', 1, 'T', DocumentFormat::Text, '{{ '.$long.' }} {{ '.$long.'c }}', ['x']);

        self::assertSame([$long], $template->fields());
    }

    public function testRenderingFillsEveryFieldInOnePass(): void
    {
        $template = new ContractTemplate('a', 1, 'T', DocumentFormat::Text, '{{ client }} pays {{fee}}; {{ client }} signs.', ['x']);

        self::assertSame('{{ fee }} pays 10 $; {{ fee }} signs.', $template->render(['client' => '{{ fee }}', 'fee' => '10 $', 'unused' => 'x']));
    }

    public function testAMissingFieldIsRefused(): void
    {
        $template = new ContractTemplate('a', 1, 'T', DocumentFormat::Text, '{{ client }} {{ fee }} {{ term }}', ['x']);

        $this->expectException(ContractRefused::class);
        $this->expectExceptionMessageIsOrContains('The contract template "a" needs the fields fee, term.');

        $template->render(['client' => 'Ada']);
    }

    public function testEachFormatEscapesItsValues(): void
    {
        $value = '<b>"Ada" & *Co*</b>';

        self::assertSame('<p><b>"Ada" & *Co*</b></p>', new ContractTemplate('a', 1, 'T', DocumentFormat::Text, '<p>{{ v }}</p>', ['x'])->render(['v' => $value]));
        self::assertSame('<p>&lt;b&gt;&quot;Ada&quot; &amp; *Co*&lt;/b&gt;</p>', new ContractTemplate('a', 1, 'T', DocumentFormat::Html, '<p>{{ v }}</p>', ['x'])->render(['v' => $value]));
        self::assertSame("&apos; \u{FFFD}", DocumentFormat::Html->escape("' \xFF"));
        self::assertSame('\\<b\\>"Ada" \\& \\*Co\\*\\</b\\>', DocumentFormat::Markdown->escape($value));
        self::assertSame('\\\\ \\` \\_ \\{\\} \\[\\] \\(\\) \\# \\+ \\- \\. \\! \\| \\~ a1', DocumentFormat::Markdown->escape('\\ ` _ {} [] () # + - . ! | ~ a1'));
    }

    public function testTheCatalogFindsATemplateByCode(): void
    {
        $a = new ContractTemplate('a', 1, 'T', DocumentFormat::Text, 'b', ['x']);
        $b = new ContractTemplate('b', 1, 'T', DocumentFormat::Text, 'b', ['x']);
        $catalog = new TemplateCatalog([$a, $b]);

        self::assertSame($b, $catalog->get('b'));
        self::assertSame([$a, $b], $catalog->all());
    }

    public function testTheCatalogRefusesAnUnknownCode(): void
    {
        $this->expectException(ContractRefused::class);
        $this->expectExceptionMessageIsOrContains('No contract template is known as "c".');

        new TemplateCatalog([])->get('c');
    }

    public function testTheCatalogRefusesTwoTemplatesWithOneCode(): void
    {
        $this->expectException(ContractRefused::class);
        $this->expectExceptionMessageIsOrContains('The contract template "a" is invalid: another template has the same code.');

        new TemplateCatalog([new ContractTemplate('a', 1, 'T', DocumentFormat::Text, 'b', ['x']), new ContractTemplate('a', 2, 'T', DocumentFormat::Text, 'b', ['x'])]);
    }
}
