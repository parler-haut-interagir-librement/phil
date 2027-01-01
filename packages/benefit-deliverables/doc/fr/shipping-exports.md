<!-- phil-dev source-sha256=989a7d3de7be0158ffa4ed2657cfe2633800a2a59a543bae4f4cdfbf1309e6d8 -->
# Exports de livraison

`ShippingExports` écrit, pour un avantage qui expédie un objet, le fichier dont un livreur a besoin pour envoyer les
éléments encore à servir d'une période.

```php
$result = $exports->export($period, 'postcard', 'staff-7', $now);

$result->record->rows;            // how many rows the file holds
$result->record->withoutAddress;  // how many members were left out for want of an address
$result->record->incompleteAddresses;  // how many rows have an address that lacks a field, or a name
$result->token;                   // the token of the download link
```

## Ce que le fichier contient, et ne contient jamais

Un fichier CSV d'une ligne par élément à livrer, avec ces colonnes seulement :

| Colonne | Tirée de l'adresse |
|---|---|
| `name` | Les prénoms, noms additionnels et noms de famille ; l'organisation quand aucune personne n'est nommée |
| `address_line_1`, `address_line_2`, `address_line_3` | Les lignes de l'adresse |
| `city` | La localité |
| `region` | La province, l'État, la région |
| `postal_code` | Le code postal |
| `country` | Le code ISO 3166-1 alpha-2 du pays |
| `deliverable` | Le code de l'avantage |

**Jamais** l'adresse courriel du membre, son identifiant ou son palier, ni son numéro de téléphone : le fichier va à un
tiers, et ne contient que ce dont l'étiquette a besoin, rien de plus.

- **Formules neutralisées** : le fichier est écrit par `phil/spreadsheet`, qui garde comme du texte, derrière une
  apostrophe, une valeur qu'un tableur exécuterait comme une formule (`=`, `+`, `-`, `@`, une tabulation, un retour
  chariot).
- **Compatible avec Excel** : UTF-8 avec une marque d'ordre des octets, lignes terminées par CRLF.
- **Les éléments livrés sont écartés** : un export liste ce qui reste, de sorte qu'un export fait après l'expédition
  d'une partie de la période ne contient que le reste.
- **Un membre sans adresse est écarté** et compté dans `withoutAddress` ; rien d'autre n'est dit à son sujet.
- **Une adresse incomplète reste dans le fichier** et est comptée dans `incompleteAddresses` : il lui manque un champ que
  son pays demande, ou un nom, ou son code postal n'est pas de son pays. Affichez ce nombre, et vérifiez-le avant
  d'envoyer le fichier au transporteur.
- **Borné** : les membres sont lus par pages de 500, le fichier est écrit au fur et à mesure, et un export contient au
  plus 50 000 lignes par défaut (`$maxRows`).

Un avantage qui n'expédie rien, une mention ou une partie, n'a pas d'export : `ExportRefused::shipsNothing()`.

## D'où viennent les adresses

L'application implémente `Contract\DeliveryAddressProvider` : `addressesOf($members)` retourne l'`Phil\Address\Address`
de chaque membre qui en a une. Elle peut lire l'adresse de livraison d'un abonnement, le profil d'un membre ou un
formulaire ; le paquet n'en garde aucune.

Avec `phil/commerce-subscription-bundle` dans l'application, ce bundle répond au port à partir des adresses de livraison
de ses abonnements : il ne reste rien à écrire.

## Le journal

Chaque export est consigné par `Contract\ExportJournal` sous la forme d'un `ExportRecord` : son identifiant (un UUID
v7), la période et l'avantage, **qui l'a demandé et quand**, **combien de lignes**, combien de membres n'avaient pas
d'adresse, combien de lignes en ont une incomplète, jusqu'à quand son fichier est gardé, et quand le fichier a été
effacé. L'enregistrement survit à son fichier, comme la trace de ce qui est parti chez un livreur.

L'enregistrement est réservé avant l'écriture du fichier, sans ligne comptée, puis remplacé une fois le fichier écrit :
une implémentation du journal remplace un enregistrement du même identifiant. Un fichier dont l'export s'est arrêté en
chemin expire ainsi tout de même. Un export refusé pendant l'écriture de son fichier garde sa réservation, consignée de
nouveau avec son fichier noté effacé aussitôt.

`ExportRecord::$status` dit où en est un export ; un journal stocke sa valeur, `reserved`, `written` ou `refused` :

