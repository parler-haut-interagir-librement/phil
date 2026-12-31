<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Google;

/**
 * Who may keep one pass, and on how many devices.
 */
enum Holders: string
{
    case OnePersonAllDevices = 'ONE_USER_ALL_DEVICES';
    case OnePersonOneDevice = 'ONE_USER_ONE_DEVICE';
    case SeveralPeople = 'MULTIPLE_HOLDERS';
}
