# Data

Every list the library ships was written for it and is under its MIT licence, except the common passwords: they come
from [SecLists](https://github.com/danielmiessler/SecLists), under its own MIT licence, copied beside them in
`data/dictionaries/LICENSE-SecLists`.

| File | What it holds |
|---|---|
| `data/dictionaries/passwords.php` | 3 000 common passwords, the most common first: the first 3 000 distinct entries, lowercase, of `Passwords/Common-Credentials/10k-most-common.txt` in SecLists, ordered by how often each was seen in breaches; the commit of SecLists and its copyright line head the file |
| `data/dictionaries/names.php`, `surnames.php` | 307 first names and 135 surnames common in English, French, Spanish and German |
| `data/dictionaries/english.php`, `french.php`, `spanish.php`, `german.php` | About 700 to 1 070 common words each |
| `data/wordlists/en.php`, `fr.php`, `es.php`, `de.php` | The words of the passphrases: lowercase ASCII letters, 3 to 10 of them, each once |
| `translations/phil_passwords.en.php`, `.fr.php` | The warnings and suggestions |
| `translations/validators.en.php`, `.fr.php` | The messages of the constraints |

The rank of an entry is its position in its file, from 1: for the common passwords the order is measured, for the
other lists it is a judgement of frequency. The keyboard layouts are written in `Strength\KeyboardLayout` as rows of
keys.

## Importing the common passwords again

`bin/import-common-passwords.php` wrote `passwords.php`, and writes it again from a newer checkout of SecLists or
another of its measured lists: the first 3 000 distinct entries, lowercase, of a list of
[SecLists](https://github.com/danielmiessler/SecLists) (MIT), ordered by how often each password was seen in breaches.

```shell
git clone --depth 1 https://github.com/danielmiessler/SecLists.git /tmp/SecLists
php bin/import-common-passwords.php /tmp/SecLists Passwords/Common-Credentials/10k-most-common.txt
```

The script keeps the order of the list and skips the lines the estimator could never match: not UTF-8, with a control
character, or longer than 64 characters. It writes the commit of the checkout and the copyright line of SecLists at the
top of `passwords.php`, and copies the licence of SecLists beside it, in `data/dictionaries/LICENSE-SecLists`, as the
MIT licence asks of copies. A list with fewer than 3 000 usable entries is refused and `passwords.php` is left as it
was. The tests then check that each entry scores `Weak` at most.

An application with a list of its own — the name of the site, the words of its domain, passwords seen in its own
incidents — gives it as a `Dictionary`, rather than editing these files.
