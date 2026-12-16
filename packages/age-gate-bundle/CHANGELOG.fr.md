<!-- phil-dev source-sha256=c0d1f3d12bcd8f0b84d6766d85969ed0bb1b4756377d2bf01fcd7308bc6c1e9c -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/age-gate-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2026-12-18

### Ajouté

- `PhilAgeGateBundle` et sa configuration `phil_age_gate` : les seuils du site, vérifiés comme des âges croissants de 1
  à 150, le magasin et le formulaire.
- `AgeCheck` : la décision pour un contenu, d'après le signal du visiteur pour la visite ; `AgeRestrictedInterface`, un
  contenu qui a un âge minimal.
- `SessionAgeSignalStore` : le signal dans la session Symfony, lu seulement dans une session que le visiteur a déjà, et
  écarté quand il ne se relit pas.
- `AgeGateVoter` : `PHIL_AGE_GATE` sur un âge minimal ou un `AgeRestrictedInterface`, sa raison nommant la décision.
- Les fonctions Twig `phil_age_gate()`, qui écrit la décision, et `phil_age_gate_form()`, le formulaire neutre : chaque
  tranche, aucune cochée, jusqu'à ce que le visiteur réponde.
- `DeclarationController` : la tranche choisie gardée à moins qu'un signal tienne déjà, derrière un jeton CSRF, et le
  visiteur renvoyé seulement vers une page du site.
- `RequirementsPass` : le formulaire refusé sans la protection CSRF.
- Les catalogues `phil_age_gate` en anglais et en français.
- La recette Flex : le bundle, sa configuration et sa route.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
