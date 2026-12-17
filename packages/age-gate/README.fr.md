<!-- phil-dev source-sha256=11eb89de5ffa71b57f66d7a1a7971b69a1b0e255d7aa8205c92bf9a0670f20c6 -->
<!-- phil-dev source-sha256=0 -->
# phil/age-gate

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/age-gate/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/age-gate)

**Demander au visiteur une tranche d'âge, jamais une date de naissance, et ouvrir un contenu selon son âge minimal.**

phil/age-gate est une bibliothèque PHP.

Certains contenus ne sont pas pour tout le monde : une table de jeu pour adultes, une annonce réservée. Cette
bibliothèque demande au visiteur dans quelle tranche d'âge il se trouve — moins de 14 ans, 14 à 17 ans, 18 ans et
plus — et décide de cette seule tranche si un contenu s'ouvre. Elle ne demande jamais la date de naissance, ne garde
rien au-delà de la visite et ne lie la réponse ni au compte du visiteur ni à son activité, comme le recommandent le
cadre d'assurance de l'âge d'ISO/IEC 27566-1 et les guides du Commissariat à la protection de la vie privée du Canada.

Le formulaire reste neutre : les mêmes tranches sont offertes quoi que demande le contenu, si bien que l'écran ne dit
jamais quelle réponse l'ouvre, et la première réponse tient pour la visite, si bien que revenir en arrière pour
répondre de nouveau ne défait pas un refus. Une tranche obtenue ailleurs — la tranche d'âge déclarée d'une plateforme,
une preuve d'âge — remplace une déclaration quand sa méthode est plus forte, sans changer les barrières.

## État

| Partie | État |
|---|---|
| `AgeBracket` et `AgeBrackets` : des tranches contiguës coupées aux seuils du site, ceux du Québec par défaut | Implémenté |
| `AgeGate` et `AgeDecision` : permis, refusé, un signal requis, ou indéterminé | Implémenté |
| `AgeDeclarations` : la première réponse tient, seule une méthode plus forte la remplace | Implémenté |
| `AgeSignal` et `AgeSignalStore` : une tranche, sa méthode et son moment, relus d'un stockage non fiable | Implémenté |
| Un bundle Symfony : le formulaire, un stockage en session et un voteur | Dans phil/age-gate-bundle |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis et l'installation. |
| [Utilisation](doc/fr/usage.md) | Les tranches, les barrières, la déclaration du visiteur et les signaux venus d'ailleurs. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du paquet et sa cible de fuzz. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/age-gate
```

```php
use Phil\AgeGate\{AgeBrackets, AgeDeclarations, AgeGate};

$brackets = AgeBrackets::quebec();                                  // 0-13, 14-17, 18+
$declarations = new AgeDeclarations($brackets, $sessionStore, $clock);
$gate = new AgeGate(18, $brackets);

$declarations->declare($request->get('age_bracket'));               // "14-17"
$gate->decide($declarations->current());                            // AgeDecision::Refused
$declarations->declare('18+');                                      // the first answer stands
```

## Prérequis

PHP 8.5 ou une version plus récente.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
