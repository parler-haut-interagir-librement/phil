<!-- phil-dev source-sha256=1f827ea33749ea25a15bbef9d98b1b4aa0375cc62419d3f2e52b1f7bd153f841 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/content-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.7.0-alpha.

Deux tables changent, `phil_content_route` et `phil_content_single_root`, à migrer
avant que le nouveau code serve des requêtes ([doc/storage.md](doc/fr/storage.md#mise-à-niveau-depuis-06)).

### Ajouté

- `phil_content.sitemap`, `true` par défaut : à `false`, les contenus ne donnent plus leurs pages à
  `phil/sitemap-bundle`, pour une application dont le `UrlProvider` le fait.
- `preview.previous_secrets` : les liens d'aperçu signés sous un ancien secret s'ouvrent encore jusqu'à leur
  expiration ; les nouveaux liens sont signés avec `preview.secret` seulement. Après une fuite, n'y mettez pas le
  secret volé.

### Modifié

- Accepte `phil/ddd-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.5 et 0.6.
- `RouteUpdater`, `DoctrineRouteRepository` et `DoctrineSingleRootRepository` reçoivent un `ContentTenant` ; un test
  qui les construit passe `new SharedByAll()`.
- L'identifiant d'un document de recherche d'un genre propre à un locataire commence par une empreinte de ce
  locataire. Une application qui y lisait le contenu prend le filtre `reference`.
- Les dépendances de développement acceptent `phil/tenancy-bundle` 0.5, la version mineure qu'ouvre sa branche
  principale, en plus de la 0.4.
- Les dépendances de développement acceptent `phil/audit-bundle` 0.5, la version mineure qu'ouvre sa branche
  principale, en plus de la 0.4.

### Corrigé

- Une application qui a son propre bundle nommé `PhilMarkupBundle` compile de nouveau : le compilateur et le purificateur
  par défaut ne sont laissés de côté que si leurs services existent, et non plus quand un bundle porte le nom de celui de
  `phil/markup-bundle`.
- Un ancien slug trouvé dans une langue de repli ne redirige que vers son propre contenu : dans la langue demandée
  quand l'adresse y mène, sinon dans la langue de l'adresse. Il pouvait mener à un autre contenu, ou à une page
  introuvable.
- La redirection permanente d'un ancien slug est revérifiée (`Cache-Control: no-cache`) : un slug remis en place ne
  tourne plus en boucle dans un navigateur qui avait gardé la redirection.
- Une ligne dont la source du texte n'a que des espaces, écrite hors du bundle, se lit comme une ligne sans texte.
  Elle faisait échouer sa page, les listes et le plan du site.
- Un moment tapé dans l'heure qui se répète, quand on recule l'heure, est son premier passage, dans tous les fuseaux.
  À Paris ou à Londres, la publication partait une heure trop tard.
- Un contenu dont l'adresse canonique est sur un autre hôte sort du plan du site, et des adresses de ses traductions.
- Enregistrer la page de modification n'écrit que les champs changés. Une valeur commune aux langues n'est plus
  recopiée sur la langue, et une case que personne n'a réglée n'est plus écrite `false`.
- La date de publication et celle d'une copie de travail sont relues en UTC, quel que soit le fuseau de PHP. Une
  application qui corrigeait l'écart retire sa correction.

### Sécurité

- Les adresses et les contenus uniques d'un genre dont la racine est `#[TenantScoped]` appartiennent à leur locataire.
  Un locataire pouvait prendre l'adresse de la page d'un autre, qui répondait alors 404. Passez la migration, puis
  `phil:content:tenancy:assign`.
- Les documents d'un genre propre à un locataire nomment ce locataire, et une recherche ne montre que ceux du
  locataire actif. Refaites l'index avec `phil:search:reindex`.

## 0.6.0-alpha - 2026-12-29

Une nouvelle table, `phil_content_approved_draft`, à migrer avant que le nouveau code serve des requêtes
([doc/fr/storage.md](doc/fr/storage.md#mise-à-niveau-depuis-052)).

### Ajouté

- Avec `phil/privacy-bundle`, les enregistrements automatiques et les brouillons nommés d'un auteur sont dans l'export de
  ses données. L'effacement supprime les enregistrements automatiques et retire le nom de l'auteur des brouillons nommés,
  qui restent avec le contenu. Sans ce bundle, `Application\Editing\AuthorPrivacy` fait de même en PHP.

### Modifié

- Accepte `phil/ddd-bundle` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.
- « Publier », dans l'administration, enregistre et publie en une seule transaction : une publication refusée
  n'enregistre plus le brouillon ; l'écran garde toujours ce qui a été saisi.
- Les ports de persistance gagnent une méthode chacun : `ContentRootRepository::lock()` et
  `DimensionContentRepository::refresh()`. Une application qui les implémente l'ajoute.
- L'événement `VersionErased` a une valeur de plus, `copies`, avant `erasedBy` ; la piste de `phil/audit-bundle`
  l'inscrit.
- Le port `WorkingCopyRepository` gagne `findAllBy()` : une application qui l'implémente l'ajoute.
- `PublicationSchedule::schedule()` lève `ContentNotFound` pour la publication d'un contenu qui n'existe pas.
- Les dépendances de développement nomment `phil/highlight-bundle` et `phil/ujo-bundle`, que les essais emploient.

### Corrigé

- Un brouillon trop long, trop complexe ou d'un format inconnu reçoit un refus clair dans l'administration, et non une
  erreur 500.
- Avec `phil/markup-bundle`, les contenus se publient par son compilateur, avec les formats qu'il ajoute, quel que soit
  l'ordre des bundles. Sans lui, le texte publié passe par le `HtmlRenderer` de l'application : la coloration et la
  typographie s'appliquent.

### Sécurité

- Deux personnes qui modifient le même brouillon n'effacent plus en silence le travail l'une de l'autre. La seconde est
  refusée, garde ce qu'elle a saisi et voit ce que dit maintenant le brouillon ; un nom ou un numéro de téléphone retiré
  par la première ne revient plus. En PHP, `ContentManager::draftRevision()` donne la révision que prennent `edit()`,
  `editAndPublish()`, `publish()` et `removeDraft()`. Une application qui a remplacé le gabarit de modification y ajoute
  le champ caché `revision`.
- Une personne qui peut enregistrer un brouillon, sans pouvoir le publier, ne change plus ce qu'une publication planifiée
  met en ligne : la publication tient au brouillon avec lequel elle a été planifiée, et un brouillon modifié depuis reste
  un brouillon. L'écran de modification le dit, et planifier de nouveau approuve le brouillon tel qu'il est alors.
  **Planifiez de nouveau les publications prévues avant la mise à niveau** : elles n'ont pas de brouillon approuvé. Un
  `publish` planifié par le `Scheduler` lui-même met encore en ligne le plus récent brouillon.
- Effacer une version (`VersionErasure`) efface aussi chaque enregistrement automatique et chaque brouillon nommé du
  contenu, qui pouvait répéter ce qui devait partir. **Effacez de nouveau les versions effacées avant la mise à niveau** :
  l'appel retire maintenant les copies restées en place.

## 0.5.2-alpha - 2026-12-26

### Modifié

- Les dépendances de développement prennent `phil/search-bundle` 0.6, la version mineure qui sort avec lui, et aucune
  plus ancienne.
- Accepte `phil/ujo` 0.4, la version mineure qu'ouvre sa branche principale, ainsi que 0.3.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Sécurité

- Refuse `phil/audit-bundle` avant la 0.4.2-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.
- Exige `phil/markup` 0.6.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.
- Refuse `phil/tenancy-bundle` avant la 0.4.0-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.

## 0.5.1-alpha - 2026-12-22

### Modifié

- Les dépendances de développement prennent `phil/audit-bundle` 0.4, `phil/search-bundle` 0.5 et `phil/tenancy-bundle`
  0.3, les versions mineures publiées le 2026-12-18, et aucune plus ancienne.
- Les dépendances de développement prennent `phil/scheduled-transitions-bundle` 0.3, la version mineure qui sort avec
  lui, et aucune plus ancienne.
- Un test tient la liste des contenus à son nombre de requêtes, trois par élément au plus. Les dépendances de
  développement prennent `phil/dev-tools`, dont `QueryBudget` les compte.

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.

## 0.5.0-alpha - 2026-12-18

### Ajouté

- `VersionErasure::erase()` efface une ancienne version d'un contenu, pour répondre à une demande sous la Loi 25 ou le
  RGPD : ses lignes de brouillon sont retirées, si bien que ni l'historique de l'archive ni une comparaison ne les
  lisent encore. La dernière version et une version d'où une locale est en ligne sont refusées. L'événement
  `VersionErased` ne porte que des identifiants.
- `ContentArchive::compare()` : les champs normalisés qui diffèrent d'une publication à l'autre.
- Avec `phil/audit-bundle` dans le noyau, `AuditVersionErasures` inscrit chaque version effacée à la piste, sans ce qui
  a été effacé, dans le segment que nomme `audit_segment` (`content` par défaut).

### Modifié

- Exige `phil/ddd` 0.1 et `phil/ddd-bundle` 0.5 : les erreurs, identifiants et événements du domaine du bundle
  viennent de `Phil\Ddd\…` (`DomainError`, `InvalidValue`…) au lieu de `Phil\DddBundle\Domain\…`, sans alias. Une
  application qui les attrape sous leurs anciens noms change ses `use`.
- Accepte `phil/sitemap` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.1.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.6 et 0.2.

### Sécurité

- Droits par genre de contenu : `phil_content.permissions` donne les droits `view`, `create`, `save`, `delete`,
  `publish`, `history` et `others` de chaque genre à un rôle, `admin.role` par défaut, et `ContentVoter` les décide
  comme les attributs de `ContentPermission` sur une `ContentReference` ou une clé de ressource. Chaque écran et chaque
  action de l'administration demande son droit, et ne montre ni bouton ni lien qu'il refuserait ; sur un contenu qui
  n'est pas celui de l'utilisateur (`ContentOwners`, implémenté par l'application), `others` est demandé aussi.
  L'administration supprime aussi un contenu, derrière `delete`.
- L'administration montre l'historique d'un contenu dans une locale et compare deux de ses publications, pour chaque
  genre, aux seuls détenteurs de `history` : auparavant, une version remplacée ne se lisait que par l'archive publique
  de `phil_content.archives`, et une application qui montrait l'historique des éditeurs n'avait aucun droit à demander
  (la leçon de la CVE-2026-44197 de Wagtail, dont la vue de comparaison était ouverte à qui ne pouvait pas modifier).
- `BodyDataMapper` refuse par `InvalidContent` un corps qui dépasse un budget du compilateur (ses octets, les cellules
  de ses tableaux, les octets que développent ses variables), comme il refuse une source qui n'est pas valide.
  `InputTooLarge` et `InputTooComplex` passaient outre et faisaient échouer la requête par une erreur du serveur.
- Refuse `symfony/security-core` avant la 8.2.2 quand il est installé : le paquet s'en sert à l'exécution quand
  l'application l'a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions
  antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/security-core` `CVE-2026-149612`,
  `CVE-2026-151742` et `CVE-2026-149627`.
- Exige `phil/markup` 0.5.0-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus acceptées.
- Exige `phil/ujo` 0.3.0-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.4.4-alpha - 2026-12-16

### Sécurité

- Exige `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing` et `symfony/workflow` en 8.2.2 : les
  versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus
  acceptées. Les avis corrigés : `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé),
  `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et
  `CVE-2026-150267` ; `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`,
  `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/routing`
  `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621` ; `symfony/workflow` `CVE-2026-151742`.
- Exige `phil/ddd-bundle` 0.4.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/markup` 0.4.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.4.3-alpha - 2026-12-15

### Sécurité

- Refuse `easycorp/easyadmin-bundle` avant la 5.11.2 quand il est installé : la version de sécurité du 2026-12-15
  corrige les avis sur les versions jusqu'à la 5.11.1, dont des actions personnalisées et des formulaires imbriqués qui
  passent outre `setEntityPermission()` ou les voteurs `EA_ACCESS_ENTITY`, la recherche, les filtres et le tri qui
  lisent des champs restreints, et des fichiers téléversés enregistrés sous une extension exécutable ou HTML. Les 22
  avis du 2026-12-15, tous corrigés par la 5.11.2 : `GHSA-6f79-wg5c-74vr` et `GHSA-cvr9-v475-4f6g` (élevés) ;
  `GHSA-3cr4-466w-9j8g`, `GHSA-3mpj-pg6f-9x92`, `GHSA-56hr-3hgv-4vhj`, `GHSA-5gf3-4xf8-c4gv`, `GHSA-7cqh-6xmc-mc82`,
  `GHSA-7jxc-c45j-363w`, `GHSA-8g6j-953x-4wh6`, `GHSA-8p36-cxcp-xg24`, `GHSA-f535-mffv-3hgr`, `GHSA-gv25-jrv5-cqj3`,
  `GHSA-hrrm-67rx-mcwv`, `GHSA-hv2m-4qpv-pj6g`, `GHSA-qgg8-6wx2-m7vw`, `GHSA-rh3m-7xvp-gfxc`, `GHSA-w7f5-c3qg-37r8`,
  `GHSA-wp2c-2c4w-fhmv` et `GHSA-xhhj-2rrf-xx5c` (moyens) ; `GHSA-2jh6-r7qp-8fg4`, `GHSA-3rf5-v82h-xgqv` et
  `GHSA-84qg-g3px-fp77` (faibles).

### Modifié

- Accepte `phil/markup` 0.4, la version mineure qu'ouvre sa branche principale, ainsi que 0.3.2.
- Accepte `phil/ujo` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.2.
- Accepte `phil/url` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.6.
- Accepte `phil/ddd-bundle` 0.4, la version mineure qu'ouvre sa branche principale, ainsi que 0.3.

## 0.4.2-alpha - 2026-12-11

### Sécurité

- Refuse `easycorp/easyadmin-bundle` avant 5.11 quand il est installé, la 5.11 échappant la valeur formatée de
  `ColorField` dans son attribut `title` et bornant le numéro de page d'un index ; les avis corrigés en 5.10.1 et 5.10.2
  (GHSA-c5xv-2j99-45jj, GHSA-79rr-99xc-qph7, GHSA-h56q-w6ch-5948, GHSA-mfxg-4563-r7p4, GHSA-h72x-jh3r-wmqj) restent
  exclus.

## 0.4.1-alpha - 2026-12-08

### Sécurité

- Exige `phil/markup` 0.3.2-alpha, qui borne la taille des tableaux qu'il rend ; les versions antérieures ne sont plus
  acceptées.

### Modifié

- Exige `phil/url` 0.1.6-alpha, publiée à côté de cette version ; les versions antérieures ne sont plus acceptées.

## 0.4.0-alpha - 2026-12-01

### Modifié

- Exige `phil/ddd-bundle` 0.3, la version mineure publiée le 2026-12-01, et aucune plus ancienne.
- Les identifiants `DimensionContentId`, `RouteId` et `WorkingCopyId` utilisent l'`IdentifierType` concret de
  `phil/ddd-bundle`, enregistré sous le nom de leur classe : `DimensionContentIdType`, `RouteIdType` et
  `WorkingCopyIdType` disparaissent, avec les noms de type `phil_content_dimension_content_id`,
  `phil_content_route_id` et `phil_content_working_copy_id`. Le bundle étiquette ses identifiants et exécute la passe
  qui les enregistre, avec ou sans `PhilDddBundle`.
- Les colonnes des identifiants, des locales et des versions ne nomment aucun type : une propriété `Locale` ou
  `Version` est associée à `phil_content_locale` ou `phil_content_version` par le mappeur de champs typés partagé.
  L'étape, une énumération adossée que l'ORM associe en premier, garde `phil_content_stage`.
- Les flux de travail `phil_content` et `phil_content_publication` ne lèvent plus `workflow.announce`, qui interrogeait
  après chaque transition chaque garde des transitions permises, celles de l'application comprises, sans que personne
  n'écoute. `phil_content.workflow_announce: true` le lève de nouveau ; chaque autre événement de `symfony/workflow`
  est levé comme avant. `ContentWorkflow::create()` et `PublicationWorkflow::create()` reçoivent l'indicateur après le
  répartiteur, et `ContentWorkflow::eventsToDispatch()` donne l'argument des événements des deux.
- Les dépendances de développement acceptent `phil/search-bundle` 0.3, la version mineure de sa branche principale et
  aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.

### Sécurité

- Exige `phil/publishing` 0.1.1-alpha, qui n'accepte plus les versions vulnérables de ses propres dépendances ; les
  versions antérieures ne sont plus acceptées.
- Exige `phil/sitemap` 0.1.1-alpha, qui lit une adresse comme le fait un navigateur, pour qu'un nom d'utilisateur ne
  passe plus pour l'hôte ; les versions antérieures ne sont plus acceptées.
- Exige `phil/url` 0.1.2-alpha, qui lit un chemin comme un navigateur l'ouvre, pour que `..` et ses encodages ne
  passent plus un préfixe permis ; les versions antérieures ne sont plus acceptées.

## 0.3.2-alpha - 2026-11-26

### Modifié

- Accepte `phil/ddd-bundle` 0.2 aussi bien que 0.1 (`^0.1@dev || ^0.2@dev`), pour qu'il s'installe à côté des
  identifiants typés dans les contrôleurs et le Serializer.

## 0.3.1-alpha - 2026-11-25

### Modifié

- Exige la dernière version mineure de chaque dépendance (`doctrine/orm` 3.8, `doctrine/dbal` 4.6, `twig/twig` 3.31,
  `phil/markup` 0.3, …) et de chaque dépendance de développement (`doctrine/doctrine-bundle` 3.4,
  `easycorp/easyadmin-bundle` 5.10). Les identifiants des racines sont convertis par le fournisseur de types de la
  connexion, comme le demande DBAL 4.6, au lieu du `Type::getType()` statique. La contrainte unique que cherche
  l'écouteur est lue selon la forme d'index de `doctrine/orm` 3.8.
- Les dépendances de développement prennent `easycorp/easyadmin-bundle` 5.10.4 ou plus récent, la version qui corrige
  GHSA-f7rw-7wx5-3c54 : un lien vers une route, comme les liens de menu de ce bundle, passait ses `routeParams` au
  contrôleur de cette route comme arguments.

### Sécurité

- Exige `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable publiés le 2026-11-24.
- Les signatures des liens d'aperçu étaient le HMAC sous le secret lui-même, `%kernel.secret%` par défaut, avec lequel
  d'autres bundles calculaient leurs propres empreintes. `PreviewLinks` dérive sa clé par HKDF-SHA256 sous
  `phil_content.preview_link` (`PreviewLinks::USAGE`). Un lien d'aperçu envoyé avant la mise à jour cesse de
  fonctionner : envoyez-le de nouveau.
- Entre en conflit avec `easycorp/easyadmin-bundle` avant 5.10.4, la version qui corrige GHSA-f7rw-7wx5-3c54 : une
  application ne peut installer ce bundle à côté d'un EasyAdmin vulnérable, qui reste facultatif.

## 0.3.0-alpha - 2026-11-18

Les clés des routes, des racines uniques, des copies de travail et des lignes se comparent octet par octet sur
MySQL et MariaDB. Voir [Mise à niveau depuis 0.2](doc/fr/storage.md#mise-à-niveau-depuis-02).

### Ajouté

- `Infrastructure\Doctrine\BinaryKeysListener`, sur l'événement `loadClassMetadata` de l'ORM, ses `FIELDS`, les champs
  des entités du bundle, et ses `DIMENSION_FIELDS`, les champs de chaque sous-classe d'`AbstractDimensionContent`, qui
  se comparent octet par octet sur MySQL et MariaDB.

### Modifié

- `phil/markup` 0.3 est accepté à côté de 0.2.1.
- Sur MySQL et MariaDB, `resource_key`, `resource_id`, `slug` et `locale` de `phil_content_route`, `resource_key` et
  `resource_id` de `phil_content_single_root`, `resource_key`, `resource_id`, `locale` et `author` de
  `phil_content_working_copy`, et `locale`, `locale_key` et `stage` de la table de chaque classe de ligne prennent le
  jeu de caractères `utf8mb4` et la collation `utf8mb4_bin` dans le schéma que génère l'ORM, par
  `Infrastructure\Doctrine\BinaryKeysListener`. PostgreSQL et SQLite gardent leur valeur par défaut, qui compare déjà
  les octets.
- `phil/scheduled-transitions-bundle` 0.2 est accepté à côté de 0.1.

### Sécurité

- Sous la collation par défaut insensible à la casse de MySQL et MariaDB, les routes du contenu `news:Doc-A` étaient
  trouvées pour `news:doc-a`, libérer la racine unique d'un identifiant libérait le genre tenu sous une autre casse, et
  l'enregistrement automatique de l'auteur `Ann` était donné à `ann`.

## 0.2.0-alpha - 2026-11-17

Une nouvelle table, `phil_content_single_root`, à migrer, et des liens d'aperçu signés sur
leur locataire ou leur hôte, ce qui refuse les liens créés avant. Voir [Mise à niveau depuis la version 0.1](doc/fr/storage.md#mise-à-niveau-depuis-la-version-01)
et les [liens d'aperçu](doc/fr/sitemap-feeds-previews.md#mise-à-niveau-depuis-la-version-01).

### Ajouté

- `SingleRoot`, l'entité de `phil_content_single_root`, dont la clé primaire sur la clé de ressource refuse une
  seconde racine d'un genre unique ; le port `Domain\Contract\SingleRootRepository` et son adaptateur
  `DoctrineSingleRootRepository` ; `InvalidContent::singleKindTaken()`.
- `Application\Exception\WriteConflict`, levée par `ContentTransaction::flush()` quand une clé unique qu'elle écrit a
  été prise entre-temps par une autre transaction, et `SlugTaken::meanwhile()`.
- `PreviewLinks::VERSION`, la version écrite avant chaque signature.

### Modifié

- `ContentManager::create()` enregistre la racine d'un genre unique dans la transaction qui la crée, et
  `ContentManager::delete()` libère le genre avec sa racine ; `ContentManager` reçoit le `SingleRootRepository` comme
  dernier argument, facultatif.
- Un lien d'aperçu est aussi signé sur sa portée — le locataire actif de `phil/tenancy-bundle` quand il y en a un, son
  hôte sinon — et sa signature commence par `v2.` : un lien ouvert chez un autre locataire ou sur un autre hôte est un
  `404`, tout comme les liens créés par 0.1. `PreviewLinks` reçoit le `TenantContext` comme dernier argument,
  facultatif, et `PreviewLinks::verify()` l'hôte sur lequel le lien a été ouvert comme dernier argument.
  `phil/tenancy-bundle` est suggéré.
- `ContentPublisher` vide la route d'une publication à part de ses lignes.
- `phil/markup` 0.2.1 et `phil/ujo` 0.1.2 sont exigés : le gras et l'italique écrits en Markdown et dans les wikis
  atteignent le HTML publié comme `<strong>` et `<em>`, et les éléments d'une liste de contrôle comme des cases à
  cocher désactivées dans leurs libellés.

### Corrigé

- Deux créations d'un même genre unique en même temps ne créent plus toutes deux une racine : la seconde est refusée
  avec `InvalidContent`, comme une création qui trouve la racine déjà là.
- Deux publications qui prennent un même slug dans une même locale en même temps finissent en `SlugTaken` pour la
  seconde, au lieu d'une exception de la base de données ; l'administration la montre comme elle montre un slug trouvé
  déjà pris.
- Un lien d'aperçu rejoué sur l'hôte d'un autre locataire, avec un secret partagé, ne montre plus le brouillon de ce
  locataire pour le contenu du même nom.

## 0.1.1-alpha - 2026-11-14

### Corrigé

- Publier un corps HTML garde `<strong>` et `<em>` dans son UJO et dans le HTML compilé à partir de lui, à part de
  `<b>` et de `<i>`, au lieu de les changer en `<b>` et `<i>` ; publier de nouveau cet UJO ou ce HTML donne le même
  document. Apporté par `phil/ujo` et `phil/markup`.

### Modifié

- Exige `phil/ujo` `^0.1.1` et `phil/markup` `^0.2`, les versions qui gardent `<strong>` et `<em>`.

## 0.1.0-alpha - 2026-11-12

### Ajouté

- Les dimensions : une racine de contenu et ses lignes par locale, étape et version, la ligne partagée, les chaînes de
  repli et l'agrégation ; la locale, la version et les chaînes sont celles de `phil/locale-dimensions`, et
  `DimensionLocales` lève leurs refus comme `InvalidDimension`.
- Les capacités : gabarit, flux de travail, SEO, extrait, lien, slug et corps purifié, chacune avec son mappeur de
  données (aucun pour le flux de travail), son fusionneur, son normaliseur et son association. Un lien vers un autre
  site et une URL canonique sont des `Phil\Url\Url`, de `phil/url`, normalisées ; un slug est un `Phil\Slug\Slug`, de
  `phil/slug` ; une valeur soumise qui n'est ni l'un ni l'autre est une `InvalidContent`.
- Le balisage du corps est celui de `phil/markup` : le nom d'un format, une valeur de `MarkupFormat` — `markdown`,
  `html`, `bbcode`, `mediawiki`, `dokuwiki`, `creole`, `text` et `ujo` — ou un format qu'apporte un module, les ports
  `MarkupCompiler` et `HtmlPurifier` (qui purifie à `Level::All`), et leurs adaptateurs `DefaultCompiler` et
  `SanitizerPurifier`. Un brouillon garde le format dans lequel écrit son auteur ; un format que le compilateur ne
  connaît pas, et une source UJO qui n'est pas un document valide, sont refusés avec `InvalidContent`.
- Une interface PHP pour les migrations (`ContentManager`), la suppression d'une racine.
- Les versions : le gel à la publication, la bifurcation vers la version suivante, la dernière version.
- La publication brouillon → en ligne sur `symfony/workflow`, le flux de travail `phil_content_publication` :
  `Publication`, un contenu dans une locale ; `PublicationWorkflow` ; `PublicationMarkingStore`, qui lit la place de
  la ligne brouillon et publie ou retire par `ContentManager` ; le service `phil_content.publication_workflow`, ajouté
  à `workflow.registry` par `PublicationWorkflowPass` quand le conteneur l'a. La date de publication vient de la
  `ClockInterface` obligatoire, le service `clock` du conteneur. Testé sur des ports en mémoire avec plusieurs
  locales, et dans un noyau sur SQLite, MySQL 8 et PostgreSQL.
- Le cycle de vie du corps : publier enregistre sur la ligne en ligne le corps du brouillon converti en UJO — l'UJO
  comme source, le format `ujo`, le HTML compilé à partir de lui et purifié —, par le port
  `Application\Publication\BodyConverter` et son adaptateur `UjoBodyConverter` (les lecteurs de `phil/markup` à
  `Level::Forum`, l'encodeur de `phil/ujo`). Ce que la conversion ne garde pas, par le port
  `Application\Contract\ConversionLosses` et ses valeurs `ConversionLoss`, qu'implémente `UjoBodyConverter` pour un
  format de `phil/markup` ou le nom d'un format qu'apporte un module, refuse la publication avec
  `Application\Exception\PublicationLosesContent`, qui liste les pertes, jusqu'à ce que l'éditeur les accepte :
  `ContentManager::publish(..., acceptLosses: true)`, `phil:content:publish --accept-losses` ou un oui à sa question
  dans un terminal, le contexte `accept_losses` du flux de travail `phil_content_publication`, ou la case de
  l'administration. Le `time` de l'UJO est le moment de la
  publication, en millisecondes, venant de l'horloge. Le HTML brut est publié comme texte, un bloc `raw` d'UJO compris,
  à moins que `raw_html_role` nomme un rôle de confiance (désactivé par défaut), vérifié par le vérificateur
  d'autorisation de Symfony (`RawHtmlRole`, avec le facultatif `symfony/security-core`, derrière le port
  `Application\Contract\RawHtmlPermission`) **sur l'auteur de chaque révision, jamais sur celui qui publie** : le corps
  enregistre si l'éditeur qui a écrit sa source avait le rôle (`Body::$rawHtml`, la colonne `body_raw_html`,
  `bodyRawHtml` dans la forme normalisée), un enregistrement qui laisse la source et le format inchangés garde cet
  auteur, et une copie de travail garde le rôle de l'éditeur qui l'a enregistrée, quel que soit celui qui l'applique
  (`Editing\AuthorRawHtml`, câblé par `Infrastructure\Markup\RawHtmlAuthorPass`, la colonne `raw_html` de
  `phil_content_working_copy`). Le HTML brut d'un auteur qui avait le rôle est publié comme blocs `raw`, gardés comme
  le permet le profil `raw` de `phil/ujo`, par n'importe quel éditeur, et le brouillon, que montre son aperçu, le rend
  de la même façon (`BodyDataMapper` le compile pour `Level::All`) ; le HTML brut de tout autre auteur est publié comme
  texte, même par quelqu'un qui publie avec le rôle. La conversion s'exécute avant que la
  publication change quoi que ce soit ; les colonnes sont inchangées. Retirer un brouillon remet les lignes brouillon
  gelées de la version publiée, localisées et partagée, si bien que le texte de l'auteur revient dans son propre
  format ; une ligne gelée qui n'existe plus est remplacée par sa jumelle en ligne.
- Les événements de `phil/publishing` : `ContentManager` lève `PagePublished` après une publication, et `PageRetired`
  après le retrait d'une locale ou pour chaque locale en ligne d'une racine supprimée, par
  `Application\Publication\PageEvents` — l'URL canonique SEO ou sinon l'URL absolue de la route courante, l'étiquette
  BCP 47 de la locale, « indexable » à moins de `noindex`, la référence du contenu comme identifiant du propriétaire —,
  lus de la ligne en ligne et envoyés une fois la transaction terminée ; le port
  `Application\Contract\CanonicalAddresses` et son adaptateur `ContentCanonicalAddresses` sur le routeur, `localhost`
  accepté dans le mode débogage du noyau seulement.
- La publication planifiée : le port `Application\Contract\PublicationSchedule` (`schedule`, `cancel`, `pending`) et
  `ScheduledPublication` ; avec `phil/scheduled-transitions-bundle`, son adaptateur
  `ScheduledTransitionsPublicationSchedule` sur le `Scheduler` de ce bundle, `PublicationReferences` (`news:42@fr`) et
  `PublicationSubjects`, le résolveur par lequel son gestionnaire de flux de travail trouve les publications.
- L'archive datée des genres sous `phil_content.archives` — une page « en ce moment » — : `ContentArchive`
  (`history()`, `read()`) et `ArchivedVersion`, lues des lignes brouillon gelées ; `ArchiveController`, qui sert une
  version avec le gabarit du contenu ; la fonction Twig `content_archive`.
- Les genres uniques, `phil_content.singles` et `SingleKinds` : une seconde racine refusée,
  `ContentManager::single()` et la fonction Twig `content_single`.
- Les copies de travail : `Domain\Draft\WorkingCopy` (table `phil_content_working_copy`, type DBAL
  `phil_content_working_copy_id`), l'enregistrement automatique privé de chaque auteur et les brouillons nommés d'un
  contenu, 256 Kio de JSON au plus ; le port `Domain\Contract\WorkingCopyRepository` et son adaptateur
  `DoctrineWorkingCopyRepository` ; `Application\Editing\WorkingCopies`, qui les applique par
  `ContentManager::edit()` ; `ContentManager::delete()` les retire.
- L'administration (`phil_content.admin`) : `ContentAdminController` — la liste des contenus par genre, la création,
  la page d'édition qui enregistre, publie, retire, abandonne, planifie, garde et applique des brouillons nommés et
  restaure l'enregistrement automatique de l'auteur, chaque formulaire avec son jeton CSRF —, ses routes dans
  `config/routes_admin.php`, ses gabarits et ses libellés dans le domaine `phil_content` en anglais et en français ;
  `ContentAdmin::menuItems()` pour un tableau de bord EasyAdmin ; le contrôleur Stimulus
  `phil--content-bundle--autosave`.
- Le flux de recherche de `phil/search-bundle` : `ContentDocumentProvider`, un document par ligne localisée en ligne
  — le titre, le passage UJO de la langue de la ligne comme `body` et les autres comme `body_<language>`, les filtres
  `kind`, `locale` et `reference` —, `noindex` omis ; la clé `phil_content.search_index`, `content` par défaut
  (`PhilContentBundle::SEARCH_INDEX`), lue sans charger le fournisseur quand le bundle de recherche n'est pas installé.
- `ContentManager::servedLocale()` et `exists()`.
- `PublishedContents` et `PublishedContent` : ce que publie une locale, le plus récent d'abord, lu une page à la fois
  en quelques requêtes quel que soit leur nombre (`find(PublishedRowQuery)`, `chunks()`, `latest(..., $withSlug)`), et
  le brouillon d'un contenu.
- Le port `PublishedRowRepository`, avec `PublishedRowQuery` (des filtres sur les champs et les identifiants de la
  racine, les lignes ayant un slug, le décalage et la limite), `PublishedOrder` (`Root`, `LatestPublished`, `Slug`) et
  `PublishedRow` ; son adaptateur Doctrine `DoctrinePublishedRowRepository`, deux requêtes par page ;
  `RootIdentifiers`, partagé avec `DoctrineContentRootRepository` ; `ContentAggregator::mergeRows()`, qui fusionne
  des lignes déjà chargées ; `DimensionContentRepository::findVersions()`, les lignes d'une locale dans une étape, la
  plus récente d'abord.
- Le stockage Doctrine : classes de base, écouteur d'association, types DBAL, dépôts et transaction, testés sur
  SQLite, MySQL 8 et PostgreSQL.
- La table des routes, l'historique des slugs et les redirections 301, le résolveur, testés sur SQLite, MySQL 8 et
  PostgreSQL ; `RouteRepository::findCurrentAmong()`, les routes courantes de nombreux contenus d'un genre en une
  recherche.
- Le contrôleur et le rendu Twig (gabarit par clé, contenu, balises SEO, URL), testés dans un noyau ;
  `ContentUrlGenerator::generateAll()`, les URL de nombreux contenus en une recherche de routes.
- `ContentSchema` et la fonction Twig `content_schema` : un contenu normalisé comme `WebPage` schema.org, `Article` ou
  le type que demande un gabarit.
- Le plan du site par `phil/sitemap-bundle` : `ContentUrlProvider`, un `Phil\Sitemap\UrlProvider` étiqueté
  `phil_sitemap.url_provider` après le `RouteUrlProvider` du plan du site, donne les contenus publiés, une section par
  genre, chaque locale parcourue par morceaux ; un genre dont la clé finit par un trait de soulignement et des
  chiffres, comme `news_2026`, est la section `news-2026`.
- `FeedController` (le flux Atom d'un genre, ses `feed_limit` entrées ayant un slug lues en une page),
  `PreviewLinks`, `PreviewController` et `phil:content:preview-link` (des liens signés vers un brouillon) ; leurs
  routes dans `config/routes.php` ; les clés `preview` et `feed_limit` ; `ResourceRoutes::resourceKeys()`.
- Les commandes de console : création, édition, publication, retrait, liste, testées dans un noyau.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
