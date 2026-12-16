<!-- phil-dev source-sha256=f021da6ee8af9048f09523e8cbf3cd21a57272f38d78998a9721c6aa24cdc962 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans base de données et sans réseau, sur le magasin de
compteurs en mémoire et la `MockClock` de Symfony. Dans le monodépôt, Infection tient le paquet à 100 % des mutants
couverts ; les deux mutants que nomme `phil-dev.php` sont équivalents, et `CeilingTest`, qui remplit chaque liste
jusqu'à sa borne par défaut, ne couvre rien pour ne jamais ralentir un mutant.

Trois cibles de fuzz, lancées par `phil-dev fuzz`, lisent n'importe quels octets : `ip-range-list` lit une liste de
plages IP et vérifie que chaque adresse seule sur une ligne s'y trouve ; `domain-list` lit une liste de domaines et
vérifie que chacun couvre ses sous-domaines ; `submission` construit une commande à partir des octets et l'évalue avec
chaque signal fourni, en vérifiant les bornes du score et qu'aucun constat ne contient l'adresse courriel ou l'adresse
IP.

## Tester du code qui évalue

Construisez le service sur `InMemoryCounterStore` et une `MockClock`, pour que les fenêtres des signaux de vélocité
soient fixes, et sur un journal qui garde ce qu'on lui donne, pour lire les avertissements de l'observation :

```php
$clock = new MockClock('2026-12-04 10:00:00');
$assessor = new FraudAssessor([
    new Velocity(VelocityKey::Email, new Digester(str_repeat('k', 32)), new InMemoryCounterStore($clock), 1, 60, 50),
], Policy::of(review: 50, hold: 50));

$assessor->assess(Submission::signUp(email: 'ana@example.org'));
$second = $assessor->assess(Submission::signUp(email: 'Ana+again@example.org'));

self::assertSame(Decision::Hold, $second->decision);
$clock->sleep(60);
self::assertSame(Decision::Accept, $assessor->assess(Submission::signUp(email: 'ana@example.org'))->decision);
```
