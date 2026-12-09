<!-- phil-dev source-sha256=3a693ee0cebc4630c8fe032943babfb3a9022fd4d939af23dda745af25165f70 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans base de données et sans réseau : les identifiants, les
comptes, les déclarations et les raisons, les adresses web et les domaines et leurs formes normales, le lecteur de
`rel="me"` et ses bornes, les preuves et les défis de domaine, chaque sorte de marque et qui peut la donner, la limite
des marques en vigueur, la révocation et sa trace, les nouvelles vérifications des liens et des domaines, les lectures
et leurs bornes, l'export des données d'un membre, l'oubli d'un compte ou d'un membre, les événements, la règle par
défaut et le magasin en mémoire. Dans le monodépôt, Infection tient le paquet à 100 % des mutants couverts.

La cible de fuzz `verification-rel-me`, sous `tests/Fuzz`, donne au lecteur de liens de retour n'importe quelle page :
il répond sans lever d'exception, et ne trouve jamais de lien de retour dans une page qui ne contient ni `me` ni le
profil. La cible de fuzz `verification-domain-proof` lit la première ligne de son entrée comme un domaine et le reste
comme des enregistrements TXT et comme un fichier : un domaine est lu ou refusé par `InvalidMark`, un domaine lu est en
ASCII minuscule dans ses bornes et se relit à l'identique, et une preuve est trouvée exactement là où sa valeur se tient
seule sur une ligne. Le banc `VerificationMarksBench` mesure les marques d'un compte parmi mille, s'il est automatisé,
la liste des robots, et une page de deux cents liens fouillée pour son lien de retour.

## Tester du code qui lit des marques

Construisez `VerificationMarks` sur un `InMemoryVerificationMarksStore` avec la `MockClock` de Symfony :

```php
$marks = new VerificationMarks(new InMemoryVerificationMarksStore(), new MockClock('2026-12-05 10:00:00'), null, new NamedVerifiers(['editor']));

$author = new SubjectRef('author', '42');
$marks->grant('editor', $author, 'Author of the book');

self::assertTrue($marks->has($author, Kind::Granted));
```
