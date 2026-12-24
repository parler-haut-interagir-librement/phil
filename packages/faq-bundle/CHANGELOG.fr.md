<!-- phil-dev source-sha256=f1c5a3804652d30e4d859992d0be0f84cd0340a8bc62796000669ea6951720c2 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/faq-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.6-alpha.

### Modifié

- Les sections et leurs questions sont marquées `data-slot="accordion"`, `accordion-item`, `accordion-trigger` et
  `accordion-content`, sans les classes `isAccordion…`, que `phil/ux-css` 0.9 n'a plus. Il leur faut `phil/ux-css` 0.8 ou
  plus : avec une version antérieure, elles perdent leur allure. Les classes BEM restent.

### Sécurité

- Exige `phil/markup` 0.6.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.2.5-alpha - 2026-12-22

### Modifié

- Le noyau de test dessine avec le kit UX de sa propre copie de travail : il lisait d'abord celui du dépôt principal, si
  bien que les tests lancés dans un worktree prouvaient une autre version du kit.
- La liste de l'administration lit les questions de toutes les sections en une requête : elle en faisait une par
  section. `FaqRepository::questions()` les lit pour l'affichage seulement : un changement fait à l'une d'elles n'est
  pas enregistré.
- Un test tient la liste de l'administration à son nombre de requêtes, afin qu'aucune requête ne s'ajoute pour chaque
  ligne. Les dépendances de développement prennent `phil/dev-tools`, dont `QueryBudget` les compte.

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.

## 0.2.4-alpha - 2026-12-18

### Modifié

- Les dépendances de développement prennent `phil/ux-kit-bundle`, le nouveau nom de `phil/ux-kit`, que les suggestions
  nomment aussi.

### Sécurité

- Exige `symfony/ux-twig-component` en 3.9.1 : la version de sécurité de Symfony UX du 2026-12-16 l'associe au
  `symfony/ux-live-component` corrigé, qui l'exige, et les versions antérieures ne sont plus acceptées.
  `symfony/ux-twig-component` n'a pas d'avis propre ; les avis de `symfony/ux-live-component` qu'il accompagne :
  `CVE-2026-152708`, `CVE-2026-152709`, `CVE-2026-152722`, `CVE-2026-152727`, `CVE-2026-152733`, `CVE-2026-152734` et
  `CVE-2026-153407`.
