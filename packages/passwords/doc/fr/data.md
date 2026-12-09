<!-- phil-dev source-sha256=57ec6491d1deae7fee0f25ca670c6730fb681ad911470f9194bb73adeeb8300f -->
# Données

Chaque liste fournie avec la bibliothèque a été écrite pour elle et se trouve sous sa licence MIT, sauf les mots de
passe courants : ils viennent de [SecLists](https://github.com/danielmiessler/SecLists), sous sa propre licence MIT,
copiée à côté d'eux dans `data/dictionaries/LICENSE-SecLists`.

| Fichier | Ce qu'il contient |
|---|---|
| `data/dictionaries/passwords.php` | 3 000 mots de passe courants, les plus courants d'abord : les 3 000 premières entrées distinctes, en minuscules, de `Passwords/Common-Credentials/10k-most-common.txt` dans SecLists, rangées selon le nombre de fois où chacune a été vue dans des fuites ; le commit de SecLists et sa ligne de droit d'auteur sont en tête du fichier |
| `data/dictionaries/names.php`, `surnames.php` | 307 prénoms et 135 noms de famille courants en anglais, en français, en espagnol et en allemand |
| `data/dictionaries/english.php`, `french.php`, `spanish.php`, `german.php` | Environ 700 à 1 070 mots courants chacun |
| `data/wordlists/en.php`, `fr.php`, `es.php`, `de.php` | Les mots des phrases de passe : de 3 à 10 lettres ASCII minuscules, chacun une seule fois |
| `translations/phil_passwords.en.php`, `.fr.php` | Les avertissements et les suggestions |
| `translations/validators.en.php`, `.fr.php` | Les messages des contraintes |

Le rang d'une entrée est sa position dans son fichier, à partir de 1 : pour les mots de passe courants l'ordre est
mesuré, pour les autres listes c'est un jugement de fréquence. Les dispositions de clavier sont écrites dans
`Strength\KeyboardLayout` sous forme de rangées de touches.

## Importer de nouveau les mots de passe courants

`bin/import-common-passwords.php` a écrit `passwords.php`, et le réécrit à partir d'une copie plus récente de SecLists
ou d'une autre de ses listes mesurées : les 3 000 premières entrées distinctes, en minuscules, d'une liste de
[SecLists](https://github.com/danielmiessler/SecLists) (MIT), rangée selon le nombre de fois où chaque mot de passe a
été vu dans des fuites.

```shell
git clone --depth 1 https://github.com/danielmiessler/SecLists.git /tmp/SecLists
php bin/import-common-passwords.php /tmp/SecLists Passwords/Common-Credentials/10k-most-common.txt
```

Le script garde l'ordre de la liste et saute les lignes que l'estimateur ne pourrait jamais reconnaître : pas en UTF-8,
avec un caractère de contrôle, ou de plus de 64 caractères. Il écrit le commit de la copie et la ligne de droit d'auteur
de SecLists en tête de `passwords.php`, et copie la licence de SecLists à côté, dans
`data/dictionaries/LICENSE-SecLists`, comme la licence MIT le demande pour les copies. Une liste de moins de 3 000
entrées utilisables est refusée et `passwords.php` reste tel quel. Les tests vérifient ensuite que chaque entrée est
notée `Weak` au plus.

Une application qui a sa propre liste — le nom du site, les mots de son domaine, des mots de passe vus lors de ses
propres incidents — la donne sous forme de `Dictionary`, plutôt que de modifier ces fichiers.
