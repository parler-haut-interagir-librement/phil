<!-- phil-dev source-sha256=b54ab797a50f533e08d7b935575a50c1fc3803875806ab06ce58c49ef416a8db -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/forms-autosave-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.6.0-alpha.

**À faire à la mise à niveau** : compilez de nouveau les ressources avec le déploiement. Un stockage de votre cru
implémente deux méthodes de plus, et avec `phil/privacy-bundle` le propriétaire d'un brouillon change. Voir les
[notes de mise à niveau](UPGRADE.fr.md).

### Ajouté

- Les brouillons gardés sur le serveur sont dans la réponse d'accès et l'effacement de `phil/privacy-bundle`, sous le
  module `forms_autosave`. Voir
  [Demandes d'accès et d'effacement](doc/fr/server-store.md#demandes-daccès-et-deffacement).
- `previous_secrets` garde les secrets que `secret` a remplacés : les brouillons gardés sous eux, dans le navigateur et
  sur le serveur, sont encore trouvés, puis gardés sous le nouveau. `secret` vaut `kernel.secret` par défaut. Voir
  [Changer le secret](doc/fr/configuration.md#changer-le-secret).
- `PUT` accepte un `save` facultatif, un nom que le navigateur donne à un enregistrement, et `GET` le rend avec le
  brouillon.
- Nouveaux libellés, en anglais et en français : `failed`, `failedUnkept`, `refused`, `lastSaved`, `otherVersion`,
  `tooLargeServer` et `retry`.

### Modifié

- Accepte `phil/api-contract-bundle` 0.4, la version mineure qu'ouvre sa branche principale, ainsi que 0.3.10.
- **Rupture.** `DraftStore` a deux méthodes de plus, `ofOwner()` et `deleteOwner()`.
- Un brouillon dans le navigateur tient son échéance, `expiresAt`, écrite à l'enregistrement : augmenter `ttl` ne ramène
  plus un brouillon expiré dont le formulaire n'avait pas été rouvert. Un `ttl` réduit s'applique toujours aussitôt.
- **Rupture.** Avec le stockage serveur, `phil/privacy-bundle` installé et sans `server.owner`, un brouillon appartient à
  la personne courante de ce bundle plutôt qu'à l'identifiant d'utilisateur de Symfony Security : les deux doivent
  s'accorder pour qu'une demande le trouve.
- `phil/privacy-bundle` est accepté à partir de la 0.6.4 quand il est installé.
- Le champ de `phil/block-editor-bundle` n'est plus marqué `data-phil-autosave="on"` : `data-phil-autosave-remount`
  suffit à le conserver, sauf s'il est exclu.
- La documentation dit d'exclure les cases de consentement des brouillons. Voir
  [Les champs conservés](doc/fr/forms.md#les-champs-conservés).

### Corrigé

- Un champ d'un groupe à `autosave: false` reste hors des brouillons, éditeur de blocs compris, même quand le gabarit
  affiche les champs du groupe un à un.
- Un vieil onglet ne remplace plus un brouillon recommencé après l'abandon, l'envoi ou l'échéance de celui qu'il
  connaissait : la première révision d'un brouillon est un nombre au hasard, et non 1.
- Un formulaire envoyé pendant l'enregistrement d'un brouillon supprime aussi ce brouillon, même si la réponse n'était
  pas encore arrivée.
- Un brouillon que le serveur n'a pas gardé est annoncé, avec l'heure du dernier gardé et un bouton pour réessayer ; il
  est renvoyé au retour du réseau.
- Après un conflit, un brouillon du serveur illisible, disparu ou venu d'une autre version du formulaire est annoncé ou
  remplacé. Après un changement du formulaire, les brouillons n'étaient plus gardés sur le serveur, sans avertissement.
- Un enregistrement dont la réponse s'est perdue n'est plus annoncé comme le brouillon plus récent d'un autre appareil.
- Un brouillon trop gros pour le serveur seulement est annoncé comme gardé sur cet appareil, une fois qu'il l'est.
- Un formulaire devenu trop gros ne dit plus que le brouillon d'avant est toujours là quand ce brouillon a expiré.
- L'événement `restored` ne nomme que les champs remis en place, plus ceux qui sont maintenant exclus des brouillons.

## 0.5.1-alpha - 2026-12-29

### Corrigé

- Avec le stockage serveur, ce qui est tapé pendant la lecture du brouillon du serveur n'est plus remplacé par lui :
  l'avis d'un brouillon plus récent s'affiche, et l'utilisateur choisit.
- Un brouillon n'est annoncé comme abandonné qu'une fois supprimé par le navigateur et par le serveur. Sinon, le nouveau
  libellé `discardFailed` le dit, en anglais et en français, et l'avis reste pour essayer de nouveau. Un enregistrement
  en route est d'abord attendu, pour qu'il ne ramène pas le brouillon, et les valeurs remises en place ne sont plus
  enregistrées comme un nouveau brouillon.
- Un formulaire valide auquel répond une erreur, `4xx` ou `5xx`, garde son brouillon, dans le navigateur et sur le
  serveur. Voir [Soumissions](doc/fr/forms.md#soumissions).
- Un formulaire envoyé ne supprime que la révision du brouillon du serveur partie avec lui : un brouillon enregistré
  depuis par un autre onglet ou un autre appareil reste. Le contrôleur nomme cette révision dans le témoin
  `phil_forms_autosave_sent_<key>`, pour une minute ; les fichiers compilés avant cette version ne le font pas, et le
  brouillon du serveur reste alors jusqu'à son abandon ou son échéance.
- « Brouillon gardé. » n'est plus annoncé quand la saisie a changé pendant l'envoi du brouillon.
- Après une soumission invalide, le brouillon parti avec le formulaire n'est plus signalé comme plus récent et venu
  d'un autre appareil.

## 0.5.0-alpha - 2026-12-26

### Modifié

- **Rupture.** Les erreurs des points de terminaison sont des problèmes de la RFC 9457, `application/problem+json`,
  avec un `type` stable (`urn:phil:problem:draft:conflict`…) et un texte fixe, au lieu de `{"error": …}` avec le
  message de l'exception. Les statuts sont les mêmes, et un `409` contient toujours `revision` ; le contrôleur de la
  page ne lit rien d'autre.
- Exige `phil/api-contract` 0.2 et `phil/api-contract-bundle` 0.3. La classe des réponses fonctionne sans enregistrer
  le bundle.
- Accepte `phil/safe-http` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.1.
- Exige `phil/api-contract-bundle` 0.3.10-alpha ; les versions antérieures ne sont plus acceptées.

### Corrigé

- Un formulaire devenu trop long pour être gardé n'efface plus le brouillon conservé auparavant dans le navigateur : il
  reste, et l'état le dit par le nouveau libellé `tooLargeKept`, en anglais et en français. Voir
  [L'état](doc/fr/javascript.md#létat).

## 0.4.2-alpha - 2026-12-22

### Retiré

- La suggestion de `phil/ux-kit-shadcn`, abandonné : la recette `AutosaveStatus` vient de `phil/ux-kit-bundle` seul.

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.4.1-alpha - 2026-12-18

### Modifié

- Le paquet s'appelle désormais `phil/forms-autosave-bundle`, comme le disent sa classe `PhilFormsAutosaveBundle`
  et son type `symfony-bundle` : son espace de noms est `Phil\FormsAutosaveBundle\`, ses ressources
  `@phil/forms-autosave-bundle` et son contrôleur Stimulus `phil--forms-autosave-bundle--autosave`.
  `phil/forms-autosave` ne sort plus ; il n'y a pas d'alias.
- Les suggestions nomment `phil/ux-kit-bundle`, le nouveau nom de `phil/ux-kit`.
- Exige `phil/safe-http` 0.5, la version mineure publiée le 2026-12-15, et aucune plus ancienne.

### Sécurité

- Refuse `symfony/routing` et `symfony/security-core` avant la 8.2.2 quand ils sont installés : le paquet s'en sert à
  l'exécution quand l'application les a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les
  versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` et `CVE-2026-149621` ; `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` et
  `CVE-2026-149627`.
- Exige `symfony/form`, `symfony/http-foundation` et `symfony/http-kernel` en 8.2.2 : les versions de sécurité de
  Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/form` `CVE-2026-151734` et `CVE-2026-149616` ; `symfony/http-foundation` `CVE-2026-149603` (élevé),
  `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`,
  `CVE-2026-151222` et `CVE-2026-150267` ; `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`,
  `CVE-2026-149623`, `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743`.
- Exige `phil/safe-http` 0.5.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.4.0-alpha - 2026-12-11

### Modifié

- Un brouillon scellé nomme son algorithme : `KeyManagementSealer` écrit un octet de format, `3`, et un octet
  d'algorithme, `1` pour le chiffrement d'enveloppe du composant KeyManagement, devant l'enveloppe, tous deux
  authentifiés avec le contenu devant son contexte (DM-1, agilité cryptographique). Les brouillons scellés avant,
  l'enveloppe seule, s'ouvrent toujours ; ceux scellés maintenant ne s'ouvrent pas avec une version antérieure, qui
  les supprime à la lecture.
- Accepte `phil/safe-http` 0.4, la version mineure qu'ouvre sa branche principale, en plus de la 0.3.

## 0.3.2-alpha - 2026-12-08

### Sécurité

- `DraftController::save()` lit le corps d'un `PUT` avec `RequestBody::read()` de phil/safe-http, jusqu'à deux fois
  `server.max_bytes` : un corps plus long reçoit la réponse `413` avant qu'un octet soit lu quand son `Content-Length`
  l'indique, sinon dès qu'un octet au-delà du plafond est lu. Le corps entier était d'abord lu en mémoire, quelle que
  soit sa longueur, et seulement ensuite comparé à la borne. Exige `phil/safe-http` 0.3.0-alpha.

## 0.3.1-alpha - 2026-11-25

### Modifié

- Exige la dernière version mineure de chaque dépendance (`symfony/service-contracts` 3.8,
  `symfony/translation-contracts` 3.8) et de chaque dépendance de développement (`doctrine/orm` 3.8,
  `doctrine/dbal` 4.6, `doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31, …).
- Les dépendances de développement exigent `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable
  publiés le 2026-11-24.

### Sécurité

- Les noms des brouillons et de leurs propriétaires étaient le HMAC sous le secret lui-même, `%kernel.secret%` par
  défaut, la même empreinte que d'autres bundles gardaient pour le même utilisateur. `DraftKeys` dérive sa clé par
  HKDF-SHA256 sous `phil_forms_autosave.draft_key` (`DraftKeys::USAGE`). Un brouillon enregistré avant la mise à jour
  n'est plus trouvé : il est enregistré de nouveau au prochain changement.

## 0.3.0-alpha - 2026-11-20

La clé d'un brouillon gardé sur le serveur se compare octet par octet sur MySQL et MariaDB. Voir
[Mise à niveau depuis 0.2](doc/fr/server-store.md#mise-à-niveau-depuis-02).

### Ajouté

- `Infrastructure\Doctrine\BinaryKeysListener`, sur l'événement `loadClassMetadata` de l'ORM et enregistré avec le
  stockage Doctrine, et ses `FIELDS` : les champs qui se comparent octet par octet sur MySQL et MariaDB.

### Modifié

- Sur MySQL et MariaDB, `owner` et `draft_key` de `phil_form_draft` prennent le jeu de caractères `utf8mb4` et la
  collation `utf8mb4_bin` dans le schéma que génère l'ORM, par `Infrastructure\Doctrine\BinaryKeysListener`.
  PostgreSQL et SQLite gardent leur valeur par défaut, qui compare déjà les octets. La migration, qu'écrit
  `doctrine:migrations:diff` :

  ```sql
  -- MySQL and MariaDB
  ALTER TABLE phil_form_draft
      MODIFY owner VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
      MODIFY draft_key VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL;
  -- PostgreSQL and SQLite: nothing to run.
  ```

  Appliquez-la avec `doctrine:migrations:migrate`, ou exécutez l'instruction à la main sur MySQL et MariaDB ; voir le
  [guide de mise à niveau](doc/fr/server-store.md#mise-à-niveau-depuis-02).

### Corrigé

- Sous la collation par défaut insensible à la casse de MySQL et MariaDB, le brouillon `AbcdefghijklmnoP` était lu,
  remplacé et supprimé pour `abcdefghijklmnop`, et un premier enregistrement de l'un échouait avec `409` tant que
  l'autre existait.

## 0.2.0-alpha - 2026-11-14

### Modifié

- `DraftStore::remove(Draft $read)` : un brouillon n'est supprimé que tant que le brouillon stocké est encore celui qui
  a été lu, avec la même révision et la même expiration ; `DoctrineDraftStore` supprime par
  `DELETE … WHERE revision = ? AND expires_at = ?`, `InMemoryDraftStore` compare les mêmes. Un stockage de
  l'application l'implémente.

### Corrigé

- Deux enregistrements sur le même brouillon expiré ne suppriment plus le brouillon l'un de l'autre : le second est un
  `RevisionConflict`, avec la réponse `409`, au lieu de retirer la révision que le premier a enregistrée.
- Un brouillon lu alors qu'il ne s'ouvre plus n'est plus supprimé quand une autre révision a été enregistrée entre-temps.

## 0.1.0-alpha - 2026-11-12

### Ajouté

- `DraftKey` : le nom opaque d'un brouillon, de 16 à 64 caractères sûrs pour une URL ; `DraftContent` : la version de
  la structure d'un formulaire et les valeurs de ses champs par nom, bornées, lues et écrites en JSON ; `InvalidDraft`,
  et `AutosaveException` pour chaque exception du bundle.
- `Draft` : un brouillon gardé sur le serveur sous l'empreinte à clé de son propriétaire et sa clé, versionné par une
  révision pour qu'un enregistrement ne remplace que la révision lue, son contenu scellé, gardé jusqu'à son expiration,
  associé pour Doctrine à la table `phil_form_draft`.
- `DraftKeys` : les clés des brouillons et les empreintes de leurs propriétaires, dérivées avec un secret de
  l'application.
- `Drafts` : lire, enregistrer par révision, abandonner et purger les brouillons d'un utilisateur ; un brouillon expiré
  compte pour aucun, celui qui ne s'ouvre plus est supprimé ; `DraftCopy`, `RevisionConflict` et `DraftTooLarge`.
- Les ports `DraftStore`, `DraftOwner` et `DraftSealer` ; `DoctrineDraftStore`, par de simples requêtes et par
  comparaison et échange ; `InMemoryDraftStore`, pour les tests ; `TokenDraftOwner`, l'utilisateur de Symfony
  Security ; `KeyManagementSealer`, par le chiffrement d'enveloppe du composant KeyManagement de Symfony sous
  `server.key`, par le client que nomme `server.kms` (`symfony/key-management` suggéré) ; `PlainSealer`, quand le
  chiffrement est désactivé.
- `AutosaveTypeExtension` : l'option `autosave` de chaque formulaire — sur un formulaire racine, le contrôleur, la clé
  dérivée du formulaire, de son sujet et de son utilisateur, la version de structure tirée de `FormStructure`, les
  réglages et les libellés d'`AutosaveLabels` sur sa balise, et avec le stockage serveur l'URL du brouillon et son
  témoin CSRF ; sur un champ, `false` l'exclut et `true` l'inclut ; le champ de `phil/block-editor-bundle` inclus, son
  éditeur monté de nouveau à la restauration.
- `SubmittedDraft` et `DoneCookie` : un formulaire soumis gardé dans la requête et, s'il est encore valide quand la
  réponse part, son brouillon supprimé sur le serveur et sa clé placée dans le témoin `phil_forms_autosave_done` pour
  le navigateur.
- `DraftController`, `DraftRequest` et `Routes` : les points de terminaison des brouillons du serveur, `GET`, `PUT` et
  `DELETE` sur un chemin par clé, chacun derrière l'en-tête du contrôleur et le jeton CSRF sans état de Symfony,
  jamais mis en cache.
- `PurgeCommand` : `phil:forms-autosave:purge`, les brouillons expirés du serveur supprimés.
- `PhilFormsAutosaveBundle`, configuré sous `phil_forms_autosave` : `secret`, `ttl`, `debounce`, `max_bytes`, et
  `server` avec `enabled`, `store`, `connection`, `encrypt`, `key`, `kms`, `max_bytes` et `owner` ; la table des
  brouillons associée quand le stockage serveur est activé, le jeton CSRF listé parmi les jetons sans état, le
  contrôleur et sa feuille de style donnés à AssetMapper ; `ServerStorePass`, qui complète le propriétaire et le
  scelleur et dit ce qui manque au stockage serveur.
- Le contrôleur Stimulus `autosave` : les brouillons enregistrés dans le stockage local dès que la saisie s'arrête et
  quand le formulaire est envoyé ou la page quittée, restaurés avec un avis qui permet de les abandonner, gardés tels
  que soumis après une soumission invalide, oubliés quand le serveur dit que le formulaire a été envoyé ; avec le
  stockage serveur, enregistrés par révision et un brouillon plus récent signalé par un avis qui permet de l'utiliser
  ou de garder celui-ci ; une région active polie ; ses modules `fields`, `storage`, `debounce`, `csrf`, `server` et
  `ui`.
- `templates/status.html.twig`, la feuille de style `forms-autosave.css`, et les traductions des libellés en anglais et
  en français, domaine `phil_forms_autosave`.
- Une cible de fuzz sur le lecteur des brouillons stockés.
