<!-- phil-dev source-sha256=f36acd9cbdeb039fee2c61a527aba98ecfa9ab56a08177d1fbade03e7dbc50aa -->
# Configuration

Les options du bundle, sous `phil_currency_display`, avec leurs valeurs par défaut :

```yaml
phil_currency_display:
    enabled: true
    source: bank_of_canada
    source_service: null
    offered: [CAD, USD, EUR]
    cache_pool: cache.app
    http_client: http_client
    cookie: phil_currency
```

| Option | Par défaut | Ce qu'elle règle |
|---|---|---|
| `enabled` | `true` | Si le bundle enregistre ses services. |
| `source` | `bank_of_canada` | La banque centrale des taux : `bank_of_canada`, `european_central_bank` (les 90 derniers jours) ou `european_central_bank_history` (chaque jour depuis 1999). |
| `source_service` | `null` | L'identifiant d'un service qui implémente `ReferenceRateSource`, comme une `FixedRateSource`, utilisé à la place de la banque. |
| `offered` | `[CAD, USD, EUR]` | Les codes ISO 4217 des devises du menu, la première choisie quand on ne sait rien du visiteur. Au moins une, chacune connue des données CLDR. |
| `cache_pool` | `cache.app` | Le pool de cache qui garde les réponses de la source pour la journée : une heure pour aujourd'hui, une semaine pour un jour passé. |
| `http_client` | `http_client` | Le client HTTP qui interroge la banque. |
| `cookie` | `phil_currency` | Le nom du témoin qui garde le choix du visiteur un an : de 1 à 64 lettres, chiffres, `_` ou `-`. |

N'offrez que des devises que la source cote : une devise offerte sans taux montre le prix de la vente seul.

## Services

| Service | Public | Rôle |
|---|---|---|
| `Phil\CurrencyDisplay\ExchangeRates` | oui | Les taux de la source, mis en cache pour la journée, toute paire croisée par sa référence. |
| `Phil\CurrencyDisplay\IndicativePricing` | oui | Le prix indicatif d'un prix de vente, ou `null`. |
| `Phil\CurrencyDisplay\VisitorCurrency` | oui | Les devises offertes, et celle à montrer à un visiteur. |
| `Phil\CurrencyDisplay\IndicativePriceFormatter` | oui | Les deux montants, la date et la source écrits pour une locale. |
| `Phil\CurrencyDisplay\Http\CurrencyChoiceController` | oui | La réponse du menu, à la route `phil_currency_display_choose`. |

## Les phrases

Les phrases du filtre sont les traductions du domaine `phil_currency_display`, en anglais et en français dans le
paquet. Une application en reformule une, ou ajoute une langue, par son propre fichier des mêmes clés, comme
`translations/phil_currency_display.fr.yaml` :

| Clé | Paramètres | Français |
|---|---|---|
| `phil_currency_display.indicative.bank_of_canada` | `%indicative%`, `%date%`, `%sale%` | environ %indicative% au taux du %date% de la Banque du Canada |
| `phil_currency_display.indicative.european_central_bank` | `%indicative%`, `%date%`, `%sale%` | environ %indicative% au taux du %date% de la Banque centrale européenne |
| `phil_currency_display.indicative.other` | `%indicative%`, `%date%`, `%sale%`, `%source%` | environ %indicative% au taux du %date% (%source%) |
| `phil_currency_display.menu.label` | | Devise |
| `phil_currency_display.menu.submit` | | Afficher les prix |

`other` formule les taux d'une source que le paquet ne nomme pas, comme une `FixedRateSource` de l'application : son
`%source%` est le nom que portent ses taux.

## Le menu

Le menu envoie `currency` et `return`, la page où revenir, à sa route. Une devise offerte est gardée dans le témoin un
an, `HttpOnly`, `SameSite=Lax`, et `Secure` en HTTPS ; toute autre valeur efface le témoin. Le visiteur revient à
`return` quand c'est un chemin du site, à `/` sinon : une adresse d'un autre site, `//hôte` ou `/\hôte`, ou un chemin
qui contient un caractère de contrôle, n'est jamais suivie. Le formulaire ne porte pas de jeton CSRF : un formulaire
forgé change tout au plus une préférence d'affichage.
