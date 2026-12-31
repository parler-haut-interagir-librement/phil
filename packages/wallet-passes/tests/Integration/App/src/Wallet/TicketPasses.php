<?php

declare(strict_types=1);

namespace App\Wallet;

use Phil\WalletPasses\Apple\ApplePass;
use Phil\WalletPasses\Apple\Artwork;
use Phil\WalletPasses\Apple\AuthenticationTokens;
use Phil\WalletPasses\Apple\CurrentPass;
use Phil\WalletPasses\Apple\CurrentPasses;
use Phil\WalletPasses\Apple\Field;
use Phil\WalletPasses\Apple\Fields;
use Phil\WalletPasses\Apple\PassStyle;
use Phil\WalletPasses\Apple\UpdateAddress;
use Phil\WalletPasses\Barcode;
use Phil\WalletPasses\BarcodeFormat;
use Phil\WalletPasses\LocalizedText;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The pass of a ticket, as it is now.
 */
final readonly class TicketPasses implements CurrentPasses
{
    public function __construct(
        private DbalPassRegistry $registry,
        private AuthenticationTokens $tokens,
        private TicketRepository $tickets,
        #[Autowire('%kernel.project_dir%/assets/wallet')]
        private string $images,
    ) {
    }

    public function current(string $passType, string $serial): ?CurrentPass
    {
        $ticket = $this->tickets->find($serial);
        $key = $this->registry->tokenKey($passType, $serial);
        $changedAt = $this->registry->changedAt($passType, $serial);

        if (\in_array(null, [$ticket, $key, $changedAt], true)) {
            return null;
        }

        $pass = new ApplePass(
            PassStyle::EventTicket,
            $serial,
            'Example Hall',
            LocalizedText::of('en', ['en' => 'Ticket for '.$ticket->event, 'fr' => 'Billet pour '.$ticket->event]),
            [new Barcode(BarcodeFormat::Qr, $ticket->code, $ticket->code)],
            new Fields(primary: [
                Field::dateTime(
                    'starts',
                    LocalizedText::of('en', ['en' => 'Starts', 'fr' => 'Début']),
                    $ticket->startsAt,
                    changeMessage: LocalizedText::of('en', ['en' => 'New time: %@', 'fr' => 'Nouvelle heure : %@']),
                ),
            ]),
            Artwork::of([
                'icon.png' => (string) file_get_contents($this->images.'/icon.png'),
                'icon@2x.png' => (string) file_get_contents($this->images.'/icon@2x.png'),
            ]),
            voided: $ticket->isCancelled,
            updates: new UpdateAddress('https://example.org/wallet', $this->tokens->tokenFor($passType, $serial, $key)),
        );

        return new CurrentPass($pass, $changedAt);
    }
}
