<!-- phil-dev source-sha256=1785c6184090db6fffcf0617128db97320fbc88690eadefe5c4a71719cdd2ef7 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/legal-notices-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.0-alpha.

Gardez une seule écriture par locale dans la configuration, `fr_CA` ou `fr-CA` : avec les deux pour le même texte, le
conteneur ne se construit plus. Si votre application remplace `document.html.twig` ou `history.html.twig`, reprenez le
`lang` de chaque texte et le lien qui remplace les sections d'aujourd'hui sous une ancienne politique.

### Ajouté

- Une version garde les valeurs de sa publication : `values`, sous une version de la configuration, écrites par la
  commande `phil:legal-notices:freeze <document> <numéro>`. Lancez-la avant de changer l'éditeur ou une durée de
  conservation ; `phil:legal-notices:check` note les anciennes versions qui montrent les valeurs d'aujourd'hui, son code
  de sortie inchangé.

### Modifié

- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.
- Exige `phil/legal-notices` 0.3, qui refuse deux écritures d'une même locale.

### Corrigé

- Un corps, un résumé ou une catégorie de consentement donné deux fois pour une locale, en `fr-CA` et en `fr_CA`, fait
  échouer la construction du conteneur, y compris un corps donné en texte et en fichier ; le dernier remplaçait l'autre
  sans rien dire.
- Les pages sont gardées en cache au plus jusqu'à la prise d'effet de la version suivante : la version remplacée était
  montrée cinq minutes de plus, et la nouvelle annoncée comme à venir pendant une heure. L'horloge est lue une seule
  fois par page.
- L'historique marque la version en vigueur comme l'élément courant de la liste, `aria-current="true"`, et non plus
  comme la page ouverte.
- Un texte montré dans une autre langue que la page porte son `lang`, et `Content-Language` nomme les deux : un corps
  anglais sur une page française était lu avec une voix française. Les résumés et les catégories de témoins se replient
  sur `default_locale`, comme les corps.
- Une politique de confidentialité remplacée ou retirée ne montre plus les durées de conservation et les témoins
  d'aujourd'hui sous son texte : elle renvoie à la version en vigueur.
- Le HTML d'un corps est gardé dans le cache système jusqu'au prochain `cache:clear` : il était converti et purifié à
  chaque page montrée, plus de 50 ms pour 50 Kio. Exige `symfony/cache-contracts` ; refuse `symfony/cache` avant
  la 8.2.2, dont les versions de sécurité corrigent les avis sur les versions antérieures.

### Sécurité

- Refuse `phil/terms-bundle` avant la 0.7.1-alpha, sa dernière version de sécurité, quand il est installé ; les versions
  antérieures ne sont plus acceptées.

## 0.2.5-alpha - 2026-12-29

### Sécurité

- Refuse `phil/terms-bundle` avant la 0.7.0-alpha quand il est installé, où MySQL laissait passer un membre avec
  l'acceptation d'un autre ; les versions antérieures ne sont plus acceptées.

### Corrigé

- Exige `phil/legal-notices` 0.2.2-alpha : une page demandée en `fr-CA` montre ses durées de conservation, ses libellés
  et ses catégories de consentement en français, comme une page demandée en `fr_CA`.

## 0.2.4-alpha - 2026-12-26

### Modifié

- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.
- Les dépendances de développement prennent `phil/backup` 0.4, et aucune version plus ancienne.

### Sécurité

- Refuse `phil/backup-bundle` avant la 0.3.0-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.
- Refuse `phil/markup` avant la 0.6.0-alpha, sa dernière version de sécurité, quand il est installé ; les versions
  antérieures ne sont plus acceptées.

## 0.2.3-alpha - 2026-12-22

### Modifié

- Les dépendances de développement prennent `phil/markup` 0.5, `phil/sitemap` 0.2, `phil/sitemap-bundle` 0.2,
  `phil/structured-data` 0.2 et `phil/structured-data-bundle` 0.2, les versions mineures publiées le 2026-12-18, et
  aucune plus ancienne.

### Retiré

- Le kit Shadcn du Symfony UX Toolkit n'est plus pris en charge : les pages sont dessinées par `phil/ux-kit-bundle`
  seul, et les dépendances de développement perdent `symfony/ux-toolkit`.

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.

## 0.2.2-alpha - 2026-12-18

### Modifié

- Les dépendances de développement prennent `phil/backup` 0.3, la version mineure publiée le 2026-12-16, et aucune plus
  ancienne.
