<!-- phil-dev source-sha256=3e7a6e53fccd252afbd86f68cf6cdbc665ebf2f39d13f61c6f22e1d819b0180a -->
# Demandes d'accès et d'effacement

Une mention garde le nom, l'adresse et quelques mots de quelqu'un qui n'a pas de compte sur le site. Avec
`phil/privacy-bundle` 0.6.4 ou plus récent installé, `WebmentionPrivacy` prend part aux demandes d'accès et
d'effacement comme le module `webmention`, sans rien à configurer.

## Les mentions de qui

Une personne n'est connue ici que par l'adresse de ses pages. Les mentions de `https://host.example/~ada` sont celles
dont l'auteur ou la source est à cette adresse ou en dessous : `/~ada/notes/1`, jamais `/~adam`. Le schéma est ignoré,
un sous-domaine est une autre adresse, et une adresse avec une requête, comme `/?author=3`, ne couvre qu'elle-même.

Par défaut, l'identifiant de la demande est cette adresse, et tout autre identifiant n'a aucune mention. Une application
qui garde les sites de ses membres écrit un `MentionSubjects` :

```php
use Phil\Url\Url;
use Phil\WebmentionBundle\Application\Contract\MentionSubjects;

final readonly class MemberSites implements MentionSubjects
{
    public function __construct(private Members $members)
    {
    }

    public function addressesOf(string $subject): array
    {
        return array_map(Url::fromString(...), $this->members->verifiedSitesOf($subject));
    }
}
```

```yaml
phil_webmention:
    privacy:
        subjects: App\Privacy\MemberSites
```

**Une adresse est une affirmation** : vérifiez que la personne la tient avant de répondre. Sur un hôte partagé, donnez
sa page, pas l'hôte : `https://host.example/` couvre tous ceux qui y écrivent.

## Ce que fait une demande

| Demande | Réponse |
|---|---|
| Accès | `mentions` : la source, la cible, le genre, l'auteur, l'extrait et les dates de chacune ; ni son statut, ni ce qu'un modérateur a décidé |
| Effacement | Les lignes sont supprimées, quel que soit leur statut, et avec elles les commentaires que les réponses sont devenues ; le rapport dit `phil_webmention_mentions`, supprimé |

La même source peut renvoyer sa mention après l'effacement. Quand elle ne doit jamais être montrée, refusez la mention
au lieu de l'effacer.

Sans `phil/privacy-bundle`, construisez `new AuthorMentions($store, $mentions)`, et appelez `of()` ou `forget()` avec
les adresses.