- Refuse `symfony/security-core` avant la 8.2.2 quand il est installé : le paquet s'en sert à l'exécution quand
  l'application l'a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions
  antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/security-core` `CVE-2026-149612`,
  `CVE-2026-151742` et `CVE-2026-149627`.
- Exige `phil/markup` 0.5.0-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus acceptées.
- Exige `phil/structured-data` 0.2.0-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.2.3-alpha - 2026-12-16

### Sécurité

- Exige `symfony/http-foundation`, `symfony/http-kernel` et `symfony/routing` en 8.2.2 : les versions de sécurité de
  Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ;
  `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` et `CVE-2026-149621`.
- Exige `phil/markup` 0.4.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.2.2-alpha - 2026-12-15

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

## 0.2.1-alpha - 2026-12-11

### Sécurité

- Exige Symfony UX 3.9 (`symfony/stimulus-bundle`, `symfony/ux-twig-component`), pour son durcissement des requêtes
  auxquelles les composants répondent ; les versions antérieures ne sont plus acceptées.
- Refuse `easycorp/easyadmin-bundle` avant 5.11 quand il est installé, la 5.11 échappant la valeur formatée de
  `ColorField` dans son attribut `title` et bornant le numéro de page d'un index ; les avis corrigés en 5.10.1 et 5.10.2
  (GHSA-c5xv-2j99-45jj, GHSA-79rr-99xc-qph7, GHSA-h56q-w6ch-5948, GHSA-mfxg-4563-r7p4, GHSA-h72x-jh3r-wmqj) restent
  exclus.

## 0.2.0-alpha - 2026-12-08

### Sécurité

- Exige `phil/markup` 0.3.2-alpha, qui borne la taille des tableaux qu'il rend ; les versions antérieures ne sont plus
  acceptées.

### Modifié

- La page de configuration dit ce que fait une panne entre les deux écritures d'un vote : le jeton reste dépensé et le
  vote est perdu, un double vote reste impossible. Un test joue cette panne.
- Les routes de l'administration prennent leurs identifiants avec `Requirement::UUID` de symfony/routing au lieu de leur
  propre expression : une section ou une question n'est plus routée que sous un UUID de version 1 ou 3 à 8 avec sa
  variante RFC 9562, en minuscules, comme le tire `Uuid::v7()` ; toute autre valeur de la même forme, l'UUID nul compris,
  est un 404 du routeur plutôt que du contrôleur.

## 0.1.2-alpha - 2026-12-01

### Sécurité

- Exige `phil/structured-data` 0.1.1-alpha, qui lit une propriété d'adresse comme le fait un navigateur, de sorte qu'un
  nom d'utilisateur ne passe plus pour l'hôte ; les versions antérieures ne sont plus acceptées.

## 0.1.1-alpha - 2026-11-25

### Modifié

- Les prérequis de développement prennent `easycorp/easyadmin-bundle` 5.10.4 ou plus récent, la version qui corrige
  GHSA-f7rw-7wx5-3c54 : un lien vers une route, comme les liens de menu de ce bundle, passait ses `routeParams` au
  contrôleur de cette route comme arguments.

### Sécurité

- Les jetons de vote étaient signés par le HMAC sous `%kernel.secret%` lui-même, avec lequel d'autres bundles
  calculaient leurs propres empreintes. `VoteTokens` dérive sa clé par HKDF-SHA256 sous `phil_faq.vote_token`
  (`VoteTokens::USAGE`). Une page servie avant la mise à jour ne vote plus : elle est servie de nouveau avec un nouveau
  jeton.
- Entre en conflit avec `easycorp/easyadmin-bundle` sous 5.10.4, la version qui corrige GHSA-f7rw-7wx5-3c54 : une
  application ne peut pas installer ce bundle à côté d'un EasyAdmin vulnérable, qui reste facultatif.

## 0.1.0-alpha - 2026-11-24

### Ajouté

- `Domain\Model\Section` et `SectionTranslation` : une section, sa clé — son ancre — conservée quand son titre change,
  sa place et son titre par langue ; `Question` et `QuestionTranslation` : une question, son ancre faite une seule fois
  et conservée, sa place dans sa section, ses totaux de réponses utiles et non utiles, et par langue sa formulation, sa
  réponse telle qu'écrite et en HTML purifié, sa publication et le moment de son changement, en UTC ;
  `UnansweredSearch`, un total par langue et par recherche normalisée avec son jour le plus récent ; `SpentVoteToken`,
  l'empreinte d'un jeton utilisé pour une question. Les tables sont préfixées `phil_faq_`.
- `Domain\ValueObject\Locale` — `fr-CA` lu comme `fr_CA`, sa langue comme repli, son étiquette BCP 47 — et
  `VoteCount` ; les ports `FaqRepository`, `UnansweredSearchRepository` et `SpentVoteTokenRepository` ; `InvalidFaq`,
  et `FaqException` pour tout ce que le bundle lance.
- `Application\FaqEditor` : sections et questions ajoutées, titrées, écrites dans chaque langue, publiées, placées
  avant une autre ou à la fin, retirées ; clés et ancres faites à partir du premier titre ou de la première formulation
  et numérotées quand elles sont prises ; réponses en Markdown, en HTML ou en texte lues par `phil/markup` et purifiées
  à son niveau `forum`.
- `Application\FaqPages` : la page d'une langue, chaque question dans sa locale ou sa langue, publiées seulement, les
  sections sans question laissées de côté, au plus `max_questions` ; la recherche limitée aux questions qui contiennent
  chaque mot, sans égard aux accents ni à la casse, par `QueryNormalizer`, avec les vues `FaqPage`, `SectionView` et
  `QuestionView`.
- `Application\HelpfulVotes` et `VoteTokens` : un jeton de vote par page, 16 octets aléatoires et une expiration signés
  par HMAC-SHA-256 sous le secret de l'application, qui vote une fois par question ; les votes freinés par question par
  le port `Throttle` ; `AlreadyVoted`, `VoteRefused`, `TooManyRequests`, `UnknownQuestion` et `UnknownSection`.
- `Application\UnansweredSearches` : une recherche qui ne trouve rien comptée, normalisée, par langue et par jour en
  UTC, à partir de trois caractères, freinée par langue.
- `Application\FaqStructuredData` : le JSON-LD `FAQPage` des questions affichées, dans la langue de la page, par
  `phil/structured-data` ; `FaqMarkdown` : les mêmes questions en Markdown pour un fichier `llms.txt`.
- `Application\FaqTransfer` : chaque section et chaque question en données simples, et retour, appariées par clé et par
  ancre, la forme vérifiée d'abord et les changements faits en une seule transaction.
- `Infrastructure\Doctrine\DoctrineFaqRepository`, `DbalUnansweredSearches` et `DbalSpentVoteTokens` : le stockage dans
  l'ORM de Doctrine, un vote compté par un seul `UPDATE`, un total commencé ou augmenté quoi qu'il arrive au même moment,
  un jeton dépensé une seule fois par sa clé primaire, les jetons expirés oubliés.
- `Infrastructure\Twig\Components\FaqComponent`, le composant Twig `PhilFaq` : le formulaire de recherche, les
  sections, chaque question un élément `details` dont l'`id` est son ancre avec son lien de partage et son bouton de
  copie, le formulaire de vote, le lien vers le formulaire de contact après une recherche sans réponse, et le JSON-LD ;
  dessiné avec les recettes `Button`, `Input` et `CopyButton` du kit UX PHIL, sous le sous-dossier du Toolkit.
- `Infrastructure\Http\FaqController`, `FaqGuard` et `config/routes.php` : la page, filtrée par son `q` et qui compte
  une recherche sans réponse ; le vote, depuis un simple formulaire qui revient à un chemin du site ou depuis le
  contrôleur en JSON ; le compte d'une recherche sans réponse ; la vérification CSRF sans état de Symfony du jeton
  `phil_faq`.
- `assets/src/faq_controller.js`, avec `lib/search.js` et `lib/voted.js` : la recherche à mesure que l'on tape, repliée
  comme le serveur la replie, une recherche encore sans réponse après une pause comptée une fois, la question de
  l'adresse ouverte, les votes envoyés sans quitter la page et retenus dans le stockage propre au navigateur ;
  `assets/package.json` pour Symfony Flex et StimulusBundle.
- `Infrastructure\Http\FaqAdminController`, `AdminGuard` et `config/admin_routes.php` : l'administration derrière un
  rôle, dans les langues configurées — sections et questions, leur état et leurs votes, les formulaires, les boutons qui
  déplacent, publient et suppriment, les totaux des votes et des recherches sans réponse — ;
  `Infrastructure\EasyAdmin\FaqAdmin`, les liens d'un tableau de bord EasyAdmin.
- `Infrastructure\Console\ExportCommand` et `ImportCommand` : `phil:faq:export` et `phil:faq:import`, en YAML.
- `PhilFaqBundle`, sa configuration `phil_faq`, le jeton `phil_faq` parmi les jetons sans état, les limiteurs
  `phil_faq_votes` et `phil_faq_searches`, le mapping Doctrine et le chemin AssetMapper ; `CsrfProtectionPass` et
  `KitSubdirectoryPass` ; les gabarits et leurs textes anglais et français ; la recette Flex.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README ; `CONTRIBUTING.md`, `SECURITY.md` et
  `CODE_OF_CONDUCT.md`.
