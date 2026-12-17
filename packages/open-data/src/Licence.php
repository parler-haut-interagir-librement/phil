<?php

declare(strict_types=1);

namespace Phil\OpenData;

/**
 * The open licences a dataset is published under, by their SPDX identifier.
 */
enum Licence: string
{
    case Cc0 = 'CC0-1.0';
    case CcBy = 'CC-BY-4.0';
    case CcBySa = 'CC-BY-SA-4.0';
    case OpenGovernmentCanada = 'OGL-Canada-2.0';
    case Odbl = 'ODbL-1.0';

    public function title(): string
    {
        return match ($this) {
            self::Cc0 => 'Creative Commons Zero v1.0 Universal',
            self::CcBy => 'Creative Commons Attribution 4.0 International',
            self::CcBySa => 'Creative Commons Attribution Share Alike 4.0 International',
            self::OpenGovernmentCanada => 'Open Government Licence - Canada',
            self::Odbl => 'Open Data Commons Open Database License v1.0',
        };
    }

    public function url(): string
    {
        return match ($this) {
            self::Cc0 => 'https://creativecommons.org/publicdomain/zero/1.0/',
            self::CcBy => 'https://creativecommons.org/licenses/by/4.0/',
            self::CcBySa => 'https://creativecommons.org/licenses/by-sa/4.0/',
            self::OpenGovernmentCanada => 'https://open.canada.ca/en/open-government-licence-canada',
            self::Odbl => 'https://opendatacommons.org/licenses/odbl/1-0/',
        };
    }
}
