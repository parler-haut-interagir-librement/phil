<!-- phil-dev source-sha256=3ba0550cd927edaf9bd55a79c5afcf05f48c580b07926ad53f864197b53e4105 -->
# phil/invitations

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/invitations/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/invitations)

**Les membres invitent de nouvelles personnes, dans des limites : une invitation personnelle à une adresse courriel ou
un lien partagé à nombre d'usages, des quotas par personne qui invite, et des droits rendus à l'acceptation.**

phil/invitations permet aux membres d'une application — une organisation, un cours, un club, un groupe — de faire
entrer des personnes qui n'ont pas encore de compte. Une **invitation personnelle** va à une adresse courriel et
s'accepte une fois, par une personne dont l'adresse vérifiée est celle-là ; une **invitation partagée** est un lien que
plusieurs personnes acceptent, jusqu'à son nombre d'usages, depuis les domaines de courriel qu'il permet quand il n'en
permet que certains.

Le lien porte un jeton opaque de 256 bits de `phil/access-links` : le magasin en garde le HMAC-SHA-256, jamais le jeton,
et la même liste ordonnée de clés tourne sans casser les liens déjà envoyés. Une invitation personnelle garde le
condensé à clé de son adresse, jamais l'adresse : la bibliothèque ne garde aucune adresse courriel après l'appel qui
envoie l'invitation.

Ouvrir un lien ne change rien : l'aperçu d'un logiciel de courriel ne dépense aucun usage. Accepter inscrit la personne
une fois — accepter deux fois n'est pas une erreur, le second appel dit qu'il n'est pas nouveau — et rend les **droits**,
un rôle et des groupes, que l'application applique. Une invitation personnelle en attente peut être déclinée ; la
personne qui invite renvoie une invitation avec un lien neuf, qui tue l'ancien, ou la révoque.

Chaque invitation vit sous une `InvitationPolicy`, sûre par défaut : valide sept jours et quatre-vingt-dix au plus,
vingt en attente par personne qui invite, cinquante envoyées par personne et par jour, trois renvois, cinquante usages
pour un lien partagé.

C'est une bibliothèque PHP simple sur `phil/access-links`, `phil/url` et `psr/clock`. Les invitations vivent dans un
magasin : en mémoire pour les tests et les scripts, ou dans deux tables d'une connexion Doctrine DBAL, où chaque
changement est un seul `UPDATE` conditionnel, pour que deux personnes ne prennent jamais la dernière place d'un lien.
Elle n'envoie rien, ne garde aucun état entre deux appels et tourne dans un worker. La page d'invitation, son formulaire
et le courriel appartiennent à l'application ou à un bundle.

## État

| Partie | État |
|---|---|
| Invitations personnelles par condensé à clé de l'adresse, acceptées seulement avec la même adresse vérifiée | Implémenté et testé |
| Liens partagés à nombre d'usages et domaines de courriel permis, chaque personne comptée une fois | Implémenté et testé |
| Ouverture sans effet ; acceptation, refus, renvoi avec un lien neuf, révocation | Implémenté et testé |
| Quotas par personne qui invite : invitations en attente et invitations envoyées par fenêtre | Implémenté et testé |
| Adresses courriel lues strictement, domaines internationalisés en Punycode, cible de fuzz | Implémenté et testé |
| Magasin en mémoire ; magasin Doctrine DBAL et son schéma, testé sur SQLite | Implémenté et testé |
| Un bundle Symfony : services tirés de la configuration, page d'invitation et son formulaire | Non écrit |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, la construction du service. |
| [Invitations](doc/fr/invitations.md) | Inviter, partager, ouvrir, accepter, décliner, renvoyer, révoquer, la politique. |
| [Stockage](doc/fr/storage.md) | Les magasins, les tables, les écritures atomiques, la purge. |
| [Points d'extension](doc/fr/extension-points.md) | Les ports et arguments qu'une application choisit ou remplace. |
| [Tests](doc/fr/testing.md) | Les tests du paquet et sa cible de fuzz, et comment tester du code qui invite. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/invitations
```

```php
use Phil\AccessLinks\LinkFormat;
use Phil\AccessLinks\TokenHasher;
use Phil\Invitations\Acceptor;
use Phil\Invitations\Grant;
use Phil\Invitations\InMemoryInvitationStore;
use Phil\Invitations\Invitations;
use Phil\Url\Url;
use Symfony\Component\Clock\NativeClock;

$invitations = new Invitations(
    new InMemoryInvitationStore(),
    new TokenHasher($_SERVER['INVITATIONS_KEY']),
    new LinkFormat(Url::fromString('https://club.example/join')),
    new NativeClock(),
);

$issued = $invitations->invite('organization:42', 'member-1842', 'ada@example.org', new Grant('editor'));
$issued->url;   // https://club.example/join?token=… — mail it to ada@example.org

$accepted = $invitations->accept($token, new Acceptor('member-2077', verifiedAddress: 'ada@example.org'));
$accepted->grant();   // role "editor": the application applies it
```

## Prérequis

PHP 8.5 ou une version plus récente avec `ext-mbstring`, `phil/access-links`, `phil/url` et `psr/clock` ;
`doctrine/dbal` 4.6 ou plus récent pour le magasin en base de données.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
