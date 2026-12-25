<!-- phil-dev source-sha256=03d2848389288bd2eb8bd4c5f95ec28023c7840254297439fb64b9b9074cad82 -->
# Points d'extension

La bibliothèque a trois ports, tous des interfaces de `Phil\ErrorTracking\Contract`. Leurs adaptateurs appartiennent à
l'application ; `phil/error-tracking-bundle` en fournit un de chaque.

## `ErrorStore`

L'endroit où sont gardés les groupes et leurs événements.

```php
interface ErrorStore
{
    public function find(string $fingerprint): ?ErrorGroup;

    public function save(ErrorGroup $group, ?ErrorEvent $event = null): void;

    public function addEvent(ErrorGroup $group, ErrorEvent $event): bool;

    public function saveStatus(ErrorGroup $group): void;
}
```

- `find()` répond `null` pour une empreinte jamais vue.
- `save()` écrit le groupe en entier, créé ou remplacé, et garde l'événement avec lui quand il en reçoit un. Le traqueur
  l'appelle pour le premier événement d'un groupe. Un magasin peut garder un nombre borné d'événements par groupe, en
  retirant les plus anciens.
- `addEvent()` compte un événement de plus d'un groupe connu et le garde. Elle ajoute un au compte que tient le magasin,
  avance le dernier instant et la dernière version vus, et ne touche pas au statut, sauf si l'événement ramène le
  groupe, ce que dit `ErrorGroup::regressesOn()`, et que le groupe est encore résolu dans le magasin : il régresse
  alors, et la méthode répond `true`. De deux événements simultanés, un seul reçoit `true`, et une seule alerte part.
- `saveStatus()` écrit le statut et la version sur laquelle le groupe a été résolu, et rien d'autre. Une page
  d'administration l'appelle quand elle résout, ignore ou rouvre un groupe.
- Tout ce que reçoit un magasin est passé par l'assainisseur. `ErrorEvent::toArray()` donne les valeurs simples à
  écrire et `ErrorEvent::fromArray()` les relit.
- Une capture et une page d'administration peuvent lire le même groupe en même temps. Chacune écrit ses propres
  colonnes, dans une instruction qui part de ce que tient le magasin : un groupe résolu pendant une capture reste résolu.

## `CaptureThrottle`

Borne les événements d'une clé (l'empreinte) dans un intervalle de temps : voir
[Échantillonnage et limitation](sampling-and-throttling.md).

## `GroupAlerter`

Apprend un premier événement et une régression, avec le groupe tel qu'il a été enregistré :

```php
interface GroupAlerter
{
    public function alert(ErrorGroup $group, Occurrence $occurrence): void;
}
```

Un alerteur qui envoie un message de clavardage ou un courriel gagne à le mettre en file d'attente plutôt qu'à
l'envoyer dans la requête qui a échoué. Il nomme le groupe par son titre, son coupable et son empreinte ; l'événement
lui-même, même assaini, reste dans le magasin.
