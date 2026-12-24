<!-- phil-dev source-sha256=bfbbdf3ab68260a3090bccf5d196eb1817d504c2db4e13a882dc6e7197f86617 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/contact-sync` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.3-alpha.

### Sécurité

- Un tirage réunissait vingt pages de changements et chaque fiche qu'un serveur donnait en réponse, demandée ou non, sans
  borne sur le tout : un serveur hostile pouvait remplir la mémoire. `CardDavClient` gagne `maxCards`, 50 000 par défaut,
  et `maxBytes`, 64 Mio par défaut. Une page qui les dépasse est laissée au tirage suivant, `complete` valant false ; une
  première page ou des fiches qui les dépassent lèvent `CardDavError`. Un carnet dont les fiches contiennent davantage, de
  grandes photos par exemple, demande un `maxBytes` plus haut (audit P-48).

## 0.1.2-alpha - 2026-12-18

### Modifié

- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

## 0.1.1-alpha - 2026-12-16

### Modifié

- Exige `phil/url` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.

### Sécurité

- Exige `phil/contact` 0.1.3-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.1.0-alpha - 2026-12-11

### Ajouté

- `CardDavClient`, un client CardDAV sur les contrats du client HTTP de Symfony : `changes()` lit ce qui a changé dans
  un carnet depuis un `SyncToken` (RFC 6578), réponses tronquées comprises ; `cards()` lit des fiches par leurs
  chemins, 50 à la fois ; `pull()` fait les deux, page après page jusqu'à `maxPages` ; `InvalidSyncToken` quand le
  serveur a oublié le jeton.
- Écrire et supprimer par étiquette d'entité : `save()` écrit par-dessus la version que l'application connaissait
  (`If-Match`) ou seulement une nouvelle fiche (`If-None-Match: *`), et donne `Saved`, son étiquette null quand le
  serveur a répondu sans étiquette, ou un `Conflict` avec les deux versions pour revue ; `delete()` donne `Deleted`,
  `AlreadyGone` ou `Conflict`.
- `AddressBook` et `Credentials` : adresses HTTPS seulement, aucune redirection, chaque chemin que donne le serveur
  gardé dans le carnet, secrets jamais montrés ; une nouvelle fiche nommée d'après son `UID`.
- `VCardReader` et `VCardReading` : vCard 3.0 et 4.0 lues en `ContactCard` de `phil/contact` — `FN`, `N`, `ORG`,
  `TITLE`, `EMAIL`, `TEL` — toute autre ligne gardée telle qu'écrite, les deux-points d'une valeur et un anniversaire
  sans année compris, des notices pour ce qui est lu sans être gardé, et `toVCard()` pour réécrire la fiche avec ses
  lignes gardées.
- Bornes : 16 Mio par réponse lue morceau par morceau, 10 et 60 secondes, 1 Mio et 5 000 lignes par vCard ; les
  réponses qui déclarent une DTD sont refusées avant d'être analysées.
- Les cibles de fuzz `contact-sync-vcard` et `contact-sync-answers`.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
