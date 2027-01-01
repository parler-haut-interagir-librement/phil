<!-- phil-dev source-sha256=117fcb6065f664047f3c7aade97df0044db72558bf6b7c563e5c5dd783f0d377 -->
# Console

## phil:legal-notices:check

```sh
bin/console phil:legal-notices:check
```

Liste, une ligne chacun, ce qui manque aux documents publics : un champ de l'identité qu'un document exige
(`missing_field`), un corps que le moteur de rendu refuse (`unreadable_body`), un espace réservé sans valeur
(`unknown_placeholder`). Elle se termine avec le code `1` s'il y en a au moins un, pour qu'un déploiement s'y arrête.

Elle note aussi chaque valeur d'aujourd'hui que montre une version remplacée ou retirée (`unfrozen_placeholder`), ce qui
ne change pas son code de sortie.

## phil:legal-notices:freeze

```sh
bin/console phil:legal-notices:freeze privacy_policy 2
```

Écrit les valeurs que les paramètres d'une version ont aujourd'hui, sous la forme des `values` à coller sous cette
version dans la configuration. Elle ne modifie aucun fichier. Lancez-la pour chaque version avant de changer l'éditeur,
une durée de conservation ou le nom d'une catégorie de témoins ; les valeurs que la version garde déjà restent. Ce qui a
déjà changé s'écrit à la main.

```yaml
# privacy_policy, version 2
values:
    en:
        publisher_name: "Example Inc."
        retention.R-001: "2 years"
```

## phil:legal-notices:announce

```sh
bin/console phil:legal-notices:announce --days=1
```

Distribue `Phil\LegalNotices\Event\DocumentPublished` pour chaque version dont la date de publication tombe dans les
`--days` derniers jours, de 1 à 366, et l'affiche. Elle ne garde rien : lancée une fois par jour par un planificateur,
elle annonce chaque version une seule fois. Un écouteur prévient les membres, vide un cache ou enregistre le
changement.

```php
#[AsEventListener]
public function __invoke(DocumentPublished $event): void
{
    $this->bus->dispatch(new TellMembers($event->type, $event->version));
}
```