- Les dépendances de développement prennent `phil/ux-kit-bundle`, le nouveau nom de `phil/ux-kit`, que les suggestions
  nomment aussi.

### Sécurité

- Exige `symfony/ux-twig-component` en 3.9.1 : la version de sécurité de Symfony UX du 2026-12-16 l'associe au
  `symfony/ux-live-component` corrigé, qui l'exige, et les versions antérieures ne sont plus acceptées.
  `symfony/ux-twig-component` n'a pas d'avis propre ; les avis de `symfony/ux-live-component` qu'il accompagne :
  `CVE-2026-152708`, `CVE-2026-152709`, `CVE-2026-152722`, `CVE-2026-152727`, `CVE-2026-152733`, `CVE-2026-152734` et
  `CVE-2026-153407`.

## 0.2.1-alpha - 2026-12-16

### Modifié

- Les dépendances de développement prennent `phil/markup` 0.4, la version mineure publiée le 2026-12-15, et aucune plus
  ancienne.
- Les dépendances de développement prennent `phil/backup-bundle` 0.2 et `phil/privacy-bundle` 0.6, les versions mineures
  publiées le 2026-12-11, et aucune plus ancienne.

### Sécurité

- Exige `symfony/http-foundation`, `symfony/http-kernel` et `symfony/routing` en 8.2.2 : les versions de sécurité de
  Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ;
  `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` et `CVE-2026-149621`.
- Exige `phil/legal-notices` 0.2.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.2.0-alpha - 2026-12-11

### Sécurité

- Exige Symfony UX 3.9 (`symfony/ux-toolkit`, `symfony/ux-twig-component`), pour son durcissement des requêtes
  auxquelles les composants répondent ; les versions antérieures ne sont plus acceptées.

### Modifié

- Accepte `phil/legal-notices` 0.2.0-alpha, sortie le même jour, ainsi que 0.1.1.
- Exige `phil/backup` 0.2.0-alpha, sortie à côté de cette version ; les versions antérieures ne sont plus acceptées.

### Ajouté

