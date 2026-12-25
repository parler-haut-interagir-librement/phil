<?php

declare(strict_types=1);

namespace Phil\Credits;

enum ContributorKind: string
{
    case Person = 'person';

    case Organization = 'organization';
}