| Statut | Sens |
|---|---|
| `ExportStatus::Reserved` | Consigné avant l'écriture de son fichier ; resté ainsi, c'est un export dont le processus s'est arrêté en chemin |
| `ExportStatus::Written` | Son fichier écrit et ses lignes comptées ; le seul statut qu'un téléchargement accepte |
| `ExportStatus::Refused` | Arrêté pendant l'écriture de son fichier, un avantage qui n'expédie rien ou trop de lignes par exemple : aucune ligne comptée, aucun fichier laissé |

## Le lien signé et l'expiration

Le jeton d'`ExportResult` est `<id>.<expiry>.<signature>`, la signature étant un HMAC-SHA256 de l'identifiant et de
l'expiration, calculé avec une clé que `DownloadLinks` dérive de son secret par HKDF et l'étiquette
`phil_benefit_deliverables.download_link`, de sorte qu'aucun autre usage du secret ne donne les mêmes signatures.
L'application le met dans une route de téléchargement à elle, derrière l'autorisation de son équipe :

```php
$stream = $exports->download($token, $now);   // the file, open for reading
```

- Le lien et le fichier durent `$ttlSeconds`, une heure par défaut, de une minute à un jour.
- Un jeton d'une autre forme, une signature qui ne correspond pas, comparée en temps constant, une expiration passée, un
  export inconnu ou un fichier effacé donnent tous le même `ExportRefused::unavailable()`, de sorte qu'un lien essayé
  au hasard n'apprend rien.
- Le secret fait 32 octets ou plus, gardé avec les secrets de l'application ; le changer annule tous les liens.

## Retirer un fichier

Un membre corrige son adresse après un export : le fichier contient encore l'ancienne, jusqu'à son expiration. Faites un
nouvel export, puis retirez le premier :

```php
$exports->withdraw($record->id, $now);   // true: its file is erased, its link hands out nothing
```

`withdraw()` efface le fichier de cet export seulement et le note dans le journal ; l'enregistrement reste, comme les
autres exports. Elle retourne `false` quand il n'y a aucun fichier à retirer : un export inconnu, un export dont le
fichier est déjà effacé, un export en cours d'écriture ; retirez ce dernier une fois écrit.

Le journal ne nomme aucun membre et ne peut donc pas dire quels fichiers contiennent une adresse : montrez à l'équipe
les exports de la période encore disponibles, ou retirez-les tous quand une adresse change. Une copie déjà téléchargée,
ou déjà envoyée au livreur, est hors de portée : prévenez la personne qui l'a, et vérifiez si l'étiquette est partie.

## La purge

```php
$exports->purge($now);   // erases the files of the exports expired, up to 500
```

`purge()` efface le fichier de chaque export expiré et le note dans le journal. Dans la même limite, elle efface
ensuite par `ExportFileStore::eraseWrittenBefore()` tout fichier plus vieux qu'un
jour, que le journal le nomme ou non, avec ce qu'une écriture coupée a laissé : aucun fichier ne survit à son export,
même celui dont le processus s'est arrêté avant de l'enregistrer. Lancez-la depuis une tâche planifiée, toutes les
heures par exemple. Lancée de nouveau, elle ne trouve plus rien.

Ce jour est `$eraseFilesOlderThanSeconds`, de la vie d'un export, `$ttlSeconds`, à 30 jours : pas moins, sinon la purge
effacerait des fichiers encore dus à quelqu'un. Augmentez-le quand les serveurs qui partagent le répertoire ne
s'accordent pas sur l'heure, les dates des fichiers étant celles du disque :

```php
new ShippingExports($checklist, $addresses, $journal, $files, $links, eraseFilesOlderThanSeconds: 2 * 86_400);
```

## Où les fichiers attendent

`Contract\ExportFileStore` écrit, ouvre et efface les fichiers, et efface ceux écrits avant un moment.
`Export\LocalExportFileStore` les garde dans un répertoire du serveur sous la forme `<id>.csv`, lisibles par le
propriétaire seulement (`0600`), écrits dans un fichier temporaire, `<id>.` et des lettres et chiffres au hasard, puis
renommés, de sorte qu'un lecteur ne voit jamais la moitié d'un fichier et qu'un échec n'en laisse aucun. Gardez le
répertoire **hors de la racine Web** : un fichier est remis seulement par son lien signé. Une application dont les
serveurs ne partagent aucun disque implémente le port sur son propre stockage privé.
