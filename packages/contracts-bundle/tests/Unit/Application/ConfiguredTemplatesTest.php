<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Tests\Unit\Application;

use Phil\ContractsBundle\Application\ConfiguredTemplates;
use Phil\ContractsBundle\Domain\Template\DocumentFormat;
use Phil\ContractsBundle\Domain\Template\SigningOrder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConfiguredTemplates::class)]
final class ConfiguredTemplatesTest extends TestCase
{
    public function testTheConfigurationIsReadIntoTemplates(): void
    {
        $catalog = ConfiguredTemplates::catalog([
            'nda' => ['version' => 2, 'title' => 'NDA', 'format' => 'markdown', 'body' => '{{ a }}', 'signers' => ['client', 'provider'], 'order' => 'parallel', 'signing_days' => 5, 'term_months' => 24],
            'lease' => ['version' => 1, 'title' => 'Lease', 'format' => 'html', 'body' => 'b', 'signers' => ['tenant'], 'order' => 'sequential', 'signing_days' => null, 'term_months' => null],
        ], 21);

        $nda = $catalog->get('nda');
        self::assertSame(['nda', 2, 'NDA', DocumentFormat::Markdown, '{{ a }}', ['client', 'provider'], SigningOrder::Parallel, 5, 24], [$nda->code, $nda->version, $nda->title, $nda->format, $nda->body, $nda->roles, $nda->order, $nda->signingDays, $nda->termMonths]);
        $lease = $catalog->get('lease');
        self::assertSame([DocumentFormat::Html, SigningOrder::Sequential, 21, null], [$lease->format, $lease->order, $lease->signingDays, $lease->termMonths]);
    }
}
