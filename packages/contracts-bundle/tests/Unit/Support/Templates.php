<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Tests\Unit\Support;

use DateTimeImmutable;
use DateTimeZone;
use Phil\ContractsBundle\Domain\Signing\SignerDetails;
use Phil\ContractsBundle\Domain\Template\ContractTemplate;
use Phil\ContractsBundle\Domain\Template\DocumentFormat;
use Phil\ContractsBundle\Domain\Template\SigningOrder;
use Phil\ContractsBundle\Domain\Template\TemplateCatalog;

final class Templates
{
    public static function at(string $date): DateTimeImmutable
    {
        return new DateTimeImmutable($date, new DateTimeZone('UTC'));
    }

    public static function service(SigningOrder $order = SigningOrder::Sequential, ?int $termMonths = 12): ContractTemplate
    {
        return new ContractTemplate('service', 3, 'Service agreement', DocumentFormat::Text, '{{ client }} pays {{ fee }}.', ['client', 'provider'], $order, 14, $termMonths);
    }

    public static function catalog(): TemplateCatalog
    {
        return new TemplateCatalog([
            self::service(),
            new ContractTemplate('parallel', 1, 'Joint agreement', DocumentFormat::Text, '{{ client }} pays {{ fee }}.', ['client', 'provider'], SigningOrder::Parallel, 14, 12),
            new ContractTemplate('open-ended', 1, 'Licence', DocumentFormat::Text, 'Licence to {{ client }}.', ['client'], SigningOrder::Sequential, 14),
        ]);
    }

    /**
     * @return array<string, SignerDetails>
     */
    public static function signers(): array
    {
        return [
            'client' => new SignerDetails('Ada Lovelace', 'ada@example.com', 'user-ada'),
            'provider' => new SignerDetails('Bob Babbage', 'bob@example.com'),
        ];
    }
}
