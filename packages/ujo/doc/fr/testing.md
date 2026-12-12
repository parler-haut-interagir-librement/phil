<!-- phil-dev source-sha256=c81a90ccbcc6f81779b40e37f1134dfef49a41f0f5a7df9f6f1af75df7e8c53a -->
# Tests

## Les tests de la bibliothèque

La suite `tests/Unit` vérifie chaque type par des cas pilotés par les données : ses données minimales complétées par
les valeurs par défaut, ses données complètes gardées dans l'ordre, chaque valeur obligatoire, chaque borne, chaque
choix, chaque longueur et chaque forme, chaque forme ancienne lue, et le HTML et le texte exacts de chaque type et de
chaque réglage. L'assainisseur est testé sur les pièges qu'un fragment peut contenir : des scripts dans n'importe quelle
casse, des adresses encodées, des éléments mal imbriqués ou non fermés, des guillemets dans les attributs.

Depuis la racine du monodépôt :

```sh
vendor/bin/phpunit packages/ujo/tests
```

La bibliothèque est tenue à un score de mutation couverte de 100 % par Infection.

## Fuzzing

La cible de fuzzing `ujo` donne au décodeur et aux moteurs de rendu des entrées que personne n'a écrites, à partir des
germes de `tests/Fuzz/corpus/` : un document est soit décodé et rendu, soit refusé par une exception de la
bibliothèque. Depuis la racine du monodépôt :

```sh
composer fuzz -- ujo
```

La cible de fuzzing `ujo-inline` tient le nettoyeur en ligne à ses budgets, et sa sortie inchangée par un second
passage. La cible `ujo-inline-browser` lit la sortie de chaque profil avec l'analyseur HTML5 de PHP,
`Dom\HTMLDocument`, celui que suivent les navigateurs : elle n'y trouve que les éléments qu'un outil du profil écrit,
chaque attribut un de ceux que l'outil garde, avec une valeur que son type garde telle quelle. Ce que le nettoyeur lit
par expressions rationnelles est ainsi vérifié contre ce qu'un navigateur construit de ce qu'il écrit.

```sh
composer fuzz -- ujo-inline ujo-inline-browser
```

### Face à symfony/html-sanitizer

`tests/Fuzz/differential/inline-symfony.php` donne les mêmes entrées au nettoyeur en ligne et à
symfony/html-sanitizer, configuré aussi près des profils `rich` et `raw` qu'il le permet, lit les deux sorties comme
un navigateur et compte ce qui diffère : le texte que voit un lecteur, les éléments, et ce qu'un navigateur
exécuterait. Les premières divergences de chaque sorte sont réduites à l'entrée la plus courte qui diverge encore. Il
ne change rien et se lance à la main, depuis la racine du monodépôt, avec un nombre d'entrées et une graine :

```sh
php packages/ujo/tests/Fuzz/differential/inline-symfony.php 100000 109
```

Aucun des deux côtés n'a écrit quoi que ce soit qu'un navigateur exécuterait. Là où les textes diffèrent encore, le
nettoyeur lit comme un navigateur et symfony/html-sanitizer non — un NUL qu'un navigateur ignore, gardé en U+FFFD ; un
`<title>` ou un `<plaintext>` non fermé qui avale la fin de la page dans laquelle Symfony l'analyse — ou le fragment
finit au milieu d'une balise, `a<b`, qu'un navigateur retire et que le nettoyeur garde comme texte.

## Bancs d'essai

`UjoBench` décode, vérifie et produit le rendu de documents de 10, 100 et 1 000 blocs de chaque type courant, et d'un
paragraphe de balises en ligne imbriquées sur 1 000 et 5 000 niveaux ; chaque étape croît avec le nombre de blocs,
jamais avec son carré. Un document rendu tel que le normaliseur l'a retourné n'est pas vérifié de nouveau. Depuis la
racine du monodépôt :

```sh
composer bench -- packages/ujo/tests/Benchmark
```

## Tester du code qui stocke des documents

Dans le test, normalisez ce que l'éditeur enverrait, et comparez les formes canoniques :

```php
$ujo = new Ujo();
$stored = $ujo->encode($ujo->decode($postedJson));

self::assertSame('<p class="ujo-paragraph">Hello <b>world</b></p>', $ujo->toHtml($stored));
```

Un document construit à la main n'a pas besoin d'identifiants venus d'un éditeur : n'importe quel identifiant de 1 à
64 lettres, chiffres, `_` ou `-`, unique dans le document, convient.
