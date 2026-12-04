<?php

declare(strict_types=1);

namespace Phil\Barcode\Tests\Unit\Gs1;

use Phil\Barcode\Gs1\ApplicationIdentifier;
use Phil\Barcode\Gs1\ApplicationIdentifiers;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * The table of the identifiers, row by row as the GS1 General Specifications give it: a length, a format, a check
 * digit or a number of decimals changed by mistake changes what a reader accepts.
 */
#[CoversClass(ApplicationIdentifiers::class)]
#[CoversClass(ApplicationIdentifier::class)]
final class ApplicationIdentifiersTableTest extends TestCase
{
    /**
     * Code, title, fewest and most characters, format, leading digits, digits under a check digit, decimals.
     */
    private const array TABLE = [
        ['00', 'SSCC', 18, 18, 'Digits', 0, 18, null],
        ['01', 'GTIN', 14, 14, 'Digits', 0, 14, null],
        ['02', 'CONTENT', 14, 14, 'Digits', 0, 14, null],
        ['10', 'BATCH/LOT', 1, 20, 'Characters', 0, null, null],
        ['11', 'PROD DATE', 6, 6, 'Date', 0, null, null],
        ['12', 'DUE DATE', 6, 6, 'Date', 0, null, null],
        ['13', 'PACK DATE', 6, 6, 'Date', 0, null, null],
        ['15', 'BEST BEFORE or BEST BY', 6, 6, 'Date', 0, null, null],
        ['16', 'SELL BY', 6, 6, 'Date', 0, null, null],
        ['17', 'USE BY or EXPIRY', 6, 6, 'Date', 0, null, null],
        ['20', 'VARIANT', 2, 2, 'Digits', 0, null, null],
        ['21', 'SERIAL', 1, 20, 'Characters', 0, null, null],
        ['22', 'CPV', 1, 20, 'Characters', 0, null, null],
        ['235', 'TPX', 1, 28, 'Characters', 0, null, null],
        ['240', 'ADDITIONAL ID', 1, 30, 'Characters', 0, null, null],
        ['241', 'CUST. PART No.', 1, 30, 'Characters', 0, null, null],
        ['242', 'MTO VARIANT', 1, 6, 'Digits', 0, null, null],
        ['243', 'PCN', 1, 20, 'Characters', 0, null, null],
        ['250', 'SECONDARY SERIAL', 1, 30, 'Characters', 0, null, null],
        ['251', 'REF. TO SOURCE', 1, 30, 'Characters', 0, null, null],
        ['253', 'GDTI', 13, 30, 'Characters', 13, 13, null],
        ['254', 'GLN EXTENSION COMPONENT', 1, 20, 'Characters', 0, null, null],
        ['255', 'GCN', 13, 25, 'Digits', 0, 13, null],
        ['30', 'VAR. COUNT', 1, 8, 'Digits', 0, null, null],
        ['37', 'COUNT', 1, 8, 'Digits', 0, null, null],
        ['400', 'ORDER NUMBER', 1, 30, 'Characters', 0, null, null],
        ['401', 'GINC', 1, 30, 'Characters', 0, null, null],
        ['402', 'GSIN', 17, 17, 'Digits', 0, 17, null],
        ['403', 'ROUTE', 1, 30, 'Characters', 0, null, null],
        ['410', 'SHIP TO LOC', 13, 13, 'Digits', 0, 13, null],
        ['411', 'BILL TO', 13, 13, 'Digits', 0, 13, null],
        ['412', 'PURCHASE FROM', 13, 13, 'Digits', 0, 13, null],
        ['413', 'SHIP FOR LOC', 13, 13, 'Digits', 0, 13, null],
        ['414', 'LOC No.', 13, 13, 'Digits', 0, 13, null],
        ['415', 'PAY TO', 13, 13, 'Digits', 0, 13, null],
        ['416', 'PROD/SERV LOC', 13, 13, 'Digits', 0, 13, null],
        ['417', 'PARTY', 13, 13, 'Digits', 0, 13, null],
        ['420', 'SHIP TO POST', 1, 20, 'Characters', 0, null, null],
        ['421', 'SHIP TO POST', 4, 12, 'Characters', 3, null, null],
        ['422', 'ORIGIN', 3, 3, 'Digits', 0, null, null],
        ['423', 'COUNTRY - INITIAL PROCESS.', 3, 15, 'Digits', 0, null, null],
        ['424', 'COUNTRY - PROCESS.', 3, 3, 'Digits', 0, null, null],
        ['425', 'COUNTRY - DISASSEMBLY', 3, 15, 'Digits', 0, null, null],
        ['426', 'COUNTRY - FULL PROCESS', 3, 3, 'Digits', 0, null, null],
        ['7001', 'NSN', 13, 13, 'Digits', 0, null, null],
        ['7003', 'EXPIRY TIME', 10, 10, 'DateTime', 0, null, null],
        ['7006', 'FIRST FREEZE DATE', 6, 6, 'Date', 0, null, null],
        ['7240', 'PROTOCOL', 1, 20, 'Characters', 0, null, null],
        ['8001', 'DIMENSIONS', 14, 14, 'Digits', 0, null, null],
        ['8002', 'CMT No.', 1, 20, 'Characters', 0, null, null],
        ['8003', 'GRAI', 14, 30, 'Characters', 14, 14, null],
        ['8004', 'GIAI', 1, 30, 'Characters', 0, null, null],
        ['8005', 'PRICE PER UNIT', 6, 6, 'Digits', 0, null, null],
        ['8006', 'ITIP', 18, 18, 'Digits', 0, 14, null],
        ['8007', 'IBAN', 1, 34, 'Characters', 0, null, null],
        ['8008', 'PROD TIME', 8, 12, 'Digits', 0, null, null],
        ['8017', 'GSRN - PROVIDER', 18, 18, 'Digits', 0, 18, null],
        ['8018', 'GSRN - RECIPIENT', 18, 18, 'Digits', 0, 18, null],
        ['8020', 'REF No.', 1, 25, 'Characters', 0, null, null],
        ['8200', 'PRODUCT URL', 1, 70, 'Characters', 0, null, null],
        ['90', 'INTERNAL', 1, 30, 'Characters', 0, null, null],
        ['91', 'INTERNAL', 1, 90, 'Characters', 0, null, null],
        ['92', 'INTERNAL', 1, 90, 'Characters', 0, null, null],
        ['93', 'INTERNAL', 1, 90, 'Characters', 0, null, null],
        ['94', 'INTERNAL', 1, 90, 'Characters', 0, null, null],
        ['95', 'INTERNAL', 1, 90, 'Characters', 0, null, null],
        ['96', 'INTERNAL', 1, 90, 'Characters', 0, null, null],
        ['97', 'INTERNAL', 1, 90, 'Characters', 0, null, null],
        ['98', 'INTERNAL', 1, 90, 'Characters', 0, null, null],
        ['99', 'INTERNAL', 1, 90, 'Characters', 0, null, null],
        ['3100', 'NET WEIGHT (kg)', 6, 6, 'Digits', 0, null, 0],
        ['3101', 'NET WEIGHT (kg)', 6, 6, 'Digits', 0, null, 1],
        ['3102', 'NET WEIGHT (kg)', 6, 6, 'Digits', 0, null, 2],
        ['3103', 'NET WEIGHT (kg)', 6, 6, 'Digits', 0, null, 3],
        ['3104', 'NET WEIGHT (kg)', 6, 6, 'Digits', 0, null, 4],
        ['3105', 'NET WEIGHT (kg)', 6, 6, 'Digits', 0, null, 5],
        ['3110', 'LENGTH (m)', 6, 6, 'Digits', 0, null, 0],
        ['3111', 'LENGTH (m)', 6, 6, 'Digits', 0, null, 1],
        ['3112', 'LENGTH (m)', 6, 6, 'Digits', 0, null, 2],
        ['3113', 'LENGTH (m)', 6, 6, 'Digits', 0, null, 3],
        ['3114', 'LENGTH (m)', 6, 6, 'Digits', 0, null, 4],
        ['3115', 'LENGTH (m)', 6, 6, 'Digits', 0, null, 5],
        ['3120', 'WIDTH (m)', 6, 6, 'Digits', 0, null, 0],
        ['3121', 'WIDTH (m)', 6, 6, 'Digits', 0, null, 1],
        ['3122', 'WIDTH (m)', 6, 6, 'Digits', 0, null, 2],
        ['3123', 'WIDTH (m)', 6, 6, 'Digits', 0, null, 3],
        ['3124', 'WIDTH (m)', 6, 6, 'Digits', 0, null, 4],
        ['3125', 'WIDTH (m)', 6, 6, 'Digits', 0, null, 5],
        ['3130', 'HEIGHT (m)', 6, 6, 'Digits', 0, null, 0],
        ['3131', 'HEIGHT (m)', 6, 6, 'Digits', 0, null, 1],
        ['3132', 'HEIGHT (m)', 6, 6, 'Digits', 0, null, 2],
        ['3133', 'HEIGHT (m)', 6, 6, 'Digits', 0, null, 3],
        ['3134', 'HEIGHT (m)', 6, 6, 'Digits', 0, null, 4],
        ['3135', 'HEIGHT (m)', 6, 6, 'Digits', 0, null, 5],
        ['3140', 'AREA (m²)', 6, 6, 'Digits', 0, null, 0],
        ['3141', 'AREA (m²)', 6, 6, 'Digits', 0, null, 1],
        ['3142', 'AREA (m²)', 6, 6, 'Digits', 0, null, 2],
        ['3143', 'AREA (m²)', 6, 6, 'Digits', 0, null, 3],
        ['3144', 'AREA (m²)', 6, 6, 'Digits', 0, null, 4],
        ['3145', 'AREA (m²)', 6, 6, 'Digits', 0, null, 5],
        ['3150', 'NET VOLUME (l)', 6, 6, 'Digits', 0, null, 0],
        ['3151', 'NET VOLUME (l)', 6, 6, 'Digits', 0, null, 1],
        ['3152', 'NET VOLUME (l)', 6, 6, 'Digits', 0, null, 2],
        ['3153', 'NET VOLUME (l)', 6, 6, 'Digits', 0, null, 3],
        ['3154', 'NET VOLUME (l)', 6, 6, 'Digits', 0, null, 4],
        ['3155', 'NET VOLUME (l)', 6, 6, 'Digits', 0, null, 5],
        ['3160', 'NET VOLUME (m³)', 6, 6, 'Digits', 0, null, 0],
        ['3161', 'NET VOLUME (m³)', 6, 6, 'Digits', 0, null, 1],
        ['3162', 'NET VOLUME (m³)', 6, 6, 'Digits', 0, null, 2],
        ['3163', 'NET VOLUME (m³)', 6, 6, 'Digits', 0, null, 3],
        ['3164', 'NET VOLUME (m³)', 6, 6, 'Digits', 0, null, 4],
        ['3165', 'NET VOLUME (m³)', 6, 6, 'Digits', 0, null, 5],
        ['3200', 'NET WEIGHT (lb)', 6, 6, 'Digits', 0, null, 0],
        ['3201', 'NET WEIGHT (lb)', 6, 6, 'Digits', 0, null, 1],
        ['3202', 'NET WEIGHT (lb)', 6, 6, 'Digits', 0, null, 2],
        ['3203', 'NET WEIGHT (lb)', 6, 6, 'Digits', 0, null, 3],
        ['3204', 'NET WEIGHT (lb)', 6, 6, 'Digits', 0, null, 4],
        ['3205', 'NET WEIGHT (lb)', 6, 6, 'Digits', 0, null, 5],
        ['3300', 'GROSS WEIGHT (kg)', 6, 6, 'Digits', 0, null, 0],
        ['3301', 'GROSS WEIGHT (kg)', 6, 6, 'Digits', 0, null, 1],
        ['3302', 'GROSS WEIGHT (kg)', 6, 6, 'Digits', 0, null, 2],
        ['3303', 'GROSS WEIGHT (kg)', 6, 6, 'Digits', 0, null, 3],
        ['3304', 'GROSS WEIGHT (kg)', 6, 6, 'Digits', 0, null, 4],
        ['3305', 'GROSS WEIGHT (kg)', 6, 6, 'Digits', 0, null, 5],
        ['3560', 'NET WEIGHT (t oz)', 6, 6, 'Digits', 0, null, 0],
        ['3561', 'NET WEIGHT (t oz)', 6, 6, 'Digits', 0, null, 1],
        ['3562', 'NET WEIGHT (t oz)', 6, 6, 'Digits', 0, null, 2],
        ['3563', 'NET WEIGHT (t oz)', 6, 6, 'Digits', 0, null, 3],
        ['3564', 'NET WEIGHT (t oz)', 6, 6, 'Digits', 0, null, 4],
        ['3565', 'NET WEIGHT (t oz)', 6, 6, 'Digits', 0, null, 5],
        ['3570', 'NET VOLUME (oz)', 6, 6, 'Digits', 0, null, 0],
        ['3571', 'NET VOLUME (oz)', 6, 6, 'Digits', 0, null, 1],
        ['3572', 'NET VOLUME (oz)', 6, 6, 'Digits', 0, null, 2],
        ['3573', 'NET VOLUME (oz)', 6, 6, 'Digits', 0, null, 3],
        ['3574', 'NET VOLUME (oz)', 6, 6, 'Digits', 0, null, 4],
        ['3575', 'NET VOLUME (oz)', 6, 6, 'Digits', 0, null, 5],
        ['3900', 'AMOUNT', 1, 15, 'Digits', 0, null, 0],
        ['3901', 'AMOUNT', 1, 15, 'Digits', 0, null, 1],
        ['3902', 'AMOUNT', 1, 15, 'Digits', 0, null, 2],
        ['3903', 'AMOUNT', 1, 15, 'Digits', 0, null, 3],
        ['3904', 'AMOUNT', 1, 15, 'Digits', 0, null, 4],
        ['3905', 'AMOUNT', 1, 15, 'Digits', 0, null, 5],
        ['3906', 'AMOUNT', 1, 15, 'Digits', 0, null, 6],
        ['3907', 'AMOUNT', 1, 15, 'Digits', 0, null, 7],
        ['3908', 'AMOUNT', 1, 15, 'Digits', 0, null, 8],
        ['3909', 'AMOUNT', 1, 15, 'Digits', 0, null, 9],
        ['3910', 'AMOUNT', 4, 18, 'Digits', 0, null, 0],
        ['3911', 'AMOUNT', 4, 18, 'Digits', 0, null, 1],
        ['3912', 'AMOUNT', 4, 18, 'Digits', 0, null, 2],
        ['3913', 'AMOUNT', 4, 18, 'Digits', 0, null, 3],
        ['3914', 'AMOUNT', 4, 18, 'Digits', 0, null, 4],
        ['3915', 'AMOUNT', 4, 18, 'Digits', 0, null, 5],
        ['3916', 'AMOUNT', 4, 18, 'Digits', 0, null, 6],
        ['3917', 'AMOUNT', 4, 18, 'Digits', 0, null, 7],
        ['3918', 'AMOUNT', 4, 18, 'Digits', 0, null, 8],
        ['3919', 'AMOUNT', 4, 18, 'Digits', 0, null, 9],
        ['3920', 'PRICE', 1, 15, 'Digits', 0, null, 0],
        ['3921', 'PRICE', 1, 15, 'Digits', 0, null, 1],
        ['3922', 'PRICE', 1, 15, 'Digits', 0, null, 2],
        ['3923', 'PRICE', 1, 15, 'Digits', 0, null, 3],
        ['3924', 'PRICE', 1, 15, 'Digits', 0, null, 4],
        ['3925', 'PRICE', 1, 15, 'Digits', 0, null, 5],
        ['3926', 'PRICE', 1, 15, 'Digits', 0, null, 6],
        ['3927', 'PRICE', 1, 15, 'Digits', 0, null, 7],
        ['3928', 'PRICE', 1, 15, 'Digits', 0, null, 8],
        ['3929', 'PRICE', 1, 15, 'Digits', 0, null, 9],
        ['3930', 'PRICE', 4, 18, 'Digits', 0, null, 0],
        ['3931', 'PRICE', 4, 18, 'Digits', 0, null, 1],
        ['3932', 'PRICE', 4, 18, 'Digits', 0, null, 2],
        ['3933', 'PRICE', 4, 18, 'Digits', 0, null, 3],
        ['3934', 'PRICE', 4, 18, 'Digits', 0, null, 4],
        ['3935', 'PRICE', 4, 18, 'Digits', 0, null, 5],
        ['3936', 'PRICE', 4, 18, 'Digits', 0, null, 6],
        ['3937', 'PRICE', 4, 18, 'Digits', 0, null, 7],
        ['3938', 'PRICE', 4, 18, 'Digits', 0, null, 8],
        ['3939', 'PRICE', 4, 18, 'Digits', 0, null, 9],
        ['3940', 'PRCNT OFF', 4, 4, 'Digits', 0, null, 0],
        ['3941', 'PRCNT OFF', 4, 4, 'Digits', 0, null, 1],
        ['3942', 'PRCNT OFF', 4, 4, 'Digits', 0, null, 2],
        ['3943', 'PRCNT OFF', 4, 4, 'Digits', 0, null, 3],
    ];

    protected function setUp(): void
    {
        // The table is built once per process: built again here, it is measured by the tests that cover it.
        new ReflectionProperty(ApplicationIdentifiers::class, 'all')->setValue(null, null);
    }

    public function testEveryIdentifierIsTheOneOfTheSpecifications(): void
    {
        $rows = array_map(static fn (ApplicationIdentifier $identifier): array => [
            $identifier->code,
            $identifier->title,
            $identifier->minLength,
            $identifier->maxLength,
            $identifier->format->name,
            $identifier->numericPrefix,
            $identifier->checkDigitOf,
            $identifier->decimals,
        ], ApplicationIdentifiers::all());

        self::assertSame(self::TABLE, $rows);
    }

    public function testEachIdentifierIsFoundByItsCode(): void
    {
        foreach (self::TABLE as [$code]) {
            self::assertSame($code, ApplicationIdentifiers::find($code)?->code);
        }
    }
}
