<!-- phil-dev source-sha256=0bfa50ae295e4770d82504906454c313b9c99e70eb7bfffc218778401af05d40 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/ux-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.5-alpha.

### Modifié

- La documentation du thème de formulaire dit ce qui fait perdre le jeton CSRF d'un formulaire ou cache son refus, et
  les tests vérifient que le thème garde un jeton sans état tel que Symfony l'écrit.
- Exige `phil/ux-css` 0.9, la version mineure qui sort avec lui, et aucune plus ancienne.
- **Rupture.** Le thème de formulaire écrit un `data-slot`, sans classe : `field`, `field-set`, `field-label`,
  `field-legend`, `field-description` et `field-error` remplacent les classes `isField…`, que `phil/ux-css` 0.9 n'a plus.
  Les styles d'une application qui lisent ces classes lisent plutôt le `data-slot` ; `isDanger` et `isRadioGroup` restent.

## 0.1.4-alpha - 2026-12-22

### Modifié

- Exige `phil/ux-css` 0.8, la version mineure qui sort avec lui, et aucune plus ancienne.

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.

## 0.1.3-alpha - 2026-12-16

### Sécurité

- Exige `symfony/form` et `symfony/http-kernel` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent
  les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/form`
  `CVE-2026-151734` et `CVE-2026-149616` ; `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`,
  `CVE-2026-149623`, `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743`.

## 0.1.2-alpha - 2026-11-25

### Sécurité

- Exige `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable publiés le 2026-11-24.

## 0.1.1-alpha - 2026-11-24

### Modifié

- Exige la dernière mineure de chaque dépendance (`twig/twig` 3.31).

### Corrigé

- `phil/ux-css` 0.6 est accepté à côté de 0.5 : le paquet ne s'installait pas à côté de la version publiée le
  2026-11-21.

## 0.1.0-alpha - 2026-11-12

### Ajouté

- `PhilUxBundle`, alias d'extension `phil_ux`.
- Le thème de formulaire PHIL UX `@PhilUx/form/phil_ux_layout.html.twig` : la disposition en div de Symfony avec ses
  rangées écrites comme les champs du kit PHIL UX (`isField`, `isFieldSet` et sa légende pour les champs composés,
  `isFieldDescription`, `isFieldError`, `isRadioGroup`), ajouté en tête de `twig.form_themes` pour que chaque formulaire
  soit rendu avec lui et que les thèmes de l'application l'emportent ; `phil_ux.form_theme: false` le désactive.
- Le dossier `dist/` de phil/ux-css associé à `phil-ux/` avec AssetMapper, servi comme `phil-ux/phil-ux.css`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