- La conservation des sauvegardes dans la politique de confidentialité, lue de la rotation de phil/backup-bundle à la
  construction du conteneur : la ligne `backups` (`retention.backups.id`), listée après les durées du calendrier et
  nommée dans un corps par `${retention.backups}`, sa durée étant la règle la plus longue de la rotation
  (`rotation: { daily: 7, weekly: 4, monthly: 12 }` énonce « 12 mois »), « conservées sans échéance fixée » sans
  rotation. Activée par défaut quand phil/backup-bundle est enregistré (`retention.backups.enabled`) ;
  `retention.backups.interval` (`P1D`) dit la fréquence des sauvegardes, et `retention.backups.labels` ce qu'elles
  gardent. Une rotation dont la durée ne peut pas s'écrire fait échouer la construction. Voir
  [phil/backup-bundle](doc/fr/integrations.md#philbackup-bundle). Exige `phil/legal-notices` 0.2.0-alpha, pour
  `BackupRotation` et `ChainedRetentionDurations`.

## 0.1.3-alpha - 2026-12-08

### Sécurité

- Exige `phil/legal-notices` 0.1.1-alpha, qui vérifie l'adresse de contact d'un site avec `phil/email-address` ; les
  versions antérieures ne sont plus acceptées.

### Corrigé

- Les pages affichent la date d'entrée en vigueur d'une version comme le jour de la configuration, un jour UTC : Twig la
  dessinait dans le fuseau horaire par défaut de PHP, où une version en vigueur depuis le 1er janvier se lisait « depuis
  le 31 décembre » à l'ouest de Greenwich.

## 0.1.2-alpha - 2026-12-01

### Modifié

- Les dépendances de développement acceptent `phil/privacy-bundle` 0.4, la version mineure de sa branche principale et
  aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.
- `TwigExtraExtensionPass`, qui reçoit le service et la classe de l'extension du bundle, prend la place
  d'`IntlExtensionPass` et garde dans Twig une seule extension de twig/intl-extra et une seule de twig/string-extra.

### Corrigé

- Les liens du pied de page gardent les majuscules avec lesquelles leurs libellés sont écrits : le filtre `u.title` de
  `twig/string-extra`, désormais exigé, met une majuscule à la première lettre là où `capitalize` mettait les autres en
  minuscules, `WCAG statement` plutôt que `Wcag statement`. Le bundle enregistre cette extension, retirée quand
  l'application enregistre la sienne.

## 0.1.1-alpha - 2026-11-25

### Modifié

- Les dépendances de développement acceptent `phil/markup` 0.3 et `phil/privacy-bundle` 0.3, les versions mineures de
  leurs branches principales et aucune plus ancienne, pour que le paquet s'installe seul à côté de ces paquets.
- Exige la dernière version mineure de chaque dépendance (`twig/twig` 3.31, `symfony/ux-twig-component` 3.8,
  `symfony/translation-contracts` 3.8, `twig/intl-extra` 3.31) et de chaque dépendance de développement
  (`symfony/ux-toolkit` 3.8, `twig/extra-bundle` 3.31, `twig/html-extra` 3.31).
- Les dépendances de développement exigent `twig/html-extra` 3.31.1 ou plus récent, qui corrige les avis sur son bac à
  sable publiés le 2026-11-24.

### Corrigé

- Une application où TwigExtraBundle et sa partie intl sont activés n'échoue plus avec « Unable to register extension
  IntlExtension as it is already registered » : le bundle enregistre son extension de twig/intl-extra, et la passe de
  compilation `IntlExtensionPass` la retire quand une autre extension Twig de cette classe est enregistrée, avant que
  TwigBundle ajoute les extensions à Twig. La vérification de `twig_extra` parmi les extensions, qui ne le voyait jamais
  pendant le chargement du bundle, a disparu.

### Sécurité

- Exige `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable publiés le 2026-11-24.

## 0.1.0-alpha - 2026-11-15

### Ajouté

- `PhilLegalNoticesBundle` et sa configuration `phil_legal_notices` : l'identité du site, les versions des mentions
  légales et de la politique de confidentialité avec leurs corps en ligne ou dans des fichiers, une source de
  l'application à la place, les durées de conservation, les catégories de consentement, le moteur de rendu, les pages,
  le pied de page et la section du plan du site.
- Les vérifications de la construction du conteneur : l'identité, chaque version, les catégories de consentement, les
  fichiers des corps, et les champs qu'exige chaque document publié ou retiré.
- `ConfigDocumentSource`, les versions de la configuration, construites une fois.
- `MarkupBody`, les corps rendus et purifiés par phil/markup ; le moteur de rendu en texte brut sans lui.
- `ScheduleRetentionDurations`, les durées de conservation du calendrier de phil/privacy-bundle, avec leurs libellés
  par langue ; `ConfiguredConsentCategories`, les catégories de consentement de la configuration.
- `DocumentController` et les routes de `config/routes.php` : `/legal` et `/privacy`, leur `/history` et chaque version
  à `/v{number}`, mises en cache, avec leur `Content-Language` ; les gabarits en anglais et en français, chaque mot et
  signe de ponctuation tiré du domaine de traduction `phil_legal_notices`, les durées de conservation et les catégories
  de consentement sous la politique de confidentialité, leurs témoins en liste dans la langue de la page par le filtre
  `format_list` de twig/intl-extra, dont le bundle enregistre l'extension quand TwigExtraBundle ne le fait pas.
- Les pages dessinées par les recettes `badge` et `table` de la trousse PHIL UX, ou de la trousse Shadcn du Toolkit sur
  Tailwind, installées par le Symfony UX Toolkit et listées dans `PhilLegalNoticesBundle::RECIPES` ; `KitComponents`,
  `KitSubdirectoryPass` et l'option `pages.kit_subdirectory`, qui les nomment d'après le sous-répertoire des composants
  du Toolkit.
- `FooterLinks` et les fonctions Twig `phil_legal_notices_links()` et `phil_legal_notices_kit()`, déclarées par
  attributs sur le *runtime* `LegalNoticesExtension`, avec les politiques de phil/terms-bundle et les liens des services
  étiquetés `phil_legal_notices.footer_link`, par `FooterLinkProvider` ; le gabarit `_links.html.twig`.
- `phil:legal-notices:check`, ce qui manque aux documents publics ; `phil:legal-notices:announce`, un
  `DocumentPublished` pour chaque version publiée dans les derniers jours.
- `LegalUrlProvider`, les pages des documents en vigueur pour phil/sitemap-bundle.
- `LegalPagesStructuredData`, les pages des documents comme nœuds `WebPage` pour phil/structured-data-bundle.
- La recette Flex dans `recipe/0.1` : le bundle enregistré, les routes en anglais et en français, une configuration
  dont les mentions légales et la politique de confidentialité sont des brouillons, et leurs corps dans `legal/`, en
  anglais et en français.
- La documentation dans `doc/`, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
