<!-- phil-dev source-sha256=6b6a5db1c29d1cd943b85b113f79f7e1a8d0733dcc820f31a1714e5a469b13aa -->
# Profils

Un membre a un seul profil. `Profiles` le modifie ; `ProfilePages` le lit pour un lecteur. L'application vérifie que le
membre qui agit est le membre du profil, ou un modérateur : le bundle ne lit jamais la sécurité de la requête.

## Audiences

La page et chacune de ses parties — les pronoms, la bio, les liens, chaque champ — ont une audience :

| Audience | Qui la voit |
|---|---|
| `public` | Tout le monde, visiteurs non connectés compris. |
| `members` | Les membres connectés. |
| `only_me` | Le membre seul. |

Une partie est montrée quand la page et la partie admettent toutes deux le lecteur. La page d'un nouveau profil est
`members`, sauf si `create()` reçoit une autre audience ; ses parties commencent à `only_me`, et le membre ouvre celles
qu'il veut. Un changement sans audience garde celle de la partie.

Un lecteur est un `Viewer`, construit par l'application à partir de sa propre sécurité :

```php
use Phil\ProfilesBundle\Domain\ValueObject\Viewer;

Viewer::visitor();            // not signed in
Viewer::member('member-42');  // a signed-in member
Viewer::moderator('mod-3');   // a member who moderates
```

Un modérateur ouvre toutes les pages, y compris une page `only_me`, et lit les parties réglées à `public` ou à
`members` ; une partie réglée à `only_me` reste celle du membre seul. Le membre voit toujours tout son profil, et
`ProfileView::$own` indique à la page qu'elle est la sienne.

## Les parties

```php
$profiles->create('member-17', 'Ana Lopes', Audience::Public);
$profiles->rename('member-17', 'Ana L.');
$profiles->changeAudience('member-17', Audience::Members);   // hidden from visitors
$profiles->changePronouns('member-17', 'she/her', Audience::Public);
$profiles->changeBio('member-17', "Teacher.\nBoard games on Fridays.", Audience::Members);
$profiles->changeLinks('member-17', ['https://blog.example/', 'https://social.example/@ana'], Audience::Public);
```

| Partie | Règle |
|---|---|
| Nom affiché | De 1 à 80 caractères sur une ligne ; toujours montré avec la page. |
| Pronoms | De 1 à 40 caractères sur une ligne, dans une partie à part ; null ou un blanc les retire. |
| Bio | Texte brut de 1 à 5 000 octets, sauts de ligne conservés ; null ou un blanc la retire. L'application en produit le rendu comme du texte. |
| Liens | Jusqu'à dix adresses Web lues par `phil/url`, gardées sous forme canonique, sans doublon, dans l'ordre du membre. Un lien conservé garde sa vérification. |

`create()` refuse un profil déjà là avec `ProfileExists` ; un changement visant un membre sans profil lève
`ProfileNotFound`. Une valeur qui enfreint une règle lève `InvalidProfile`.

## Les champs

L'application déclare les champs sous `fields` ; un membre donne à chacun une valeur et une audience :

```php
$profiles->changeField('member-17', 'city', 'Laval');                    // the field's default audience
$profiles->changeField('member-17', 'city', 'Laval', Audience::Public);  // an audience of its own
$profiles->changeField('member-17', 'city', null);                       // erased
```

Sans audience, une valeur garde celle qu'elle a, ou prend celle par défaut de la définition. Une valeur nulle ou vide
efface le contenu et garde l'audience choisie : une valeur donnée plus tard n'est pas montrée à plus de gens. Un champ
effacé n'est pas montré, et `export()` le donne avec une valeur vide. Un champ que l'application ne déclare pas est
refusé. Une valeur dont le champ n'est plus déclaré reste dans sa table mais n'est plus montrée.

