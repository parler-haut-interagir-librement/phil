<!-- phil-dev source-sha256=e68898a599d27aab8cf1a423f125afc769c1aee77c6b4839499e9af224689996 -->
# Twig

| Nom | Nature | Donne |
|---|---|---|
| `address(locale = null)` | filtre | L'adresse sur ses lignes, jointes par des sauts de ligne — `\|nl2br` les affiche — ; vide pour `null` |
| `address_lines(locale = null)` | filtre | Les lignes |
| `address_label(origin, locale = null)` | filtre | L'adresse pour une étiquette postale envoyée depuis un pays |
| `country_name(code, locale = null)` | fonction | Le nom du pays |

La langue est celle qui est donnée, sinon la locale courante du `LocaleSwitcher` de Symfony — celle de la requête, ou
celle que fixe `runWithLocale()` —, et la locale par défaut de PHP seulement quand l'application désactive le traducteur : en japonais,
une adresse japonaise prend son propre format. Une sous-requête dans une autre langue laisse derrière elle la locale par
défaut de PHP ; le `LocaleSwitcher` revient à la locale de la page, de sorte que le reste de la page garde sa langue.

## schema.org

| Fonction | Donne |
|---|---|
| `address_schema(address)` | L'adresse sous forme de `PostalAddress` de schema.org, ou `null` |

Les données s'intègrent à un document JSON-LD imprimé par le gabarit :

```twig
<script type="application/ld+json">{{ data|json_encode(constant('JSON_UNESCAPED_SLASHES') b-or constant('JSON_UNESCAPED_UNICODE') b-or constant('JSON_HEX_TAG'))|raw }}</script>
```

`JSON_HEX_TAG` écrit `<` et `>` sous forme d'échappements : aucune valeur ne peut ainsi fermer l'élément script.
