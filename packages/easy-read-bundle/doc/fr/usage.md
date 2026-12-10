<!-- phil-dev source-sha256=b2481ab2f46cc3f0b9db75139072b173aecdda5710768e88a4d5f5d7e8574875 -->
# Écrire et montrer les versions

Le bundle donne les formulaires et le gabarit ; les contrôleurs, les routes, les règles d'accès et la composition des
groupes de lecteurs restent à l'application. Les données de chaque formulaire sont prêtes pour une méthode de
`EasyRead`.

## Rédiger une version

`DraftType` demande le niveau, la langue, le public — à qui la version s'adresse — et les obstacles entre ces lecteurs
et la source, un par ligne, puis le texte. Les bornes de la bibliothèque sont vérifiées à l'envoi, chaque erreur sur
son champ.

```php
use Phil\EasyRead\Audience;
use Phil\EasyRead\ContentRef;
use Phil\EasyRead\EasyRead;
use Phil\EasyReadBundle\Infrastructure\Form\DraftType;

$form = $this->createForm(DraftType::class);
$form->handleRequest($request);

if ($form->isSubmitted() && $form->isValid()) {
    $data = $form->getData();
    $version = $easyRead->draft(
        $user->getUserIdentifier(),
        new ContentRef('page', (string) $page->getId()),
        EasyRead::fingerprint($page->getBody()),
        $data['level'],
        $data['locale'],
        new Audience($data['audience'], $data['barriers']),
        $data['text'],
    );
}
```

L'option `levels` restreint les niveaux offerts, comme `[Level::EasyRead]` ; `locales` remplace celles de la
configuration. L'identifiant d'un membre n'est jamais une adresse courriel : la bibliothèque la refuse.

`ReviseType` prend le texte actuel et donne le nouveau, pour `EasyRead::revise()`.

## Soumettre avec des justifications

`EasyRead::check()` donne ce que les règles trouvent encore. `JustificationsType` demande, pour chaque règle qui trouve
quelque chose, pourquoi c'est gardé ; ses données sont le tableau que prend `EasyRead::submit()` :

```php
$report = $easyRead->check($version->id);
$form = $this->createForm(JustificationsType::class, null, ['report' => $report]);
$form->handleRequest($request);

if ($form->isSubmitted() && $form->isValid()) {
    $easyRead->submit($version->id, $form->getData());
}
```

Un rapport propre donne un formulaire sans champ : le brouillon est soumis tel quel. Montrez les constats à côté du
formulaire, à partir de `$report->findingsOf($rule)`, chacun avec son paragraphe, sa phrase et son extrait.

## Relire

`ReviewType` demande si la personne qui relit approuve, et un commentaire, qu'exige un refus. L'application dit quel
rôle tient la personne : un réviseur, ou l'un des lecteurs à qui la version s'adresse.

```php
$form = $this->createForm(ReviewType::class);
$form->handleRequest($request);

if ($form->isSubmitted() && $form->isValid()) {
    $data = $form->getData();
    $easyRead->review($user->getUserIdentifier(), $version->id, ReviewerRole::Panel, $data['approved'], $data['comment']);
}
```

Une fois qu'un réviseur a approuvé, et, en facile à lire, autant de lecteurs que le demande `panel_approvals`, la
version est validée et remplace celle validée avant elle. Quand deux relectures valident en même temps deux versions de
la même place, la deuxième lève `ValidationConflict` : relisez la version et relisez-la une fois de plus. Pour garder
ensemble le remplacement et la validation, faites la relecture dans une transaction de la connexion.

## Montrer la version à côté de sa source

`phil_easy_read_current()` donne la version validée d'un contenu à un niveau dans une langue. Avec l'état de la source
tel que la page le montre — sa révision, ou `EasyRead::fingerprint()` de son texte —, elle ne donne rien quand la
version a été écrite à partir d'un état plus ancien : la source a changé depuis.

```twig
{% set easy = phil_easy_read_current('page', page.id, 'easy-read', app.request.locale, page.revision) %}
{% if easy is not null %}
    {{ include('@PhilEasyRead/version.html.twig', {version: easy, heading: 3}) }}
{% endif %}
```

Le gabarit écrit une `<section>` dans la langue de la version, son niveau en titre, le logo quand la version peut le
porter et que `twig.logo` est réglé, puis le texte, un paragraphe par bloc et une ligne par ligne, échappé. Remplacez-le
dans `templates/bundles/PhilEasyReadBundle/version.html.twig` pour changer le balisage.

## Les données d'un membre

Avec `phil/privacy-bundle`, l'export donne les versions que le membre a écrites, révisées, relues dans leur ronde en
cours ou retirées, sans nommer les autres membres ; l'effacement retire son nom des versions et de leurs relectures, et
garde les versions, dont le texte appartient au contenu. Quand un contenu est supprimé, appelez
`EasyRead::forgetContent()` : ses versions partent avec lui.
