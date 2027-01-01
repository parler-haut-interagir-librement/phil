<!-- phil-dev source-sha256=af84efe2246432f9b8653147087ee3a8cb1e495639a395d53653d3c14be82df5 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/contact-sync` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.0-alpha.

### Ajouté

- `VCardReader::read()` prend le pays des numéros écrits sans leur indicatif, `read($vcard, 'CA')`. Un numéro absent du
  plan de ce pays est gardé tel quel, comme avant.

### Corrigé

- `VCardReader` lit le second nom de famille et la génération de la RFC 9554, que `VCard` de `phil/contact` écrit : un
  tel nom était refusé, et perdait ses parties au retour.
- Une fiche réécrite garde le groupe de ses lignes, `item1.EMAIL` : sans lui, le libellé qu'une personne a donné à un
  courriel ou à un téléphone, `item1.X-ABLabel`, ne nommait plus rien. `VCardReading::$groups` les porte : rangez-le
  avec `kept`. Une fiche déjà réécrite sans ses groupes ne se répare pas seule.
- Une étiquette d'entité faible, `W/"…"`, n'est plus envoyée dans `If-Match`, qu'elle ne peut jamais satisfaire :
  `save()` et `delete()` lancent `WeakEntityTag` avant toute requête, au lieu d'un conflit sans fin.
  `RemoteCard::hasStrongEtag()` reconnaît une telle fiche, qui se lit mais ne s'écrit pas.

## 0.1.4-alpha - 2026-12-29

### Corrigé

- La fiche d'un organisme, `KIND:org`, était lue comme celle d'une personne du même nom, et réécrite sur le serveur avec
  `KIND:individual`. `FN`, sinon `ORG`, est maintenant son `organization` ; un `ORG` différent de `FN`, et un `N`, sont
  gardés tels quels, avec une notice. Une fiche déjà importée comme une personne ne se répare pas d'elle-même :
  relisez-la du serveur.

## 0.1.3-alpha - 2026-12-26

### Sécurité

- Un tirage réunissait vingt pages de changements et chaque fiche qu'un serveur donnait en réponse, demandée ou non,
  sans borne sur le tout : un serveur hostile pouvait remplir la mémoire. `CardDavClient` gagne `maxCards`, 50 000 par
  défaut, et `maxBytes`, 64 Mio par défaut. Une page qui les dépasse est laissée au tirage suivant, `complete` valant
  false ; une première page ou des fiches qui les dépassent lèvent `CardDavError`. Un carnet dont les fiches contiennent
  davantage, de grandes photos par exemple, demande un `maxBytes` plus haut (audit P-48).
- Le type de document d'une réponse CardDAV écrit en UTF-16 ou en UTF-32 est refusé aussi : il échappait au contrôle,
  qui cherche `<!DOCTYPE` dans les octets, et une entité de 100 ko nommée 5 000 fois donnait 500 Mo de texte.

### Corrigé

- Un échec passager d'une seule fiche dans une réponse CardDAV (un `503` dans un `207`) était lu comme un retrait par
  `pull()`, et ignoré par `changes()`, avec le nouveau jeton dans les deux cas : l'application supprimait un contact qui
  existait encore, ou manquait son changement pour de bon. Un retrait est maintenant un `404` ou un `410` de la fiche.
  Pour tout autre échec, `pull()`, `changes()`, `cards()` et `save()`, quand il lit l'autre version d'un conflit, lèvent
  `CardDavError` avec le statut de la fiche, et le jeton d'avant reste bon. `pull()` lève aussi quand la réponse ne dit
  rien d'une fiche demandée. Un appel qui réussissait sur une telle réponse lève maintenant une exception déjà
  documentée.
- `changes()` lit un `410` comme un retrait, comme il lit un `404`, et chaque chemin d'une réponse qui en groupe
  plusieurs.
- Une fiche demandée en `%40` et rendue en `@` n'est plus à la fois lue et comptée comme retirée.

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
