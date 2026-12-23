<!-- phil-dev source-sha256=3ddbd78096d94a54a370b593a151e7655c0a2d83973db9b7a6c54d5135595a26 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/ux-easyadmin-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.6-alpha.

### Modifié

- `assets/styles/phil-ux-easyadmin.css` : refaite sur les jetons de `phil/ux-css` 0.9, où ce qui est désactivé est moins
  pâle, son texte à 3:1 ou plus.

## 0.1.5-alpha - 2026-12-22

### Modifié

- `assets/styles/phil-ux-easyadmin.css` : refaite sur les jetons de `phil/ux-css` 0.8, dont toutes les teintes ont les
  tons `15` et `99`. L'apparence ne change pas.

## 0.1.4-alpha - 2026-12-16

### Sécurité

- Exige `symfony/http-kernel` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les
  versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/http-kernel` `CVE-2026-149617` (élevé),
  `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et
  `CVE-2026-151743`.

## 0.1.3-alpha - 2026-12-15

### Sécurité

- Exige `easycorp/easyadmin-bundle` 5.11.2 ou plus récent : la version de sécurité du 2026-12-15 corrige les avis sur
  les versions jusqu'à la 5.11.1, dont des actions personnalisées et des formulaires imbriqués qui passent outre
  `setEntityPermission()` ou les voteurs `EA_ACCESS_ENTITY`, la recherche, les filtres et le tri qui lisent des champs
  restreints, et des fichiers téléversés enregistrés sous une extension exécutable ou HTML. Les 22 avis du 2026-12-15,
  tous corrigés par la 5.11.2 : `GHSA-6f79-wg5c-74vr` et `GHSA-cvr9-v475-4f6g` (élevés) ; `GHSA-3cr4-466w-9j8g`,
  `GHSA-3mpj-pg6f-9x92`, `GHSA-56hr-3hgv-4vhj`, `GHSA-5gf3-4xf8-c4gv`, `GHSA-7cqh-6xmc-mc82`, `GHSA-7jxc-c45j-363w`,
  `GHSA-8g6j-953x-4wh6`, `GHSA-8p36-cxcp-xg24`, `GHSA-f535-mffv-3hgr`, `GHSA-gv25-jrv5-cqj3`, `GHSA-hrrm-67rx-mcwv`,
  `GHSA-hv2m-4qpv-pj6g`, `GHSA-qgg8-6wx2-m7vw`, `GHSA-rh3m-7xvp-gfxc`, `GHSA-w7f5-c3qg-37r8`, `GHSA-wp2c-2c4w-fhmv` et
  `GHSA-xhhj-2rrf-xx5c` (moyens) ; `GHSA-2jh6-r7qp-8fg4`, `GHSA-3rf5-v82h-xgqv` et `GHSA-84qg-g3px-fp77` (faibles).

## 0.1.2-alpha - 2026-12-11

### Sécurité

- Exige Symfony UX 3.9 (`symfony/ux-twig-component`), pour son durcissement des requêtes auxquelles les composants
  répondent ; les versions antérieures ne sont plus acceptées.
- Exige `easycorp/easyadmin-bundle` 5.11 ou plus récent, qui échappe la valeur formatée de `ColorField` dans son
  attribut `title` et borne le numéro de page d'un index ; les avis corrigés en 5.10.1 et 5.10.2 (GHSA-c5xv-2j99-45jj,
  GHSA-79rr-99xc-qph7, GHSA-h56q-w6ch-5948, GHSA-mfxg-4563-r7p4, GHSA-h72x-jh3r-wmqj) restent exclus.

## 0.1.1-alpha - 2026-11-25

### Modifié

- La feuille de style servie porte les jetons de `phil/ux-css` 0.6 : `--phil-neutral-15`, et la surface sombre sur lui.
- Exige la dernière mineure de chaque dépendance (`phil/ux-css` 0.5), and of each development requirement
  (`doctrine/doctrine-bundle` 3.4, `symfony/ux-twig-component` 3.8, `twig/extra-bundle` 3.31).

### Sécurité

- Exige `easycorp/easyadmin-bundle` 5.10.4 ou plus récent, la version qui corrige huit avis sur l'interface
  d'administration que ce thème habille : GHSA-rrpv-c5fp-ppxr, GHSA-x7m7-8grf-r6m2, GHSA-v773-mfpm-hqgq,
  GHSA-4jgw-cjw7-8j52, GHSA-jqfc-9phg-ghr7, GHSA-f7rw-7wx5-3c54, GHSA-rjcw-39g5-9hqr et GHSA-63v8-jq78-cmg3.

## 0.1.0-alpha - 2026-11-13

### Ajouté

- `PhilUxEasyAdminBundle`, alias d'extension `phil_ux_easy_admin`, et sa clé `theme`.
- La feuille de style `assets/styles/phil-ux-easyadmin.css`, associée à `phil-ux-easyadmin/` avec AssetMapper : les
  jetons de phil/ux-css sous la couche `vendor` d'EasyAdmin, et la couche `phil-easyadmin`, déclarée après `ea`, qui
  donne aux variables d'EasyAdmin — accent, surfaces, barre latérale, texte, liens, bordures, tableaux, formulaires,
  alertes, pastilles, coins, largeur du focus et polices — les rôles de PHIL UX, en clair et en sombre.
- `Infrastructure\EasyAdmin\ThemeStylesheet`, qui lie la feuille de style sur chaque page de chaque tableau de bord,
  après les feuilles de style propres au tableau de bord et une seule fois.
- `Infrastructure\Stylesheet\ThemeSheet` et `bin/build.php`, qui écrivent la feuille de style à partir de
  `assets/src/phil-ux-easyadmin.css` et des fichiers de jetons de phil/ux-css.
- Les tests qui tiennent le thème à EasyAdmin 5.10 et à phil/ux-css 0.5 : chaque variable qu'il fixe déclarée par
  EasyAdmin, chaque jeton qu'il lit déclaré par phil/ux-css, et ses couleurs calculées par Chrome dans les deux schémas.
- La recette Flex `recipe/0.1/`, qui enregistre le bundle et écrit sa configuration.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
