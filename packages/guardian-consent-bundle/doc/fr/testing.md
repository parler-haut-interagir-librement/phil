<!-- phil-dev source-sha256=cad9ed2cdd16fa916a07282a993a1108c818df2de7644b5e0b6321bec598ee67 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, roule sur SQLite en mémoire, sans noyau ni réseau : les magasins, les contrôleurs
sur un vrai Twig et un vrai routeur, le service de notification Mailer sur un transport qui enregistre, le module de vie
privée et la configuration. La suite fonctionnelle, sous `tests/Functional`, démarre un noyau avec FrameworkBundle,
SecurityBundle, TwigBundle et DoctrineBundle sur un fichier SQLite, et suit une demande de la page du membre jusqu'à la
réponse du parent, puis la passation une fois l'horloge avancée. Dans le monodépôt, Infection tient le paquet à 100 %
des mutants couverts.

La cible de fuzzing `guardian-identifier`, lancée par `phil-dev fuzz`, donne n'importe quels octets comme adresse de
parent et vérifie que chacun est nommé par `guardian-` et 64 chiffres hexadécimaux, comme l'adresse en minuscules.

## Les tests d'une application

La bibliothèque lit l'heure du service `clock` : dans un test, le `MockClock` de Symfony l'avance au jour où une
demande expire ou où un membre atteint l'âge du consentement.

```php
$clock = self::getContainer()->get('clock');
$clock->modify('+15 days');
```

Avec `mailer.dsn: 'null://null'`, `assertEmailCount()` et `getMailerMessage()` lisent la confirmation, et le lien
porte le jeton à ouvrir.
