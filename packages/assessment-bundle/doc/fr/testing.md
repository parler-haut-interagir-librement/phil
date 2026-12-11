<!-- phil-dev source-sha256=396aae1c812c93a3a65d5d5d28cc7d86ba6f4e1183a455ebbefe83ba37b3471e -->
# Tests

## Les tests du bundle

Les tests sont des tests PHPUnit, lancés depuis la racine du monodépôt avec `composer test` :

- `tests/Unit`, sans noyau : les dépôts et les services d'application sur SQLite en mémoire (`tests/Fixtures/Stage`),
  le voter, les contrats de vie privée, la commande et la configuration ;
- `tests/Functional`, dans l'application de `tests/Functional/App/TestKernel` : FrameworkBundle avec sessions et
  protection CSRF, DoctrineBundle avec l'ORM sur un fichier SQLite, SecurityBundle avec des personnes en mémoire, Twig,
  une horloge que les tests déplacent, et le bundle sous `/assessment`. Les pages sont soumises comme les soumet un
  navigateur sans JavaScript.

`tests/Fixtures/Documents` est un document du format d'échange avec une question de chaque type, une évaluation
différée avec une limite de temps, une interactive et une selon la certitude. Dans le monodépôt, Infection maintient le
paquet à 100 % des mutants couverts.

## Les tests JavaScript

L'arithmétique de la minuterie — le temps écrit `m:ss`, le temps restant à partir du chiffre du serveur, les moments où
il est annoncé à voix haute — est testée avec le lanceur de tests de Node :

```sh
node --test tests/js
```

## Les écrans à 375 pixels

`tests/Browser/AssessmentBrowserTest`, lancé par `composer test:browser`, ouvre l'évaluation, la tentative, le
résultat, la banque et les pages des correcteurs dans un Chrome sans interface large de 375 pixels, par Symfony
Panther, avec la feuille de style du kit PHIL UX. Chaque page doit tenir sans défilement horizontal, et axe-core ne doit
rien y trouver quand la suite de navigateur du kit l'a installé (`npm ci` dans le `tests/Browser` du kit). Le serveur
fait tourner le noyau fonctionnel dans son environnement `browser`, en débogage pour qu'un gabarit changé ne soit jamais
servi depuis un cache périmé, avec les sessions de PHP et HTTP Basic. Le test est sauté, avec la raison, quand aucune
séance de Chrome ne démarre, par exemple quand le chromedriver installé est plus ancien que le navigateur.
