<?php

declare(strict_types=1);

namespace Phil\WalletPasses;

/**
 * The barcodes both wallets draw.
 */
enum BarcodeFormat: string
{
    case Qr = 'qr';
    case Pdf417 = 'pdf417';
    case Aztec = 'aztec';
    case Code128 = 'code128';
}
