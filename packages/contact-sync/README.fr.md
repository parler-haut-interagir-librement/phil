<!-- phil-dev source-sha256=e637731541a16e6479e278a377782b0335176603535a031e9efed4d25fe07f31 -->
# phil/contact-sync

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/contact-sync/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/contact-sync)

**Tenir les fiches de contact d'une application au diapason d'un carnet d'adresses sur un serveur CardDAV.**

phil/contact-sync est un client CardDAV (RFC 6352) pour les fiches de contact de `phil/contact`. Il lit un carnet
d'adresses sur le serveur de la personne — Nextcloud, iCloud, Fastmail, Radicale ou tout autre — et y écrit. Après la
première lecture, il ne demande que ce qui a changé depuis le jeton que le serveur a donné en dernier (RFC 6578) : un
carnet de milliers de fiches coûte un court rapport quand rien n'a bougé. Une fiche n'est écrite que par-dessus la
version que l'application connaissait, par son étiquette d'entité (`If-Match`) : si la fiche a changé sur le serveur
entre-temps, rien n'est écrit et les deux versions reviennent pour revue, jamais l'une perdue au profit de l'autre.

Il lit chaque vCard en `ContactCard` — le nom et ses parties, l'organisation, le titre, les adresses courriel et les
lignes téléphoniques — et garde toute autre ligne telle que le serveur l'a écrite, `UID`, un anniversaire sans année,
une photo ou une adresse, pour que réécrire la fiche ne perde rien de ce que la fiche ne reprend pas.

Il sert à une application qui offre à ses membres de garder leurs contacts là où ils sont déjà, plutôt que dans un
carnet de plus : un annuaire, un fichier de clients, une liste de membres. C'est une bibliothèque PHP, sur les contrats
du client HTTP de Symfony. C'est un client seulement : il ne sert pas CardDAV et ne découvre pas un carnet à partir de
l'adresse d'un compte ; l'application demande à la personne l'adresse du carnet.

La conception sépare le protocole des fiches. `CardDavClient` parle WebDAV et ne sait rien des vCards ; `VCardReader`
lit une vCard et ne sait rien du réseau. Le client ne garde aucun état : l'application range le jeton, et le chemin et
l'étiquette d'entité de chaque fiche, à côté de ses propres fiches.

## État

| Partie | État |
|---|---|
| `CardDavClient` : changements depuis un jeton, réponses tronquées, fiches lues par chemin | Implémenté et testé |
| `CardDavClient` : fiches écrites et supprimées par étiquette d'entité, conflits gardés pour revue | Implémenté et testé |
| `VCardReader`, `VCardReading` : vCard 3.0 et 4.0 lues en fiche, lignes non reprises gardées, fuzzées | Implémenté et testé |
| `AddressBook`, `Credentials` : HTTPS seulement, chemins gardés dans le carnet, secrets jamais montrés | Implémenté et testé |
| Trouver les carnets d'un compte (`.well-known/carddav`, RFC 6764) | Non prévu pour la 0.1 |
| JMAP for Contacts (RFC 9610), derrière les mêmes objets | Non prévu pour la 0.1 |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis et l'installation. |
| [Synchronisation](doc/fr/synchronization.md) | Tirer les changements depuis un jeton, les pages d'un grand carnet, un jeton expiré. |
| [Écrire et supprimer](doc/fr/writing.md) | Écrire une fiche par-dessus la version que l'application connaissait, en supprimer une, et les conflits. |
| [vCards](doc/fr/vcard.md) | Ce que `VCardReader` reprend, ce qu'il garde tel quel, et réécrire une fiche. |
| [Sécurité](doc/fr/security.md) | HTTPS, les chemins qu'un serveur peut donner, les identifiants, le XML et les limites. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du paquet et ses cibles de fuzz. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/contact-sync
```

```php
use Phil\ContactSync\AddressBook;
use Phil\ContactSync\CardDavClient;
use Phil\ContactSync\Credentials;
use Phil\ContactSync\VCardReader;
use Symfony\Component\HttpClient\HttpClient;

$book = new AddressBook('https://dav.example.com/addressbooks/ada/contacts/', Credentials::basic('ada', $appPassword));
$client = new CardDavClient(HttpClient::create());

$pull = $client->pull($book, $storedToken);   // null the first time: every card

foreach ($pull->cards as $remote) {
    $reading = VCardReader::read($remote->vcard);
    // Store $reading->card, $reading->kept, $reading->groups, $remote->href and $remote->etag.
}

// Remove the cards at $pull->removed, then store $pull->token for the next pull.
```

## Prérequis

PHP 8.5 ou une version plus récente avec `ext-dom`, `ext-libxml` et `ext-mbstring` ; `phil/contact` 0.1, `phil/phone`
et `phil/url` 0.1, et une implémentation de `symfony/http-client-contracts` 3, comme `symfony/http-client`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
