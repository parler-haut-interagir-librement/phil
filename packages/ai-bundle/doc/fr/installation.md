<!-- phil-dev source-sha256=6ef2f27205aa5a6adcb7170742d5c70538aa827c9507e63bb3727e590ff7b894 -->
# Installation

## Prérequis

- PHP 8.5 ou plus récent.
- Symfony 8.2 avec FrameworkBundle, son traducteur et un service `clock`.
- Symfony AI Platform 0.15 et le pont de chaque fournisseur qu'appelle l'application.
- Doctrine ORM 3.7 et DoctrineBundle, pour le journal; un journal en mémoire sert aux tests.
- `phil/usage-meter`, installé avec le bundle; l'application construit le service `UsageMeter` avec lequel il compte.
- Facultativement, `phil/user-secrets-bundle`, pour les clés personnelles ; `phil/privacy-bundle`, pour les demandes de
  vie privée ; et `symfony/http-client` avec le `http_client` de FrameworkBundle, pour l'adaptateur d'images Replicate.

## Enregistrer le bundle

```sh
composer require phil/ai-bundle
```

```php
// config/bundles.php
return [
    // ...
    Phil\AiBundle\PhilAiBundle::class => ['all' => true],
];
```

Avec Symfony Flex, la recette enregistre le bundle et écrit `config/packages/phil_ai.yaml` avec la devise des coûts ;
les plateformes et les tâches sont à l'application de les déclarer, comme ci-dessous. La recette se trouve dans le
dépôt de recettes de PHIL, lu dès que l'application nomme ce dépôt dans `extra.symfony.endpoint` ; sans lui,
enregistrez le bundle à la main.

## Déclarer une plateforme

Une plateforme est n'importe quel service qui implémente la `PlatformInterface` de Symfony AI. Elle est habituellement
construite par la `PlatformFactory` du pont d'un fournisseur, avec la clé et le client HTTP de l'application :

```yaml
# config/services.yaml
services:
    app.ai_platform:
        class: Symfony\AI\Platform\PlatformInterface
        factory: ['Symfony\AI\Platform\Bridge\TheProvider\PlatformFactory', 'create']
        arguments: ['%env(AI_API_KEY)%', '@http_client']
```

```yaml
# config/packages/phil_ai.yaml
phil_ai:
    platforms:
        main: { platform: 'app.ai_platform' }
    tasks:
        draft.rewrite: { platform: main, model: 'the-model' }
```

Chaque tâche a aussi besoin de ses invites dans le domaine de traduction `phil_ai`; voir
[Tâches et suggestions](tasks.md).

## Créer la table

Le bundle associe `Phil\AiBundle\Domain\Model\JournalEntry` pour Doctrine, à la table `phil_ai_journal`. Générez la
migration comme pour n'importe quelle entité :

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

Sur MySQL et MariaDB, `subject` se compare octet par octet ([Le journal](journal.md#les-sujets-se-comparent-octet-par-octet)).

### Mise à niveau depuis 0.1

Sur MySQL et MariaDB, `doctrine:migrations:diff` change la collation de `subject`. Le changement ne peut échouer : la
colonne n'a pas d'index unique. Les lignes de sujets qui ne diffèrent que par la casse, les accents ou des espaces
finales restent séparées, chacune avec le sujet à qui elle a été facturée.

## Étapes suivantes

- [Configuration](configuration.md) pour chaque option.
- [Clés et quotas](keys-and-quotas.md) pour laisser les gens apporter leur propre clé, et pour compter les jetons.
