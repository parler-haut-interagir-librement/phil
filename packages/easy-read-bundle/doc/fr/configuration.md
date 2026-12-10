<!-- phil-dev source-sha256=16f81efea15ca0d6e7492b75760fd6735580314f2a05653d87c451aa8e29420e -->
# Configuration

La configuration du bundle vit sous `phil_easy_read`. Chaque option a une valeur par défaut ; cet exemple les règle
toutes :

```yaml
# config/packages/phil_easy_read.yaml
phil_easy_read:
    enabled: true
    store: doctrine
    connection: default
    table_prefix: phil_easy_read_
    panel_approvals: 3
    locales: [fr, fr-CA, en]
    rules:
        sentence_length: { enabled: true, plain_language: 20, easy_read: 12 }
        paragraph_length: { enabled: true, plain_language: 6, easy_read: 5 }
        long_words: false
        passive_voice: true
        capitals: true
        numbers_as_words: true
        special_characters: true
        custom: [App\EasyRead\HouseStyle]
    twig:
        logo: /images/easy-to-read.svg
    privacy:
        enabled: true
```

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle ; `false` n'en enregistre aucun. |
| `store` | `doctrine` | Où les versions sont gardées : `doctrine`, ou `memory` pour les tests. |
| `connection` | `default` | La connexion Doctrine DBAL des tables. |
| `table_prefix` | `phil_easy_read_` | Le préfixe des tables `<prefix>version` et `<prefix>review` : une lettre minuscule, puis jusqu'à 39 lettres minuscules, chiffres ou `_`. |
| `panel_approvals` | `1` | Les approbations de lecteurs qu'exige une version en facile à lire en plus de celle d'un réviseur, de 1 à 20. |
| `locales` | `[fr, en]` | Les langues qu'offre le formulaire du brouillon, des étiquettes BCP 47 comme `fr` ou `fr-CA`. |
| `rules.sentence_length` | `plain_language: 25`, `easy_read: 15` | La phrase la plus longue en mots, en langage clair et en facile à lire ; `false` laisse la règle de côté. |
| `rules.paragraph_length` | `plain_language: 6`, `easy_read: 5` | Le paragraphe le plus long en phrases ou en lignes ; `false` laisse la règle de côté. |
| `rules.long_words` | `plain_language: 15`, `easy_read: 12` | La plus longue suite de lettres d'un mot ; `false` laisse la règle de côté. |
| `rules.passive_voice` | `false` | Fait tourner la voix passive, laissée de côté par défaut : son heuristique trouve aussi les verbes de mouvement qui prennent « être », comme « il est parti ». |
| `rules.capitals` | `true` | Fait tourner les mots en majuscules. |
| `rules.numbers_as_words` | `true` | Fait tourner les nombres écrits en lettres, en facile à lire. |
| `rules.special_characters` | `true` | Fait tourner les caractères spéciaux, en facile à lire. |
| `rules.custom` | `[]` | Les services, chacun une `RuleInterface` de `phil/easy-read`, des règles du style maison, qui tournent après les autres. |
| `twig.logo` | `null` | L'adresse du logo du facile à lire, montré sur les versions en facile à lire validées par leurs lecteurs ; aucun quand null. |
| `privacy.enabled` | `true` | Répond à l'export et à l'effacement de `phil/privacy-bundle`, quand il est installé. |

Les règles tournent dans l'ordre du tableau, puis celles du style maison. Une valeur fausse, comme une limite de zéro
ou une langue qui n'est pas une étiquette BCP 47, arrête la construction du conteneur.

## Le logo du facile à lire

Le logo appartient à Inclusion Europe, qui permet de l'employer sur les textes qui suivent ses règles et que des
lecteurs ont vérifiés. Le bundle ne livre aucune image : réglez `twig.logo` une fois que l'application a le droit de
l'employer. Le gabarit ne le montre que sur une version en facile à lire validée que des lecteurs ont approuvée ; une
version en langage clair ne le porte jamais.
