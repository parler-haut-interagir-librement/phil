<?php

declare(strict_types=1);

namespace Phil\OpenData;

/**
 * Where the rows of a dataset come from. An aggregate drawn from personal information is anonymized information under
 * section 23 of the Québec *Act respecting the protection of personal information in the private sector*: the whole
 * process of the regulation (chapter A-2.1, r. 0.1) applies before and after it is published.
 */
enum Source: string
{
    case NonPersonal = 'non-personal';
    case PersonalInformation = 'personal-information';
}
