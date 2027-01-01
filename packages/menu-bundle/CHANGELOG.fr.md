<!-- phil-dev source-sha256=ce481d6e7bf430b8d3efd06a51e0d155095733ed695407a3ce182cb0b8834b4c -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/menu-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.6-alpha.

Si votre application remplace `menu.html.twig` ou `cards.html.twig`, reprenez le nom du `<nav>` et les cartes sans lien.

### Modifié

- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Corrigé

- Le `<nav>` du menu a un nom pour les lecteurs d'écran. Une carte montre sa date sans compteur, et celle qui ne mène
  nulle part n'est plus un lien vers `#` : c'est un `<div>`.
- La clé d'un élément et le nom d'un attribut n'acceptent plus un saut de ligne à la fin.
- Parmi plusieurs éléments de la route du visiteur, seuls ceux qui ont le plus de paramètres sont courants ; le fil
  d'Ariane mène à eux.
- Un menu lu dans un fragment marque la page où est le visiteur, et ne laisse plus son fil d'Ariane à toute la page :
  Twig lit la requête principale.

## 0.1.5-alpha - 2026-12-22

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.1.4-alpha - 2026-12-18

### Modifié

- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

### Sécurité

- Refuse `symfony/routing` avant la 8.2.2 quand il est installé : le paquet s'en sert à l'exécution quand l'application
  l'a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont
  plus acceptées. Les avis corrigés : `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621`.

## 0.1.3-alpha - 2026-12-16

### Modifié

- Exige `phil/url` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.

### Sécurité

- Exige `symfony/http-foundation` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur
  les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/http-foundation` `CVE-2026-149603`
  (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267`.

## 0.1.2-alpha - 2026-12-02

### Modifié

- Les dépendances de développement demandent la dernière mineure de chaque dépendance (`twig/twig` 3.31,
  `symfony/translation-contracts` 3.8).
- Les dépendances de développement prennent `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à
  sable publiés le 2026-11-24.
- Suggère `ext-intl`, avec laquelle le traducteur formate les messages ICU des libellés qui suivent un compte.

### Corrigé

- Les libellés qui suivent un compte (`menu.count`, `menu.new`) sont des messages ICU du catalogue
  `phil_menu+intl-icu`, qui reçoivent `{count}` : un compte de 0 ne fait plus lancer au traducteur une
  `InvalidArgumentException`, qui répondait 500, et le français met 0 et une fraction au singulier, comme le demandent
  ses règles de pluriel. Un nombre est affiché dans le format de la locale (`1,000,000`, `1 000 000`). Une application
  qui redéfinit l'une de ces clés la déplace dans son propre catalogue `phil_menu+intl-icu`, en ICU MessageFormat.
  Chaque pluriel nomme la catégorie `one` à côté de son `=1` exact, comme le demandent les règles de pluriel de
  l'anglais et du français pour les nombres entiers.

## 0.1.1-alpha - 2026-11-11

### Sécurité

- `MenuItem::withUrl()` refuse une adresse avec une barre oblique inverse, qu'un navigateur lit comme une barre
  oblique : `/\evil.example` et `\\evil.example`, pris pour des chemins du site, menaient à evil.example. Une adresse
  du Web, `http:`, `https:` ou `//`, est lue par `phil/url` : une adresse avec un nom d'utilisateur ou un mot de passe,
  `https://example.com@evil.example/`, dont le libellé dit example.com, ou dont l'hôte est une adresse IP, est refusée.

### Ajouté

- La clé de configuration `allow_localhost`, `false` par défaut, aussi le paramètre de conteneur
  `phil_menu.allow_localhost`, et `MenuItem::withUrl($url, allowLocalhost: true)` : en développement et en test, une
  adresse sur `localhost` ou sous `.localhost` est acceptée ; une adresse IP reste refusée.

### Modifié

- `Menus` lit le chemin d'une adresse du site et le chemin du visiteur par `phil/url`, et non plus par `parse_url()` :
  `/games/rules/../about`, `/games/%2e%2e/about` et `/jeux/thé` sont courants à `/games/about`, `/about` et
  `/jeux/th%C3%A9`, les pages que demande un navigateur.
- Le paquet exige `phil/url` 0.1.3 et `symfony/config` 8.2, pour sa clé de configuration.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `MenuItem` : `map()` transmet tel quel un élément dont les enfants reviennent identiques, et ne vérifie les clés des
  enfants que lorsque l'un d'eux est renommé ; `withUrl()` refuse une adresse dont le schéma n'est pas `http`,
  `https`, `mailto` ou `tel`, comme `javascript:`, et une adresse avec une espace ou un caractère de contrôle ;
  `withAttribute()` refuse un nom qui n'est pas un nom d'attribut ou qui commence par `on`, comme les gestionnaires
  d'événements.
- `Menu`, `InvalidMenu` ; `MenuBuilder`, `MenuDecorator`, `MenuContext` ; `Menus`, qui analyse une adresse une seule
  fois pour reconnaître l'élément courant.
- `PhilMenuBundle`, alias d'extension `phil_menu`.
- `MenuExtension`, qui prend le traducteur et le générateur d'URL, câblés à partir des services `translator` et
  `router` quand l'application les a, et construit et décore un menu une fois par requête et par nom.
- `BreadcrumbSchema` et la fonction Twig `menu_breadcrumb_schema` : le fil d'Ariane comme `BreadcrumbList` de
  schema.org, chaque élément nommé par son libellé traduit, un élément avec une route recevant son URL absolue, et une
  adresse du site le schéma et l'hôte de la requête.
- Les gabarits `menu.html.twig`, dont les ancêtres de l'élément courant reçoivent `data-active-trail`,
  `breadcrumb.html.twig` et `cards.html.twig` ; leurs libellés en anglais et en français.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
