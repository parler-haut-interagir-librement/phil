<!-- phil-dev source-sha256=6ea39f082b0da25fe5e1e858e1749fbedb9865bddee569211cc3601a9d289a07 -->
# Installation

```sh
composer require phil/fraud-signals-bundle
```

Avec Symfony Flex, la recette enregistre le bundle et écrit `config/packages/phil_fraud_signals.yaml`, qui observe
chaque signal. Sans elle, enregistrez le bundle dans `config/bundles.php` :

```php
Phil\FraudSignalsBundle\PhilFraudSignalsBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou plus récent et Symfony 8.2.2 ou plus récent. Les signaux de vélocité comptent par défaut
dans `cache.app` : quand plusieurs serveurs répondent, pointez `cache_pool` vers un pool sur Redis ou Valkey. Installez
`symfony/lock` et configurez le `lock` de FrameworkBundle pour que deux workers ne comptent jamais une même clé à la
fois.

Les condensés de vélocité sont par défaut à clé de `%kernel.secret%`, sous une clé propre qui en est dérivée : le
secret compte au moins 32 octets.
