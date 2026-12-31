<!-- phil-dev source-sha256=dcef58debcf2c97dc66d513be1da9a34839e4200c4423e4c8bc0ff2e852ad046 -->
# Points d'extension

Le paquet est en `0.x` : son API n'est stable qu'à partir de sa version 1.0. D'ici là, une version mineure peut la
changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Garder les passes et les appareils dans vos tables | Implémentez `PassRegistry` |
| Construire la version actuelle d'un passe | Implémentez `CurrentPasses` |
| Envoyer les notifications autrement | Donnez à `PushSender` votre propre `SafeHttpClient` |
| Écrire les fichiers temporaires ailleurs | Donnez un dossier à `PassPackager` |

## Un registre dans une base de données

[Un registre dans une base de données](registry.md) en donne un complet, pour MySQL, MariaDB et PostgreSQL. Vérifiez le
vôtre avec `Phil\WalletPasses\Test\PassRegistryContract`, sur chaque base que vous prenez en charge. Il lui
faut :

- **Une comparaison des identifiants octet par octet** : une collation qui ignore la casse confond deux appareils. Avec
  MySQL ou MariaDB, employez `utf8mb4_bin`.
- **Un compteur qui ne fait que croître**, pris sous un verrou, pour l'étiquette des changements. Une date ne suffit
  pas : deux changements peuvent avoir la même, et une horloge peut reculer.
- **Deux inscriptions en même temps** : insérez, et sur une violation de la clé unique, relisez puis mettez à jour le
  jeton de notification.
- **Le nom du secret** du jeton, à côté de chaque passe. Ni le jeton ni son empreinte ne se gardent.
