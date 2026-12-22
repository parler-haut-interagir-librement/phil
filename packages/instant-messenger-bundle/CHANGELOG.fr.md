<!-- phil-dev source-sha256=2fa0574614243125cc60a36a383a0cbdf10957d03356fb8e25365a2ad4456bf0 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/instant-messenger-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.5-alpha.

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.1.4-alpha - 2026-12-18

### Modifié

- Accepte `phil/enums` 0.4, la version mineure qu'ouvre sa branche principale, ainsi que 0.3.

## 0.1.3-alpha - 2026-12-16

### Sécurité

- Exige `symfony/form` et `symfony/validator` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/form` `CVE-2026-151734` et
  `CVE-2026-149616` ; `symfony/validator` `CVE-2026-151738` (élevé).

## 0.1.2-alpha - 2026-12-08

### Sécurité

- Exige `phil/instant-messenger` 0.1.2-alpha, qui ne copie plus un identifiant refusé dans ses messages ; les versions
  antérieures ne sont plus acceptées.

## 0.1.1-alpha - 2026-12-01

### Modifié

- Les prérequis de développement demandent la dernière mineure de chaque dépendance (`twig/twig` 3.31).
- Les prérequis de développement prennent `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable
  publiés le 2026-11-24.

### Sécurité

- Exige `phil/instant-messenger` 0.1.1-alpha, qui n'accepte plus les versions vulnérables de ses propres dépendances ;
  les versions antérieures ne sont plus acceptées.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `AcceptedMessengers`.
- `PhilInstantMessengerBundle`, alias d'extension `phil_instant_messenger`.
- `HandleType` et `HandleTransformer`, qui montre un identifiant comme les gens le lisent seulement quand son service
  relit ce texte comme le même identifiant, et sa forme canonique sinon, si bien qu'un formulaire de modification soumis
  sans changement est toujours valide ; `HandleOfType`, dont le `@param` nomme l'`EnumSet` qu'il accepte, et son
  validateur.
- `MessengerExtension`.
- Les messages en anglais et en français, dans `translations/`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README ; l'exemple de stockage de
  `doc/forms-and-validation.md` reprend l'identifiant avec `Handle::fromCanonical()`, si bien qu'un numéro de téléphone
  que les plans de numérotation ne connaissent pas n'empêche pas l'entité de se charger.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
