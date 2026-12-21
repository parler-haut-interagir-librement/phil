<!-- phil-dev source-sha256=f934529dd9ceb84a565a28dc1d7a0baba93575386a27ed4583e875b18e256202 -->
# phil/age-gate-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/age-gate-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/age-gate-bundle)

**Ouvrir un contenu selon son âge minimal dans Symfony : un formulaire neutre qui demande une tranche d'âge, la réponse
gardée en session le temps de la visite, un voteur pour `is_granted()`.**

phil/age-gate-bundle apporte `phil/age-gate` dans une application Symfony. Un contenu qui n'est pas pour tous — une
table de jeu pour adultes, une annonce pour public averti — nomme son âge minimal, et une page demande
`{{ phil_age_gate(table) }}` ou `is_granted('PHIL_AGE_GATE', table)` si le visiteur peut le voir.

Un visiteur qui n'a pas répondu voit `{{ phil_age_gate_form() }}` : les tranches d'âge du site, les mêmes quoi que
demande la page et aucune cochée d'avance, pour que l'écran ne dise jamais quelle réponse l'ouvre. La tranche choisie
est gardée dans la session du visiteur, le temps de la visite seulement, et la première réponse tient : revenir en
arrière pour répondre de nouveau ne défait aucun refus. Aucune date de naissance n'est demandée, et la réponse n'est
liée ni à un compte ni à une activité, comme le recommandent ISO/IEC 27566-1 et les lignes directrices du Commissariat
à la protection de la vie privée du Canada.

Aucun service ne garde d'état entre les requêtes, et tous tournent dans un worker.

## État

| Partie | État |
|---|---|
| `PhilAgeGateBundle` et sa configuration `phil_age_gate` : les seuils du site, le magasin, le formulaire | Implémenté et testé |
| Le formulaire neutre : `phil_age_gate_form()` et sa réponse derrière un jeton CSRF | Implémenté et testé |
| Le signal du visiteur dans la session Symfony, ou dans le magasin de l'application | Implémenté et testé |
| Le voteur `PHIL_AGE_GATE` et la fonction Twig `phil_age_gate()` | Implémenté et testé |
| La recette Flex : le bundle, sa configuration, sa route | Implémenté et testé |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, installation et la route. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Utilisation](doc/fr/usage.md) | Le contenu restreint, le voteur, les fonctions Twig, le formulaire et sa réponse. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, et quand ils sont stables. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, et tester une application. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```sh
composer require phil/age-gate-bundle
```

La recette Flex enregistre le bundle, écrit `config/packages/phil_age_gate.yaml` et monte la réponse au formulaire
sous `/age`. Les tranches sont coupées à 14 et 18 ans tant que le site ne fixe pas ses propres seuils :

```yaml
# config/packages/phil_age_gate.yaml
phil_age_gate:
    thresholds: [13, 14, 16, 18]
```

Puis, dans un gabarit :

```twig
{% set decision = phil_age_gate(table) %}
{% if decision == 'allowed' %}
    {{ include('table/_seats.html.twig') }}
{% elseif decision == 'refused' %}
    {{ include('table/_refused.html.twig') }}
{% else %}
    {{ phil_age_gate_form() }}
{% endif %}
```

## Prérequis

PHP 8.5 ou plus récent, Symfony 8.2.2 ou plus récent et Twig 3.32.1 ou plus récent. La session de FrameworkBundle garde
la réponse, son traducteur formule le formulaire et sa protection CSRF garde la réponse. symfony/security-bundle est
facultatif : il interroge le voteur.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.fr.md)
et le [code de conduite](CODE_OF_CONDUCT.fr.md). Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.fr.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
