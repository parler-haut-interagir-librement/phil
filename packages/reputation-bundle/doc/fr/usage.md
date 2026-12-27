<!-- phil-dev source-sha256=907deee67d4824683e8aee1ccadf4d9692f424a6025ea777e0142d36ec01a31b -->
# Utilisation

## Reconnaître

`Recognitions` fait chaque changement :

```php
public function helpful(Answer $answer, Recognitions $recognitions): Response
{
    $this->denyAccessUnlessGranted('ANSWER_VIEW', $answer);
    $recognitions->recognize('helpful', $this->getUser()->getUserIdentifier(), $answer->authorId(), 'answer:'.$answer->id());

    return $this->redirectToRoute('app_answer', ['id' => $answer->id()]);
}
```

Prenez l'auteur dans vos propres données, jamais dans la requête, et vérifiez que le pair peut voir la contribution : le
bundle ne sait ni l'un ni l'autre. Se reconnaître soi-même lance `SelfRecognitionRefused`.

| Méthode | Ce qu'elle fait |
|---|---|
| `recognize()` | Consigne une reconnaissance, une fois par pair, sorte et contribution. |
| `retract()` | La retire, avec exactement ce qu'elle avait donné. |
| `markNotHelpful()`, `withdrawNotHelpful()` | Un signal privé à l'auteur, sans aucun point. |
| `correct()` | Corrige les points à la main, avec une raison d'au plus 500 caractères que le membre lit. Vérifiez le droit avant. Donnez-lui la clé de votre formulaire, `once`, et un double clic ne corrige qu'une fois. |
| `forget()` | Oublie un membre, et ce qu'il a donné aux autres. |

Appelez-le hors de votre propre transaction, ou après sa validation : à l'intérieur, le verrou est relâché et les
événements partent avant que votre transaction soit validée. `Reputation`, de la librairie, est aussi un service, pour
lire ; ses changements passent sans le verrou.

## Lire

`Standings::of($member)` donne les points depuis le cache, `Histories::of($member, $reader)` l'historique tel que ce
lecteur peut le voir. Montrez les points d'un membre aux autres seulement s'il l'a choisi.

## Les pages

| Route | Qui | Quoi |
|---|---|---|
| `phil_reputation_history` | Le membre connecté | Ses points, les règles, son historique et les signaux « pas utile ». |
| `phil_reputation_member` | Les modérateurs | Les points et l'historique d'un membre, et le formulaire qui les corrige. |
| `phil_reputation_serial_votes` | Les modérateurs | Les 100 derniers votes en série annulés. |

La page d'un membre s'ouvre pour tout identifiant que la librairie accepte, puisque le bundle ne connaît pas vos
membres : elle montre alors les points de départ.

Le voteur répond à deux attributs : `PHIL_REPUTATION_REVIEW`, et `PHIL_REPUTATION_CORRECT` sur l'identifiant d'un
membre. Les deux demandent le rôle `pages.moderator_role`, et personne ne corrige ses propres points. Un historique ne
nomme jamais les pairs.

## Données personnelles

La table garde qui a reconnu qui. Avec phil/privacy-bundle, l'export donne à un membre ce qu'il a reçu et ce qu'il a
donné, sans nommer personne d'autre. L'effacement supprime les deux : les points de ceux qu'il avait reconnus baissent
d'autant. Les corrections qu'il a faites comme modérateur restent, et nomment `[erased]`. Bloquez d'abord le compte :
une reconnaissance qu'il donne à l'instant même de son effacement peut lui survivre.

Quand une contribution est supprimée, ses reconnaissances restent au grand livre, cachées de l'historique.
