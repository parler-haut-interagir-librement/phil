<!-- phil-dev source-sha256=a4c1112e81c8c1dcd6cef1630d6090b515a7a51604f7d0f21a6c9ac123dd455b -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/legal-notices` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.0-alpha.

Gardez une seule écriture par locale dans les textes d'une application, `fr_CA` ou `fr-CA` : une version, un libellé de
durée ou une catégorie de consentement qui a les deux est maintenant refusé.

### Ajouté

- Une version garde les valeurs de sa publication : `values`, dernier argument de `LegalDocumentVersion`, remplace celles
  d'aujourd'hui dans son texte. `LegalNotices::frozen()` donne une version où sont écrites les valeurs d'aujourd'hui,
  `unfrozen()` liste les versions remplacées ou retirées qui les montrent encore, `LegalDocumentVersion::withValues()`
  les change, et `DocumentHistory::isPast()` reconnaît une version remplacée ou retirée.
- La locale d'un texte montré : `bodyLocale()` et `summaryLocale()` d'une version, `bodyLocale()` de `LegalNotices`,
  `labelLocale()` et `descriptionLocale()` d'une catégorie de consentement, `Locales::pickLocale()`, et
  `Locales::covers()`, qui dit si un texte est dans la langue demandée.

### Corrigé

- Un texte donné deux fois pour une locale, en `fr-CA` et en `fr_CA`, est refusé avec la raison `duplicate_locale` ; le
  dernier remplaçait l'autre sans rien dire.
- Les valeurs mises dans un corps montré dans une autre langue que celle demandée sont dans la langue de ce corps : une
  politique anglaise sur une page française disait « 2 ans ».

## 0.2.2-alpha - 2026-12-29

### Corrigé

- Une locale écrite avec un trait d'union, comme `fr-CA`, était cherchée telle quelle : les durées sortaient en anglais,
  et les corps, les résumés, les libellés et les catégories de consentement dans la langue de repli. `Locales::find()` et
  `Locales::language()` lisent maintenant `-` comme `_`, comme le fait `Locales::check()`.

## 0.2.1-alpha - 2026-12-16

### Sécurité

- Exige `phil/email-address` 0.1.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.2.0-alpha - 2026-12-11

### Ajouté

- `BackupRotation` : la rotation des sauvegardes d'un site (les dernières sauvegardes, la plus récente de chacun des
  derniers jours, semaines et mois, prises chaque `interval`, `P1D`) et la plus longue durée de garde d'une sauvegarde,
  en durée ISO 8601 : chaque règle garde ses sauvegardes à au plus une période d'écart, la sienne ou l'intervalle quand
  les sauvegardes sont plus rares, et la règle la plus longue donne la durée, une borne supérieure. `retention()` donne
  la ligne de la politique de confidentialité : fixe, ou sans échéance fixée quand la rotation ne retire aucune
  sauvegarde. Voir [Sauvegardes](doc/fr/reference.md#sauvegardes).
- `ChainedRetentionDurations` : les durées de plusieurs `RetentionDurations`, source après source, deux durées du même
  identifiant refusées avec la raison `duplicate_retention`.

### Modifié

- L'alias de la branche `main` est `0.2.x-dev`, la version mineure qu'ouvrent ces changements, pour que les paquets
  qui exigent la 0.2 s'installent à côté de la branche principale.

## 0.1.1-alpha - 2026-12-08

### Sécurité

- Le `contact_email` d'un `SiteIdentity` est vérifié par `phil/email-address` au lieu du `FILTER_VALIDATE_EMAIL` de
  PHP, comme dans les autres paquets PHIL : une adresse dont le domaine est dans une autre écriture,
  `vie-privee@exemple.québec`, est acceptée ; une partie entre guillemets avant le @ et une adresse IP pour un domaine
  sont refusées. Exige `phil/email-address` 0.1.

## 0.1.0-alpha - 2026-11-12

### Ajouté

- `DocumentType` — les mentions légales et la politique de confidentialité — avec les champs de l'identité que chacun
  exige, et `Field`, les champs que donne un site : l'éditeur, la forme, l'adresse et l'immatriculation, le directeur de
  la publication, le contact, l'hébergeur et le responsable de la protection des renseignements personnels.
- `SiteIdentity` : les champs d'un site, rognés, vérifiés — une ligne sauf pour les adresses, 1 000 octets au plus, une
  adresse courriel pour le contact — et les champs qui manquent à un document.
- `LegalDocumentVersion` : une version avec son numéro, son corps dans chaque locale et son format, sa date d'entrée en
  vigueur, son `PublicationState` — brouillon, publiée, retirée — et sa date de publication, un résumé des
  changements ; publiée et retirée sous forme de nouvelles valeurs ; un corps trouvé pour une locale, sa langue, une
  solution de repli.
- `DocumentHistory` : les versions d'un document par numéro, celle en vigueur à un moment, la prochaine à entrer en
  vigueur, les versions que voit le public et une version publique par numéro.
- `RetentionDuration` et `RetentionKind` : une durée de conservation — fixe comme une durée ISO 8601, jusqu'à un
  événement, sans fin déterminée, pas encore déterminée — et ce qu'elle garde, dans chaque locale ; `DurationWords`,
  les durées en toutes lettres en anglais et en français.
- `ConsentCategory` : une catégorie de témoins, nécessaire ou non, son nom et sa description dans chaque locale, ses
  témoins.
- `Placeholders` : `${field}`, `${version}`, `${effective_date}`, `${retention.<id>}` et `${consent.<key>}` remplis dans
  le HTML d'un corps, échappés, et les marqueurs sans valeur ; `${…}` traverse chaque format de phil/markup, les formats
  wiki compris.
- `Placeholders::fill()` ne remplit une valeur que dans les nœuds de texte du HTML, lu par l'analyseur HTML5 de
  l'extension DOM : un marqueur dans une balise — un `href`, un `src` —, un commentaire, un modèle ou un `<script>` ou
  un `<style>` est laissé tel qu'écrit, pour qu'aucune valeur ne fasse un lien `javascript:` ; `misplaced()` les
  énumère et `LegalNotices::check()` signale chacun comme `misplaced_placeholder`.
- `PlainTextBody`, le moteur de rendu du format `text`.
- `LegalNotices` : l'historique et la version en vigueur d'un document, son corps rendu avec ses marqueurs, les durées
  de conservation et les catégories de consentement, les versions publiées dans un intervalle de temps, et `check()`,
  les `Problem` des documents publics.
- Les ports `DocumentSource`, `BodyRenderer`, `RetentionDurations` et `ConsentCategories` ; l'événement
  `DocumentPublished` ; `InvalidLegalNotice`.
- Les cibles de fuzz des marqueurs et des durées.
- La documentation dans `doc/`, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
