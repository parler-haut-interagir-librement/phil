<!-- phil-dev source-sha256=140720c74c06531d13c21e4321cf8fcc4fd6321847040bcfdc364b6e72e4e0fc -->
# Installation

```sh
composer require phil/invitations
```

Le paquet exige PHP 8.5 ou une version plus récente avec `ext-mbstring`, et installe `phil/access-links`, `phil/url`
et `psr/clock`. Le magasin en base de données exige `doctrine/dbal` 4.6 ou plus récent :

```sh
composer require doctrine/dbal
```

## Construire le service

`Invitations` prend un magasin, le hacheur et le format de lien de `phil/access-links`, une horloge PSR-20 et, au
besoin, une politique et un générateur aléatoire :

```php
use Phil\AccessLinks\LinkFormat;
use Phil\AccessLinks\TokenHasher;
use Phil\Invitations\Dbal\DbalInvitationStore;
use Phil\Invitations\InvitationPolicy;
use Phil\Invitations\Invitations;
use Phil\Url\Url;
use Symfony\Component\Clock\NativeClock;

$invitations = new Invitations(
    new DbalInvitationStore($connection),
    new TokenHasher($_SERVER['INVITATIONS_KEY'], $_SERVER['INVITATIONS_PREVIOUS_KEY']),
    new LinkFormat(Url::fromString('https://club.example/join')),
    new NativeClock(),
    new InvitationPolicy(validity: 'P14D', maxPending: 50),
);
```

- **La clé** fait au moins 32 octets, lue dans le coffre des secrets. Elle condense les jetons des liens et les
  adresses ; les clés qui suivent la première ne font que retrouver ce qu'elles ont condensé avant, pour qu'une clé
  tourne sans casser les liens envoyés.
- **Le format de lien** nomme la page d'invitation ; le jeton s'ajoute comme son paramètre `token`, ou celui qui est
  donné.
- **L'horloge** donne chaque moment : une horloge figée dans les tests.
- **Le générateur aléatoire** tire les jetons et les identifiants ; le moteur sûr de PHP quand aucun n'est donné.

Le service ne garde aucun état entre deux appels : une seule instance sert chaque requête d'un worker.

## Les tables

Le magasin en base de données ajoute ses deux tables à un schéma ; une migration les crée :

```php
$schema = new DbalInvitationStore($connection)->configureSchema($schema);
```

Le [stockage](storage.md) les décrit.
