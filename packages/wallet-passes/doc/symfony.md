# In a Symfony application

The package has no bundle: this page holds the files an application needs, which the tests of the package run as they
are. The namespaces, the tickets and `example.org` are yours to change. Take only the half you use, Apple or Google.

```sh
composer require phil/wallet-passes symfony/rate-limiter doctrine/dbal
```

## The services

In `config/packages/wallet.yaml`:

```yaml
framework:
    rate_limiter:
        wallet:
            policy: sliding_window
            limit: 60
            interval: '1 minute'

services:
    _defaults:
        autowire: true
        autoconfigure: true

    App\Controller\WalletController: ~
    App\Wallet\DbalPassRegistry: ~
    App\Wallet\TicketPasses: ~

    Phil\WalletPasses\Apple\PassRegistry: '@App\Wallet\DbalPassRegistry'
    Phil\WalletPasses\Apple\CurrentPasses: '@App\Wallet\TicketPasses'

    Phil\WalletPasses\Apple\SigningIdentity:
        factory: [~, fromPem]
        arguments:
            $certificate: '%env(base64:WALLET_CERTIFICATE)%'
            $privateKey: '%env(base64:WALLET_PRIVATE_KEY)%'
            $intermediatePath: '%env(WALLET_INTERMEDIATE_PATH)%'
            $passTypeIdentifier: '%env(WALLET_PASS_TYPE)%'
            $teamIdentifier: '%env(WALLET_TEAM)%'

    Phil\WalletPasses\Apple\PassPackager: ~
    Phil\WalletPasses\Apple\UpdateService: ~
    Phil\WalletPasses\Apple\UpdateNotifier: ~

    Phil\WalletPasses\Apple\AuthenticationTokens:
        arguments:
            # The current secret first. Its name stays with the passes: never give it to another secret.
            $secrets:
                k2027: '%env(WALLET_TOKEN_SECRET)%'

    Phil\WalletPasses\Apple\PushSender:
        factory: [~, withIdentity]

    Phil\WalletPasses\Google\ServiceAccount:
        factory: [~, fromJson]
        arguments:
            $json: '%env(base64:GOOGLE_WALLET_ACCOUNT)%'

    app.wallet.google_limits:
        class: Phil\SafeHttp\Limits
        factory: ['Phil\WalletPasses\Google\WalletApi', limits]
        autowire: false

    app.wallet.google_client:
        class: Phil\SafeHttp\SafeHttpClient
        autowire: false
        arguments:
            $limits: '@app.wallet.google_limits'

    Phil\WalletPasses\Google\WalletApi:
        arguments:
            $client: '@app.wallet.google_client'

    Phil\WalletPasses\Google\SaveLinks:
        arguments:
            $origins: ['https://example.org']
```

| Variable | What it holds |
|---|---|
| `WALLET_CERTIFICATE` | The certificate of the pass type, in PEM, then in base64 on one line |
| `WALLET_PRIVATE_KEY` | Its private key, the same way; add `$passphrase` to the arguments when the key has a password |
| `WALLET_INTERMEDIATE_PATH` | The path of the WWDR intermediate, in PEM: it is public, and may stay with the code |
| `WALLET_PASS_TYPE` | The pass type identifier, such as `pass.org.example.ticket` |
| `WALLET_TEAM` | The identifier of your team at Apple, 10 characters |
| `WALLET_TOKEN_SECRET` | 32 random bytes or more, for the tokens of the passes |
| `GOOGLE_WALLET_ACCOUNT` | The JSON key of the service account, in base64 on one line |

Keep the secret ones in the vault of Symfony:

```sh
base64 < certificate.pem | tr -d '\n' | php bin/console secrets:set WALLET_CERTIFICATE -
openssl rand -hex 32 | php bin/console secrets:set WALLET_TOKEN_SECRET -
```

`$origins` lists the HTTPS origins of the pages that show the Google button. `limit` counts the requests of one address
of the network for one path: Wallet sends few. [Certificates and accounts](accounts.md) says where each value comes
from.

To change the secret of the tokens, put the new one first, under a new name, and keep the former ones after it:

```yaml
$secrets:
    k2028: '%env(WALLET_TOKEN_SECRET_2028)%'
    k2027: '%env(WALLET_TOKEN_SECRET)%'
```

## The routes

```php
namespace App\Controller;

use Phil\WalletPasses\Apple\UpdateService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\RateLimit;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The addresses Apple Wallet calls. The token of the pass protects them, not a session.
 */
#[AsController]
#[RateLimit('wallet')]
#[Route('/wallet/v1', stateless: true)]
final readonly class WalletController
{
    public function __construct(
        private UpdateService $updates,
    ) {
    }

    #[Route('/devices/{device}/registrations/{passType}/{serial}', methods: ['POST'])]
    public function register(Request $request, string $device, string $passType, string $serial): Response
    {
        return $this->updates->register($request, $device, $passType, $serial);
    }

    #[Route('/devices/{device}/registrations/{passType}/{serial}', methods: ['DELETE'])]
    public function unregister(Request $request, string $device, string $passType, string $serial): Response
    {
        return $this->updates->unregister($request, $device, $passType, $serial);
    }

    #[Route('/devices/{device}/registrations/{passType}', methods: ['GET'])]
    public function changed(Request $request, string $device, string $passType): Response
    {
        return $this->updates->changed($request, $device, $passType);
    }

    #[Route('/passes/{passType}/{serial}', methods: ['GET'])]
    public function pass(Request $request, string $passType, string $serial): Response
    {
        return $this->updates->pass($request, $passType, $serial);
    }

    #[Route('/log', methods: ['POST'])]
    public function log(Request $request): Response
    {
        return $this->updates->log($request);
    }
}
```

Leave `/wallet/v1` out of your firewall's sign-in: with Symfony Security, a firewall of its own with `security: false`.

## The pass as it is now

`TicketRepository` stands for what your application has. The images are read from `assets/wallet`.

```php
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
```

The registry is on [its own page](registry.md).

## Giving the pass

In a controller that verified that the ticket belongs to the person:

```php
use Phil\WalletPasses\Apple\PassPackager;
use Symfony\Component\HttpFoundation\Response;

$current = $ticketPasses->current($packager->passTypeIdentifier(), $serial) ?? throw $this->createNotFoundException();

return new Response($packager->package($current->pass), headers: [
    'Content-Type' => PassPackager::MEDIA_TYPE,
    'Content-Disposition' => 'attachment; filename="ticket.pkpass"',
    'Cache-Control' => 'private, no-store',
]);
```

Call `DbalPassRegistry::add()` once before, when the ticket is made: without it, `current()` gives nothing.
