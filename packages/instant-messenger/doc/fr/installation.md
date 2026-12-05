<!-- phil-dev source-sha256=3a71d8b94855aeedccf540d89053a94eb62b93279c52d1bcb60a87da88de4418 -->
# Installation

| Prérequis | Version | Raison |
|---|---|---|
| PHP | 8.5 ou plus récent | Le plancher que la bibliothèque déclare et sur lequel elle est testée |
| `ext-mbstring` | toute | Les messages coupés à une longueur en caractères |
| `phil/enums` | ^0.3@dev | `EnumSet`, les ensembles de services qu'un champ accepte |
| `phil/phone` | ^0.1@dev | La lecture des numéros de téléphone dans le plan de leur pays |
| `phil/url` | ^0.1.6@dev | La lecture des liens des services |

```sh
composer require phil/instant-messenger
```
