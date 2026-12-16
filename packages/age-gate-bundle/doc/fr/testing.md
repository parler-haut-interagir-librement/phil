<!-- phil-dev source-sha256=8dd591048ea43f8a34bf3560375eeadee5dfa8b0e62eca88ab2e746d3baac51f -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau : le magasin en session, la vérification, le voteur, les
fonctions Twig sur les vrais gabarits et catalogues, la réponse du formulaire, la configuration et la recette. Dans le
monodépôt, Infection tient le paquet à 100 % des mutants couverts, et la cible de fuzz `age-gate-bundle-target` lit
n'importe quels octets comme la page où revient le formulaire.

La suite fonctionnelle, sous `tests/Functional`, démarre une petite application avec FrameworkBundle, SecurityBundle et
TwigBundle : une page pour tous qui n'ouvre aucune session, le formulaire répondu comme un navigateur l'envoie, la
réponse qui tient pour la visite, le voteur, et une réponse forgée refusée.

## Tester une application

Un test répond au formulaire comme un visiteur, en envoyant une tranche avec le jeton du formulaire, ou le saute en
appelant `AgeDeclarations::declare()` dans la requête. Fixez l'horloge avec `Symfony\Component\Clock\Clock::set()` pour
fixer le moment du signal.
