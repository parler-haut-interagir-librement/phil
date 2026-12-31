<!-- phil-dev source-sha256=2201ab5961826fc8822d52516fd3df2f639882af0cc4646aea1d9955eaff918c -->
# Dans une application Symfony

Le paquet n'a pas de bundle : cette page contient les fichiers qu'il faut à une application, que les tests du paquet
lancent tels quels. Les espaces de noms, les billets et `example.org` sont à changer. Ne prenez que la moitié qui vous
sert, Apple ou Google.

```sh
composer require phil/wallet-passes symfony/rate-limiter doctrine/dbal
```

## Les services

Dans `config/packages/wallet.yaml` :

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

| Variable | Ce qu'elle contient |
|---|---|
| `WALLET_CERTIFICATE` | Le certificat du type de passe, en PEM, puis en base64 sur une ligne |
| `WALLET_PRIVATE_KEY` | Sa clé privée, de la même façon ; ajoutez `$passphrase` aux arguments quand la clé a un mot de passe |
| `WALLET_INTERMEDIATE_PATH` | Le chemin de l'intermédiaire WWDR, en PEM : il est public, et peut rester avec le code |
| `WALLET_PASS_TYPE` | L'identifiant du type de passe, comme `pass.org.example.ticket` |
| `WALLET_TEAM` | L'identifiant de votre équipe chez Apple, 10 caractères |
| `WALLET_TOKEN_SECRET` | 32 octets aléatoires ou plus, pour les jetons des passes |
| `GOOGLE_WALLET_ACCOUNT` | La clé JSON du compte de service, en base64 sur une ligne |

Gardez celles qui sont secrètes dans le coffre de Symfony :

```sh
base64 < certificate.pem | tr -d '\n' | php bin/console secrets:set WALLET_CERTIFICATE -
openssl rand -hex 32 | php bin/console secrets:set WALLET_TOKEN_SECRET -
```

`$origins` liste les origines HTTPS des pages qui montrent le bouton de Google. `limit` compte les requêtes d'une
adresse du réseau pour un chemin : Wallet en envoie peu. [Certificats et comptes](accounts.md) dit d'où vient chaque
valeur.

Pour changer le secret des jetons, mettez le nouveau en premier, sous un nouveau nom, et gardez les anciens après lui :

```yaml
$secrets:
    k2028: '%env(WALLET_TOKEN_SECRET_2028)%'
    k2027: '%env(WALLET_TOKEN_SECRET)%'
```

## Les routes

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

Laissez `/wallet/v1` hors de la connexion de votre pare-feu : avec Symfony Security, un pare-feu à part avec
`security: false`.

## Le passe tel qu'il est maintenant

`TicketRepository` représente ce que votre application a déjà. Les images sont lues dans `assets/wallet`.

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

Le registre est sur [sa propre page](registry.md).

## Remettre le passe

Dans un contrôleur qui a vérifié que le billet appartient à la personne :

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

Appelez `DbalPassRegistry::add()` une fois avant, quand le billet est fait : sans lui, `current()` ne rend rien.
