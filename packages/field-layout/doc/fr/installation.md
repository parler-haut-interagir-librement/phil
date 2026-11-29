<!-- phil-dev source-sha256=1c1806f209a29d0496852ba924e6d2832943ed8184132d950c049cbf734e8d04 -->
# Installation

```sh
composer require phil/field-layout
```

Le paquet exige PHP 8.5 ou une version plus récente, avec `ext-mbstring`. Il exige `phil/form-logic`, dont ses
conditions sont les règles, et rien d'autre : il ne produit aucun rendu et n'a besoin d'aucun framework. Une application
construit ses types de formulaire à partir des emplacements, et peut rejouer les conditions dans le navigateur avec le
contrôleur Stimulus de `phil/form-logic`.
