<?php

declare(strict_types=1);

/*
 * Any bytes answered by either bank, its XML, JSON or ZIP archive: rates of positive ratios on or before the day asked, or "unavailable", never
 * another error nor a warning.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\CurrencyDisplay\BankOfCanadaRateSource;
use Phil\CurrencyDisplay\EuropeanCentralBankHistoryRateSource;
use Phil\CurrencyDisplay\EuropeanCentralBankRateSource;
use Phil\CurrencyDisplay\Exception\RateUnavailable;
use Phil\CurrencyDisplay\ReferenceRateSource;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$day = new DateTimeImmutable('2026-12-08');

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($day): void {
    set_error_handler(static function (int $level, string $message): never {
        throw new LogicException('A warning escaped: '.$message);
    });

    try {
        foreach ([BankOfCanadaRateSource::class, EuropeanCentralBankRateSource::class, EuropeanCentralBankHistoryRateSource::class] as $class) {
            /** @var ReferenceRateSource $source */
            $source = new $class(new MockHttpClient(new MockResponse($input)));
            try {
                $quotes = $source->quotes($day);
            } catch (RateUnavailable) {
                continue;
            }
            if ($quotes->observedOn->format('Y-m-d') > '2026-12-08') {
                throw new LogicException('Rates of a later day were kept.');
            }
            foreach ($quotes->currencies() as $currency) {
                $rate = $quotes->rate($quotes->base, $currency);
                if ($rate->numerator <= 0 || $rate->denominator <= 0) {
                    throw new LogicException('A rate was kept that is not a positive ratio.');
                }
            }
        }
    } finally {
        restore_error_handler();
    }
});
