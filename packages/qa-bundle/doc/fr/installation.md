<!-- phil-dev source-sha256=24b3ce6cf043c1a2fc12a079fd47f1bb1c9ed18a5197108338bee69e0f2f2b72 -->
# Installation

```sh
composer require phil/qa-bundle
```

Enregistrez ensuite le bundle dans `config/bundles.php` :

```php
Phil\QaBundle\PhilQaBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou une version plus récente avec `ext-mbstring`, Symfony 8.2 ou une version plus récente, et
Doctrine ORM 3.8 ou une version plus récente pour le magasin Doctrine. Il trie avec `phil/ranking`, qu'il requiert.

## Les tables

Avec Doctrine, le bundle ajoute son mapping par attributs à l'ORM et garde trois tables : `phil_qa_question`,
`phil_qa_answer` et `phil_qa_vote`. Générez la migration avec Doctrine Migrations, comme pour les entités de
l'application.

## Qui modère

Par défaut, chaque membre pose des questions, répond et vote dans chaque section, et seuls les membres listés sous
`moderators` modèrent. Une application qui a ses propres rôles implémente `QaPolicyInterface` et la nomme dans
`policy` ; voyez [Questions et réponses](questions-and-answers.md#la-politique).

## La réputation

Avec `phil/reputation` installé, nommez son service `Reputation` dans `reputation.service` : un vote reconnaît l'auteur
du message comme `helpful`, une réponse acceptée comme `accepted`. Voyez [Votes et réputation](votes-and-reputation.md).

```sh
composer require phil/reputation
```

```yaml
# config/packages/phil_qa.yaml
phil_qa:
    reputation:
        service: Phil\Reputation\Reputation
```

## Les tâches planifiées

Deux méthodes de `QaMaintenance` ont leur place dans le planificateur de l'application : `refreshKeys()`, qui garde à
jour l'ordre Hot des listes, et `remindAcceptance()`, quand `reminder_days` est défini. Voyez
[Questions et réponses](questions-and-answers.md#les-taches-planifiees).
