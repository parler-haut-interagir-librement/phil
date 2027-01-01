<!-- phil-dev source-sha256=241373ddb599a49107ea43692210d696e55ad86e911dccbf1bb80d31633d45ac -->
# Tests

| Domaine | Ce qui est couvert |
|---|---|
| `PhilLegalNoticesBundle`, `LegalNoticesServices`, `KitSubdirectoryPass`, `TwigExtraExtensionPass` | Les valeurs par défaut, chaque option, les sources de l'application, les fichiers et les paramètres, chaque configuration refusée ; le sous-répertoire des recettes venu de la configuration, du Toolkit ou d'aucun des deux ; les extensions de twig/intl-extra et de twig/string-extra enregistrées, chacune retirée quand une autre extension de sa classe est enregistrée, par son identifiant, sa classe ou un paramètre, avant la passe de TwigBundle qui ajoute les extensions |
| `ConfigDocumentSource` | Les versions de la configuration, les formes d'une date, les versions refusées |
| `MarkupBody`, `CachedBody`, `ScheduleRetentionDurations`, `ConfiguredConsentCategories` | Markdown et HTML assainis, un format inconnu, un corps rendu une seule fois et ses erreurs non gardées, les règles d'un calendrier, les catégories |
| `DocumentController` | La version en vigueur, une version, l'historique, les sections de la politique de confidentialité, ce qui est introuvable |
| `FooterLinks`, `LegalNoticesExtension`, `KitComponents`, les commandes | Les liens, leurs libellés dans le gabarit du pied de page avec les majuscules telles qu'ils sont écrits, les fonctions Twig telles que Twig les déclare depuis leurs attributs, les noms des recettes, la vérification qui échoue, qui réussit et qui note les valeurs d'aujourd'hui dans d'anciennes versions, les valeurs à coller relues depuis leur YAML, les annonces et leur période |
| `LegalUrlProvider` | Les pages des documents en vigueur, par section |
| Les gabarits | Aucun texte hors de Twig ; chaque clé de traduction qu'ils nomment, en anglais et en français, avec les mêmes clés dans les deux catalogues |
| La recette Flex | Le manifeste, les routes, la configuration chargée par le bundle : deux brouillons dont les corps, en anglais et en français, ne nomment que des champs de l'identité et chaque champ qu'exige leur document, refusés une fois publiés sans l'identité, construits une fois celle-ci remplie |
| Un noyau | TwigComponentBundle avec les recettes du kit PHIL UX copiées où les met `ux:install`, dans un sous-répertoire des composants ou à leur racine : les badges et le tableau des durées de conservation dessinés par les recettes, chaque page dans chaque locale rendue avec le kit à l'un et l'autre endroit ; les pages en anglais et en français sous un préfixe par locale, un corps lu dans un fichier Markdown, les durées de conservation d'un calendrier de phil/privacy-bundle, les catégories de consentement et leurs témoins comme une liste dans chaque langue, avec et sans TwigExtraBundle et sa partie intl, la langue d'un texte qui n'est pas dans celle de la page, les valeurs que garde une ancienne politique, l'historique, les 404, la vérification |

```sh
vendor/bin/phpunit packages/legal-notices-bundle/tests
```

## Bancs d'essai

Les bancs d'essai de `tests/Benchmark` comparent un corps converti et purifié au même corps lu dans le cache. Depuis la
racine du monodépôt :

```sh
composer bench -- packages/legal-notices-bundle/tests/Benchmark
```
