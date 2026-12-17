<!-- phil-dev source-sha256=f097a2acb71882ce003621d472792b170c3015bc5092e08bea4bf78fc6a42b9f -->
# phil/content-access-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/content-access-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/content-access-bundle)

**Décidez, dans une application Symfony, qui lit chaque contenu — selon la personne connectée, ses droits et les faits
de l'application — et n'envoyez jamais la partie réservée à qui ne peut pas la lire.**

phil/content-access-bundle apporte phil/content-access à une application Symfony. La bibliothèque décide, pour un
visiteur à un instant donné, si un contenu se lit en entier, en aperçu avant sa coupure, comme une entrée verrouillée
ou pas du tout ; le bundle lui fournit le **visiteur de la requête** — l'utilisateur de Symfony Security, les rôles que
son jeton atteint, un domaine de courriel vérifié et l'adresse du client derrière les proxies de confiance — et les
**droits** des sources que l'application étiquette, lus **une fois par personne et par requête** et oubliés entre deux
requêtes d'un *worker*.

Un contenu de l'application implémente `ProtectedContent`, et les **fournisseurs de faits** que l'application étiquette
disent à une règle ce que l'application sait de ce contenu et de ce visiteur, comme une leçon terminée. Un contenu que
tout le monde lit n'en demande aucun : la session reste non lue, et la réponse peut être mise en cache. Les **types de
condition** propres à l'application rejoignent les comparaisons génériques et les quatre types d'accès dans un même
registre.

Un *voter* répond à `phil_content_access.read` — le contenu entier — et à `phil_content_access.view` — le contenu
apparaît du tout. Des **fonctions Twig** donnent la décision, les blocs d'un document UJO (Universal JSON Output) que la
décision laisse passer, et les propriétés schema.org de la politique, les mêmes pour tous les visiteurs.
`DecisionResponses` répond à un contenu caché par le **même 404 que pour un contenu absent** et garde toute décision
personnelle hors de chaque cache. Une **commande** vérifie les politiques stockées auprès du registre et affiche leur
empreinte.

Quand phil/commerce-subscription-bundle est activé, les **fonctionnalités des abonnements d'une personne** sont des
droits.

## État

| Partie | État |
|---|---|
| Le visiteur issu de Symfony Security, les droits en cache par requête, les faits et les types de condition étiquetés | Implémenté et testé |
| `ContentAccess`, le *voter*, les fonctions Twig, le 404 et les en-têtes de cache | Implémenté et testé |
| La commande `phil:content-access:lint-policy` | Implémenté et testé |
| Les fonctionnalités de phil/commerce-subscription-bundle comme droits | Implémenté et testé |
| L'administration des politiques dans des pages, le fil RSS privé par jeton révocable, le courriel à la fin d'un accès | Non écrit |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, le bundle, Security et une première page protégée. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Utilisation](doc/fr/usage.md) | Le visiteur, `ContentAccess`, le *voter*, les fonctions Twig, les réponses HTTP et la commande. |
| [Points d'extension](doc/fr/extension-points.md) | Les sources de droits, les faits, les types de condition, les abonnements, ce qui est stable. |
| [Tests](doc/fr/testing.md) | Les tests et l'application dans laquelle ils s'exécutent. |
| [Référence](doc/fr/reference.md) | Chaque type public et chaque service, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/content-access-bundle
```

```php
use Phil\ContentAccessBundle\Infrastructure\Security\ContentAccessVoter;

#[IsGranted(ContentAccessVoter::VIEW, subject: 'episode', statusCode: 404)]
public function show(Episode $episode): Response
{
    return $this->render('episode.html.twig', ['episode' => $episode]);
}
```

```twig
{% set decision = content_access(episode) %}
{% for block in content_visible_blocks(decision, episode.document.blocks) %}
    {{ include('blocks/' ~ block.type ~ '.html.twig') }}
{% endfor %}
```

## Prérequis

PHP 8.5 ou une version plus récente, Symfony 8.2.2 avec FrameworkBundle, et phil/content-access. SecurityBundle donne le
visiteur connecté, TwigBundle les fonctions, la Console la commande ; chacun est facultatif.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