| Type | Valeur |
|---|---|
| `line` | Texte sur une ligne, jusqu'à `max_length` caractères. |
| `text` | Texte de plusieurs lignes, jusqu'à `max_length` octets. |
| `url` | Une adresse Web, `http` ou `https`, sur un hôte public, lue par `phil/url` et gardée sous forme canonique, 255 caractères au plus. |
| `choice` | Une des `choices`, comparée exactement. |

## La page

```php
$view = $pages->view('member-17', Viewer::member('member-42'));
```

`view()` retourne un `ProfileView` — le nom, les pronoms et la bio quand ils sont montrés, les liens montrés avec le
moment de leur vérification, les champs montrés dans l'ordre où l'application les déclare — ou null quand il n'y a
rien pour le lecteur : aucun profil, une page dont l'audience ne l'admet pas, ou un propriétaire qui la lui cache. Le
dernier cas se lit exactement comme le premier : un lecteur n'apprend jamais qu'il est bloqué.

## L'annuaire

La page d'un membre apparaît dans l'annuaire dès qu'il l'y inscrit :

```php
$profiles->list('member-17', true);

$entries = $pages->directory(Viewer::member('member-42'), ['city' => 'laval', 'level' => 'expert'], limit: 20, offset: 0);
```

L'annuaire contient les profils inscrits dont la page admet le lecteur, triés par nom sans tenir compte de la casse,
puis par membre. Chaque `DirectoryEntry` donne le membre, le nom et les pronoms quand ils sont montrés au lecteur.

- Un filtre nomme un champ déclaré `filterable` — une ligne ou un choix — et sa valeur est vérifiée par le champ, puis
  comparée en entier et sans tenir compte de la casse. Un profil correspond seulement quand l'audience de cette valeur
  admet le lecteur : un filtre ne révèle jamais une valeur que le lecteur ne pourrait pas lire.
  Les deux façons d'écrire une lettre accentuée en Unicode sont la même valeur.
- Cinq filtres au plus, et de 1 à 100 lignes par page.
- Un profil que son propriétaire cache au lecteur est écarté de la page, qui peut alors compter moins de lignes que
  demandé.

## Les données structurées

`personJsonLd()` donne le schema.org `Person` d'une page qu'un visiteur ouvre, pour un script JSON-LD de sa page : le
nom, l'adresse donnée, la bio quand elle est publique, et dans `sameAs` les liens publics dont on a constaté le renvoi.
Elle retourne null pour une page qu'un visiteur n'ouvre pas.

```php
$person = $pages->personJsonLd('member-17', Url::fromString('https://example.org/members/member-17'));
```

## L'historique des noms

Chaque changement de nom garde le nom quitté, avec son moment, jusqu'à `name_history` noms par membre, le plus ancien
oublié en premier. Un modérateur les lit, le plus récent en premier :

```php
$changes = $pages->nameHistory('member-17', Viewer::moderator('mod-3'), limit: 20);
```

Tout autre lecteur est refusé avec `ActionNotAllowed`. Un changement vers le même nom ne garde rien.

## Export

```php
$data = $profiles->export('member-17');
```

`export()` donne tout ce que le membre a écrit, quelle qu'en soit l'audience : `profile` (null sans profil), `fields`, y
compris les champs que l'application ne déclare plus, et `previous_names`, les noms qu'il a quittés.

## Effacement

```php
$profiles->erase('member-17');
```

`erase()` supprime le profil, ses champs et son historique de noms, puis envoie `ProfileErased`. Un membre sans profil
est effacé sans erreur ni événement.
Les trois sont supprimés dans une seule transaction : un effacement qui échoue laisse le profil entier. L'événement part
une fois celle-ci validée : si un écouteur échoue, l'effacement reste fait et l'événement n'est pas renvoyé. Les champs
et les noms qu'un effacement interrompu avant la 0.5 a laissés sans profil sont supprimés par le suivant.

Quand phil/privacy-bundle est installé, `ProfilesPrivacy` exporte et efface le membre dans ses demandes d'accès et
d'effacement, comme module `profiles`, sans rien configurer.
