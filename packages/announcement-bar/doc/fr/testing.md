<!-- phil-dev source-sha256=f1bd2bfc3041b05c03819cb0746c50f6ba820a2b5a6bcbce8393b3a3bb7dafc8 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans base de données et sans réseau. Elle vérifie chaque
borne à sa limite et un cran au-delà, chaque caractère dangereux d'un texte, chaque sorte de cible de lien acceptée et
refusée, les périodes à leur premier et à leur dernier instant d'un fuseau horaire à l'autre, chaque condition d'un
public seule et combinée, les chemins sur une frontière de segment et à côté, les variantes de langue, l'empreinte face
à ce qui la change et à ce qui ne la change pas, les placements du tableau et chaque refus, le choix entre les niveaux
et à l'intérieur d'un niveau, le prochain changement, et les fermetures ajoutées, remplacées, retirées au-delà de la
limite, élaguées et relues à partir de textes endommagés. Dans le monodépôt, Infection maintient le paquet à 100 % des
mutants couverts.

## La cible de fuzzing

`tests/Fuzz/dismissals.php` donne à `Dismissals::fromString()` des textes conservés que personne n'a écrits : chacun
donne des fermetures sans lever d'exception et dans la limite de clés, leur texte conservé se relit en les mêmes clés,
et leurs clés se vérifient face à des annonces construites à partir d'elles. Dans le monodépôt, `composer fuzz` l'exécute
à partir des germes de `tests/Fuzz/corpus/announcement-bar-dismissals`.

## Le banc d'essai

`tests/Benchmark/AnnouncementBarBench.php` construit un tableau plein de 500 annonces ciblées et mesure une page sur
lui : les 50 fermetures d'un visiteur relues à partir de leur texte conservé, l'annonce choisie, la liste de toutes les
annonces affichées et les fermetures élaguées, puis le prochain changement. Dans le monodépôt, `composer bench` l'exécute.
