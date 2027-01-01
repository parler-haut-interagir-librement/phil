<!-- phil-dev source-sha256=bb7d20809b03abe1b94914ad09e152d4da0a5aab5393bbca60cd8c5f6be5bf40 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/wiki-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.6.0-alpha.

**À la mise à niveau** : chaque appel de `Pages::edit()` change. Voir [De 0.5 à 0.6](UPGRADE.fr.md#de-05-à-06).

### Modifié

- **Rupture** : `Pages::edit()` exige `baseFingerprint`, juste après `baseRevision` et avant `summary`. Sans elle, une
  modification s'enregistrait par-dessus un enregistrement automatique qui avait modifié la même révision depuis sa
  lecture.
- Les dépendances de développement acceptent `phil/audit-bundle` 0.5, la version mineure qu'ouvre sa branche
  principale, en plus de la 0.4.

### Corrigé

- Avec un dépôt à vous, `TitleLinker::apply()` lève `PageConflict` quand la page est enregistrée automatiquement pendant
  que ses titres sont liés, au lieu d'enregistrer par-dessus le texte plus récent. `DoctrineWikiRepository` le refusait
  déjà.

## 0.5.0-alpha - 2026-12-29

**À la mise à niveau** : sur MySQL et MariaDB, exécutez la migration que le prochain `doctrine:migrations:diff` écrit,
qui amène les clés à `utf8mb4_bin` et garde chaque ligne. Voir [Mise à niveau depuis
0.4](doc/fr/installation.md#mise-à-niveau-depuis-04). Sur PostgreSQL, il n'y a rien à exécuter.

### Ajouté

- `Revision::fingerprint()`, et l'argument `baseFingerprint` de `Pages::edit()` : le contenu sur lequel une modification
  a été faite.
- `PageLockInterface`, que votre propre magasin implémente pour que deux enregistrements d'une page s'attendent.
  `DoctrineWikiRepository` le fait.

### Modifié

- Demande `doctrine/dbal` 4.6 ou plus récent, que `doctrine/orm` installait déjà.
- Les dépendances de développement prennent `phil/edit-lock-bundle` 0.4, la version mineure publiée avec lui, et aucune
  plus ancienne.

### Sécurité

- Sur MySQL et MariaDB, effacer `Ann` n'efface plus `ann` de ses révisions, et le wiki `Club` n'ouvre ni ne liste plus
  les pages de `club` ; une page se classe à la fois sous `Été` et `Ete`, ce qui était refusé comme un doublon : ces
  colonnes ne fixaient aucune collation, si bien qu'elles ignoraient la casse et les accents. `BinaryKeysListener` leur
  donne `utf8mb4_bin`.
- Un effacement ne prend jamais les révisions d'un membre dont l'identifiant ne diffère que par des espaces finales, que
  `utf8mb4_bin` ignore.

### Corrigé

- Une modification n'écrase plus un enregistrement automatique fait depuis que son auteur a ouvert la page. Un
  enregistrement automatique modifie la dernière révision sous le même numéro : le numéro seul ne le disait pas.
  **Envoyez l'empreinte avec le formulaire** et donnez-la à `Pages::edit()` : un appel qui ne nomme que le numéro
  fonctionne encore, et ne voit toujours pas une modification faite avant lui.
- Deux enregistrements simultanés d'une page n'en perdent plus un : la page est verrouillée et relue avant d'être
  écrite. Une modification ou une restauration arrivée en second lève `PageConflict` ; un enregistrement automatique
  applique son changement au contenu plus récent.
- Les pages n'ont plus de style écrit dans leur code, qu'une politique de sécurité du contenu stricte refusait : leur
  apparence vient de `public/wiki.css`, que `assets:install` publie.
- Les pages suivent le thème sombre de la personne, et une longue adresse se coupe au lieu d'élargir une page de 320
  pixels.
- Un nouveau bloc enregistré en tête d'un bloc dépliant ou d'une colonne y est écrit, au lieu d'échouer.

## 0.4.2-alpha - 2026-12-26

### Modifié

- Accepte `phil/ujo` 0.4, la version mineure qu'ouvre sa branche principale, ainsi que 0.3.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Sécurité

- Refuse `phil/audit-bundle` avant la 0.4.2-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.

## 0.4.1-alpha - 2026-12-22

### Modifié

- Les dépendances de développement prennent `phil/audit-bundle` 0.4, la version mineure publiée le 2026-12-18, et aucune
  plus ancienne.

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.4.0-alpha - 2026-12-18

### Ajouté

- `Pages::eraseRevision()` efface une ancienne révision d'une page, pour répondre à une demande sous la Loi 25 ou le
  RGPD : son contenu, son titre et son résumé sont vidés, et `Revisions::revision()`, `compare()`, `compareHtml()` et
  `Pages::restore()` lèvent `RevisionErased` pour elle. L'historique garde son numéro, son auteur et ses dates, et le
  gabarit n'en montre pas plus. La politique décide par la nouvelle `WikiAction::EraseRevision` ; la dernière
  révision est refusée. L'événement `PageRevisionErased` ne porte que des identifiants.
- `phil_wiki.audit` : `AuditRevisionErasures` inscrit chaque révision effacée à la piste de `phil/audit-bundle`, sans
  ce qui a été effacé.
- `phil_wiki.privacy` : `WikiPrivacy`, le module `wiki` des demandes d'effacement de `phil/privacy-bundle`, donne les
  révisions du membre au membre de remplacement.

### Modifié

- La table des révisions gagne la colonne `erased_at`, nullable : une application l'ajoute par une migration.
- Une politique de l'application répond à la nouvelle action `WikiAction::EraseRevision` : celle dont le `match` n'a
  pas de branche par défaut l'ajoute.
- Les dépendances de développement prennent `phil/edit-lock-bundle` 0.3, la version mineure publiée le 2026-12-16, et
  aucune plus ancienne.

### Sécurité

- Exige `phil/ujo` 0.3.0-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.3.0-alpha - 2026-12-16

### Ajouté

- `Pages::nestedBlocks()` : les identifiants des blocs imbriqués dans un bloc de la dernière révision d'une page, à
  toute profondeur.

### Modifié

- `WikiRepositoryInterface::wanted()` prend les identifiants des pages dont il compte les liens, après le wiki, et
  l'interface gagne `wantedSources()`, les pages qui lient un titre demandé, et `bySlug()`, les pages dans l'ordre des
  slugs. Un dépôt de l'application implémente les deux et le nouvel argument.
- `WikiBlockStore` implémente `BlockStore::descendants()` par `Pages::nestedBlocks()`, et la confie au magasin suivant
  pour toute autre ressource ; il demande `phil/edit-lock-bundle` 0.3.
- Exige `phil/text-diff` 0.3 et `phil/ujo` 0.2, les versions mineures publiées le 2026-12-15, et aucune plus ancienne.

### Sécurité

- Un renommage ne peut plus prendre un titre gardé de la création. `Pages::rename()` ne demandait à la politique que
  `Move` sur la page, si bien qu'un membre qui pouvait la déplacer la renommait vers un titre que `phil/page-protection`
  gardait de la création, qu'il ne pouvait pas créer. Un renommage qui change le slug demande maintenant aussi `Create`
  sur le nouveau titre, et est refusé par `ActionNotAllowed` quand la protection ou la politique l'arrête.
- Les pages demandées ne livrent plus les titres écrits dans des pages que le lecteur ne peut pas ouvrir.
  `WikiPages::wanted()` comptait les liens de toutes les pages du wiki, si bien qu'un titre lié seulement depuis une page
  privée était montré à tout lecteur. Il ne compte plus que les liens des pages que le lecteur peut ouvrir, des mille
  premières par identifiant.
- `TitleLinker` ne propose ni ne lie plus les titres des pages que le membre ne peut pas ouvrir. `propose()` cherchait
  dans le texte les titres de toutes les pages du wiki, si bien que ses propositions livraient le titre et le slug d'une
  page privée, et `apply()` les écrivait dans le contenu. Les deux ne cherchent plus que les titres des pages que le
  lecteur, ou le membre qui applique, peut lire.
- Un rédacteur qui détient le bail d'une bascule ou de colonnes ne peut plus remplacer ni retirer avec elle un bloc
  qu'un autre rédacteur détient à l'intérieur. `WikiBlockStore` indique désormais à `phil/edit-lock-bundle` les blocs
  qu'une page conserve dans un bloc, qui refuse l'enregistrement ou le retrait tant qu'un autre détenteur détient l'un
  d'eux.
- Exige `symfony/routing` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les
  versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` et `CVE-2026-149621`.

## 0.2.0-alpha - 2026-12-11

### Ajouté

- `page_protection` : les protections de `phil/page-protection` devant la politique de l'application, par
  `ProtectedWikiPolicy` — modifier, déplacer et supprimer une page passent chacun la protection de leur geste sur son
  identifiant, en créer une la protection de son titre, de `ProtectedWikiPolicy::titleSubject()` —, et
  `WikiViewersInterface`, avec `MemberViewers` par défaut, pour les membres que jugent les protections.
- Les gabarits Twig `@PhilWiki/page.html.twig`, `history.html.twig` et `compare.html.twig`, avec leur propre mise en page
  et leurs messages anglais et français dans le domaine `phil_wiki` : une page avec son fil d'Ariane, sa protection — la
  décision du lecteur quand `phil/page-protection` la protège —, ses catégories, ses enfants et les pages qui y mènent ;
  l'historique avec un lien vers les changements de chaque révision ; une comparaison. Les formulaires de l'application
  vont dans `page_actions` et `revision_actions`.

### Modifié

- La politique est consultée pour `Create` avec la page sur le point d'être créée, pas encore enregistrée, au lieu de
  null, pour qu'elle juge son titre.

## 0.1.0-alpha - 2026-12-08

### Ajouté

- Des pages dans des wikis que l'application nomme, avec titres, slugs translittérés par symfony/string (un titre écrit
  en ASCII seul reçoit le même slug en quelques appels de chaînes, sans lui), et leur contenu en documents UJO
  (Universal JSON Output) vérifiés par `phil/ujo`, d'au plus 1 Mio.
- Des révisions complètes : chaque enregistrement garde la page entière, son auteur, son titre et un résumé ; une
  modification nomme la révision sur laquelle elle a été faite et est refusée quand une plus récente est venue
  entre-temps.
- Des enregistrements automatiques qui modifient la dernière révision de l'auteur dans une fenêtre, pour les éditeurs
  collaboratifs.
- L'historique d'une page, les comparaisons de deux révisions par `phil/text-diff`, en changements ou en HTML, et la
  restauration d'une révision comme une nouvelle.
- Des renommages qui laissent l'ancien slug rediriger vers la page.
- Un arbre libre : pages avant ou après leurs frères, déplacées avec leur sous-arbre, enfants confiés au parent quand
  une page est supprimée, une profondeur maximale et des noms de niveaux facultatifs.
- Des pages protégées, et des catégories trouvées quelle que soit leur casse.
- Des liens `[[Titre]]`, `[[Titre|libellé]]` et `[[Titre#ancre]]`, indexés à chaque enregistrement : rétroliens, pages
  voulues, orphelines, et suggestions pour un titre mal tapé.
- `TitleLinker` : les titres des autres pages proposés et liés sur demande, hors des intertitres, du code et des liens.
- `WikiLinkRenderer` : les liens d'un HTML rendu changés en ancres, les pages manquantes marquées `is-wanted`.
- Des listes qui ne portent que les pages que la politique laisse lire au lecteur ; `WikiPolicyInterface` et
  `OpenWikiPolicy`.
- Des événements PSR-14 aux identifiants seulement : `PageCreated`, `PageRevised`, `PageMoved`, `PageProtected`,
  `PageDeleted`.
- Les révisions d'un compte effacé données à un membre de remplacement.
- `DoctrineWikiRepository`, mappé par attributs, et `InMemoryWikiRepository`.
- `WikiBlockStore` : le magasin de blocs de `phil/edit-lock-bundle`, quand il est installé.
- La configuration `phil_wiki`, la documentation dans `doc/`, une cible de fuzzing et un banc d'essai.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
- Instants gardés en UTC : chaque colonne de date est associée au type `datetime_utc_immutable` et les requêtes qui
  comparent des instants passent le même type, quel que soit le fuseau du processus PHP.
