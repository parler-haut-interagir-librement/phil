<!-- phil-dev source-sha256=8643a5ca42d89c23ad18d54edc2821aa410fb447cdcdea05c6e4c006c9adfc85 -->
# phil/fraud-signals-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/fraud-signals-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/fraud-signals-bundle)

**Les signaux de fraude de phil/fraud-signals dans Symfony : les signaux et la politique par la configuration, des
compteurs dans un pool de cache partagé par les workers, et une commande qui télécharge les listes d'adresses IP et de
domaines de courriel.**

phil/fraud-signals-bundle apporte `phil/fraud-signals` dans une application Symfony. La configuration nomme les signaux
et leurs poids, les scores d'une revue et d'une retenue, et ce qui est seulement observé ; l'application interroge le
service `FraudAssessor` sur une commande ou une inscription, et agit selon sa décision : accepter, revoir ou retenir,
jamais un refus silencieux.

Les signaux de vélocité comptent dans un pool de cache que partagent tous les workers, sous un condensé à clé : le pool
ne voit jamais une adresse de courriel, une adresse postale ni une adresse IP. Les listes d'adresses IP et de domaines
de courriel sont des fichiers que la commande `phil:fraud-signals:fetch-lists` télécharge, vérifie et remplace d'un
bloc ; le bundle ne nomme aucune liste, l'application choisit chacune selon sa licence.

## État

| Partie | État |
|---|---|
| `PhilFraudSignalsBundle` et sa configuration `phil_fraud_signals` : politique, signaux, magasin, listes | Implémenté et testé |
| Les compteurs de vélocité dans un pool de cache, sous verrou quand l'application a une fabrique de verrous | Implémenté et testé |
| Les listes lues depuis leurs fichiers, de nouveau quand un fichier change, et la commande qui les télécharge | Implémenté et testé |
| Les signaux propres à l'application, par autoconfiguration | Implémenté et testé |
| La recette Flex : le bundle et une configuration qui observe | Implémenté et testé |
| La file de revue manuelle et son écran | Prévu |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis et l'installation. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Utilisation](doc/fr/usage.md) | Évaluer une soumission, observer d'abord, les listes et leur commande. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, l'étiquette à compléter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, et tester une application. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```php
// config/bundles.php
Phil\FraudSignalsBundle\PhilFraudSignalsBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_fraud_signals.yaml
phil_fraud_signals:
    policy: { observe: true }
    signals:
        country_mismatches: [{ first: billing, second: shipping, weight: 25 }]
        card_attempts: { enabled: true }
        velocity:
            shipping-address: { limit: 3, window: 86400, weight: 30 }
```

```php
$assessment = $assessor->assess(Submission::order(
    billingCountry: $order->billingCountry(),
    shippingCountry: $order->shippingCountry(),
    shippingAddress: $order->shippingAddress(),
    cardAttempts: $payment->attempts(),
));
```

## Prérequis

PHP 8.5 ou une version plus récente, et Symfony 8.2.2 ou une version plus récente. `symfony/lock` est suggéré : avec une
fabrique de verrous, deux workers ne comptent jamais une même clé à la fois.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
