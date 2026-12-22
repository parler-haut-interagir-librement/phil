<!-- phil-dev source-sha256=37228dbb8985f78958351ed9653246e6de89a8920d8b29bd0e0246c121478222 -->
# Tests

| Domaine | Ce qui est couvert |
|---|---|
| `OpeningHoursType` et ses transformateurs | La soumission, les noms de jours en plusieurs langues avec seulement leur première lettre en majuscule, `Segunda-feira`, les fuseaux horaires, l'affichage, les heures vides, les champs illisibles |
| `OpeningHoursColumnType` | Le JSON, l'imbrication, les refus |
| `OpeningHoursExtension`, `Intl`, `PhilOpeningHoursBundle` | Ouvert maintenant avec une horloge, les prochaines ouvertures, la semaine et les heures spéciales en français et en anglais, la première lettre mise en majuscule selon les règles du turc, du néerlandais, du portugais et du catalan, la configuration |

Une suite fonctionnelle démarre un noyau avec FrameworkBundle, DoctrineBundle sur SQLite, TwigBundle et le bundle à
Toronto : `OpeningHoursBundleTest` stocke des heures, produit le rendu du formulaire et du gabarit de tableau en
`fr_CA`. Quand le bundle est installé seul, FrameworkBundle n'étant qu'un prérequis de développement, la suite est
sautée.

```sh
vendor/bin/phpunit packages/opening-hours-bundle/tests
```

## Bancs d'essai

Les bancs d'essai de `tests/Benchmark/` mesurent `opening_hours_week` sur des listes d'un à deux cents lieux,
en comparaison avec un formateur construit pour chaque texte. Depuis la racine du monodépôt :

```sh
composer bench -- packages/opening-hours-bundle/tests/Benchmark
```
