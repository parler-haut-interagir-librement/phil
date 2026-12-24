<?php

declare(strict_types=1);

// Generated from libphonenumber's metadata (Apache License 2.0) by Phil\Phone\Metadata\MetadataImporter.
return ['id' => 'LA', 'countryCode' => 856, 'internationalPrefix' => '00', 'preferredInternationalPrefix' => null, 'nationalPrefix' => '0', 'nationalPrefixForParsing' => '0', 'nationalPrefixTransformRule' => null, 'leadingDigits' => null, 'preferredExtnPrefix' => null, 'general' => ['pattern' => '(?:2\\d|3)\\d{8}|(?:[235-8]\\d|41)\\d{6}', 'lengths' => [8, 9, 10]], 'types' => ['fixedLine' => ['pattern' => '(?:2[13]|[35-7][14]|41|8[1468])\\d{6}', 'lengths' => [8]], 'mobile' => ['pattern' => '208[78]\\d{6}|(?:20[23579]|30)\\d{7}', 'lengths' => [9, 10]]], 'formats' => [['pattern' => '(\\d{2})(\\d{3})(\\d{3})', 'leadingDigits' => '2[13]|3[14]|[4-8]', 'format' => '$1 $2 $3', 'nationalRule' => '0$1', 'intlFormat' => '$1 $2 $3'], ['pattern' => '(\\d{2})(\\d{2})(\\d{2})(\\d{3})', 'leadingDigits' => '3', 'format' => '$1 $2 $3 $4', 'nationalRule' => '0$1', 'intlFormat' => '$1 $2 $3 $4'], ['pattern' => '(\\d{2})(\\d{2})(\\d{3})(\\d{3})', 'leadingDigits' => '2', 'format' => '$1 $2 $3 $4', 'nationalRule' => '0$1', 'intlFormat' => '$1 $2 $3 $4']]];
