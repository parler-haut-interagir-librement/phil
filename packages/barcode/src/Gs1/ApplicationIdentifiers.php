<?php

declare(strict_types=1);

namespace Phil\Barcode\Gs1;

/**
 * The application identifiers the package knows, from the GS1 General Specifications: those of trade items,
 * logistic units, batches and dates, measures, amounts, locations and the company's internal ones. GS1 assigns
 * identifiers so that none is the start of another: a reader finds an element's identifier by its first two, three
 * or four digits.
 */
final class ApplicationIdentifiers
{
    /** @var array<array-key, ApplicationIdentifier>|null the identifiers by code, a code without a leading zero an integer key */
    private static ?array $all = null;

    /**
     * The identifier written so, or null when the package does not know it.
     */
    public static function find(string $code): ?ApplicationIdentifier
    {
        return self::table()[$code] ?? null;
    }

    /**
     * The identifier that starts the text at `$offset`, or null when no known one does.
     */
    public static function at(string $text, int $offset): ?ApplicationIdentifier
    {
        $all = self::table();

        for ($length = 2; $length <= 4; ++$length) {
            $code = substr($text, $offset, $length);

            if (isset($all[$code])) {
                return $all[$code];
            }
        }

        return null;
    }

    /**
     * Every known identifier.
     *
     * @return list<ApplicationIdentifier>
     */
    public static function all(): array
    {
        return array_values(self::table());
    }

    /**
     * @return array<array-key, ApplicationIdentifier>
     */
    private static function table(): array
    {
        return self::$all ??= self::build();
    }

    /**
     * @return array<array-key, ApplicationIdentifier>
     */
    private static function build(): array
    {
        $d = ValueFormat::Digits;
        $date = ValueFormat::Date;
        $list = [
            new ApplicationIdentifier('00', 'SSCC', 18, 18, $d, checkDigitOf: 18),
            new ApplicationIdentifier('01', 'GTIN', 14, 14, $d, checkDigitOf: 14),
            new ApplicationIdentifier('02', 'CONTENT', 14, 14, $d, checkDigitOf: 14),
            new ApplicationIdentifier('10', 'BATCH/LOT', 1, 20),
            new ApplicationIdentifier('11', 'PROD DATE', 6, 6, $date),
            new ApplicationIdentifier('12', 'DUE DATE', 6, 6, $date),
            new ApplicationIdentifier('13', 'PACK DATE', 6, 6, $date),
            new ApplicationIdentifier('15', 'BEST BEFORE or BEST BY', 6, 6, $date),
            new ApplicationIdentifier('16', 'SELL BY', 6, 6, $date),
            new ApplicationIdentifier('17', 'USE BY or EXPIRY', 6, 6, $date),
            new ApplicationIdentifier('20', 'VARIANT', 2, 2, $d),
            new ApplicationIdentifier('21', 'SERIAL', 1, 20),
            new ApplicationIdentifier('22', 'CPV', 1, 20),
            new ApplicationIdentifier('235', 'TPX', 1, 28),
            new ApplicationIdentifier('240', 'ADDITIONAL ID', 1, 30),
            new ApplicationIdentifier('241', 'CUST. PART No.', 1, 30),
            new ApplicationIdentifier('242', 'MTO VARIANT', 1, 6, $d),
            new ApplicationIdentifier('243', 'PCN', 1, 20),
            new ApplicationIdentifier('250', 'SECONDARY SERIAL', 1, 30),
            new ApplicationIdentifier('251', 'REF. TO SOURCE', 1, 30),
            new ApplicationIdentifier('253', 'GDTI', 13, 30, numericPrefix: 13, checkDigitOf: 13),
            new ApplicationIdentifier('254', 'GLN EXTENSION COMPONENT', 1, 20),
            new ApplicationIdentifier('255', 'GCN', 13, 25, $d, checkDigitOf: 13),
            new ApplicationIdentifier('30', 'VAR. COUNT', 1, 8, $d),
            new ApplicationIdentifier('37', 'COUNT', 1, 8, $d),
            new ApplicationIdentifier('400', 'ORDER NUMBER', 1, 30),
            new ApplicationIdentifier('401', 'GINC', 1, 30),
            new ApplicationIdentifier('402', 'GSIN', 17, 17, $d, checkDigitOf: 17),
            new ApplicationIdentifier('403', 'ROUTE', 1, 30),
            new ApplicationIdentifier('410', 'SHIP TO LOC', 13, 13, $d, checkDigitOf: 13),
            new ApplicationIdentifier('411', 'BILL TO', 13, 13, $d, checkDigitOf: 13),
            new ApplicationIdentifier('412', 'PURCHASE FROM', 13, 13, $d, checkDigitOf: 13),
            new ApplicationIdentifier('413', 'SHIP FOR LOC', 13, 13, $d, checkDigitOf: 13),
            new ApplicationIdentifier('414', 'LOC No.', 13, 13, $d, checkDigitOf: 13),
            new ApplicationIdentifier('415', 'PAY TO', 13, 13, $d, checkDigitOf: 13),
            new ApplicationIdentifier('416', 'PROD/SERV LOC', 13, 13, $d, checkDigitOf: 13),
            new ApplicationIdentifier('417', 'PARTY', 13, 13, $d, checkDigitOf: 13),
            new ApplicationIdentifier('420', 'SHIP TO POST', 1, 20),
            new ApplicationIdentifier('421', 'SHIP TO POST', 4, 12, numericPrefix: 3),
            new ApplicationIdentifier('422', 'ORIGIN', 3, 3, $d),
            new ApplicationIdentifier('423', 'COUNTRY - INITIAL PROCESS.', 3, 15, $d),
            new ApplicationIdentifier('424', 'COUNTRY - PROCESS.', 3, 3, $d),
            new ApplicationIdentifier('425', 'COUNTRY - DISASSEMBLY', 3, 15, $d),
            new ApplicationIdentifier('426', 'COUNTRY - FULL PROCESS', 3, 3, $d),
            new ApplicationIdentifier('7001', 'NSN', 13, 13, $d),
            new ApplicationIdentifier('7003', 'EXPIRY TIME', 10, 10, ValueFormat::DateTime),
            new ApplicationIdentifier('7006', 'FIRST FREEZE DATE', 6, 6, $date),
            new ApplicationIdentifier('7240', 'PROTOCOL', 1, 20),
            new ApplicationIdentifier('8001', 'DIMENSIONS', 14, 14, $d),
            new ApplicationIdentifier('8002', 'CMT No.', 1, 20),
            new ApplicationIdentifier('8003', 'GRAI', 14, 30, numericPrefix: 14, checkDigitOf: 14),
            new ApplicationIdentifier('8004', 'GIAI', 1, 30),
            new ApplicationIdentifier('8005', 'PRICE PER UNIT', 6, 6, $d),
            new ApplicationIdentifier('8006', 'ITIP', 18, 18, $d, checkDigitOf: 14),
            new ApplicationIdentifier('8007', 'IBAN', 1, 34),
            new ApplicationIdentifier('8008', 'PROD TIME', 8, 12, $d),
            new ApplicationIdentifier('8017', 'GSRN - PROVIDER', 18, 18, $d, checkDigitOf: 18),
            new ApplicationIdentifier('8018', 'GSRN - RECIPIENT', 18, 18, $d, checkDigitOf: 18),
            new ApplicationIdentifier('8020', 'REF No.', 1, 25),
            new ApplicationIdentifier('8200', 'PRODUCT URL', 1, 70),
            new ApplicationIdentifier('90', 'INTERNAL', 1, 30),
        ];

        foreach (range(91, 99) as $code) {
            $list[] = new ApplicationIdentifier((string) $code, 'INTERNAL', 1, 90);
        }

        // Measures, six digits whose decimals the identifier's last digit says: (3103) is a net weight in kg to
        // the gram.
        foreach (['310' => 'NET WEIGHT (kg)', '311' => 'LENGTH (m)', '312' => 'WIDTH (m)', '313' => 'HEIGHT (m)', '314' => 'AREA (m²)', '315' => 'NET VOLUME (l)', '316' => 'NET VOLUME (m³)', '320' => 'NET WEIGHT (lb)', '330' => 'GROSS WEIGHT (kg)', '356' => 'NET WEIGHT (t oz)', '357' => 'NET VOLUME (oz)'] as $base => $title) {
            for ($n = 0; $n <= 5; ++$n) {
                $list[] = new ApplicationIdentifier($base.$n, $title, 6, 6, $d, decimals: $n);
            }
        }

        // Amounts and prices: (392n) a price in the currency of the till, (393n) one preceded by its ISO 4217 code.
        foreach (['390' => ['AMOUNT', 0], '391' => ['AMOUNT', 3], '392' => ['PRICE', 0], '393' => ['PRICE', 3]] as $base => [$title, $currency]) {
            for ($n = 0; $n <= 9; ++$n) {
                $list[] = new ApplicationIdentifier($base.$n, $title, $currency + 1, $currency + 15, $d, decimals: $n);
            }
        }

        for ($n = 0; $n <= 3; ++$n) {
            $list[] = new ApplicationIdentifier('394'.$n, 'PRCNT OFF', 4, 4, $d, decimals: $n);
        }

        $all = [];

        foreach ($list as $identifier) {
            $all[$identifier->code] = $identifier;
        }

        return $all;
    }
}
