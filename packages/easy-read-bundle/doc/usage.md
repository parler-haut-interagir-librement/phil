# Writing and showing versions

The bundle gives the forms and the template; the controllers, the routes, the access rules and who belongs to a panel
of readers stay with the application. Each form's data is ready for one method of `EasyRead`.

## Drafting a version

`DraftType` asks for the level, the locale, the audience — who the version is written for — and the barriers between
them and the source, one per line, then the text. The bounds of the library are checked on submission, each error on
its field.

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

The option `levels` narrows the levels offered, such as `[Level::EasyRead]`; `locales` replaces those of the
configuration. A member's identifier is never an email address: the library refuses one.

`ReviseType` takes the current text and gives the new one, for `EasyRead::revise()`.

## Submitting with justifications

`EasyRead::check()` gives what the rules still find. `JustificationsType` asks, for each rule that finds something, why
it stays; its data is the array `EasyRead::submit()` takes:

```php
$report = $easyRead->check($version->id);
$form = $this->createForm(JustificationsType::class, null, ['report' => $report]);
$form->handleRequest($request);

if ($form->isSubmitted() && $form->isValid()) {
    $easyRead->submit($version->id, $form->getData());
}
```

A clean report gives a form without fields: the draft is submitted as it is. Show the findings beside the form, from
`$report->findingsOf($rule)`, each with its paragraph, its sentence and its excerpt.

## Reviewing

`ReviewType` asks whether the reviewer approves and for a comment, which a rejection requires. The application says
which role the reviewer holds: an editor, or one of the readers the version is written for.

```php
$form = $this->createForm(ReviewType::class);
$form->handleRequest($request);

if ($form->isSubmitted() && $form->isValid()) {
    $data = $form->getData();
    $easyRead->review($user->getUserIdentifier(), $version->id, ReviewerRole::Panel, $data['approved'], $data['comment']);
}
```

Once an editor approved, and, for easy read, as many readers as `panel_approvals` asks, the version is validated and
supersedes the one validated before. When two reviews validate two versions of the same slot at once, the second
throws `ValidationConflict`: read the version again and review it once more. To keep the supersession and the
validation together, run the review in a transaction of the connection.

## Showing the version beside its source

`phil_easy_read_current()` gives the validated version of a content item at a level in a locale. Given the state of the
source as the page shows it — its revision, or `EasyRead::fingerprint()` of its text —, it gives nothing when the
version was written from an older state: the source changed since.

```twig
{% set easy = phil_easy_read_current('page', page.id, 'easy-read', app.request.locale, page.revision) %}
{% if easy is not null %}
    {{ include('@PhilEasyRead/version.html.twig', {version: easy, heading: 3}) }}
{% endif %}
```

The template writes a `<section>` in the version's language, its level as the heading, the logo when the version may
carry it and `twig.logo` is set, then the text, one paragraph per block and one line per line, escaped. Override it in
`templates/bundles/PhilEasyReadBundle/version.html.twig` to change the markup.

## A member's data

With `phil/privacy-bundle`, the export gives the versions the member wrote, revised, reviewed in their current round or
withdrew, without naming the other members; the erasure takes their name off the versions and their reviews, and keeps
the versions, whose text belongs to the content item. When a content item is deleted, call
`EasyRead::forgetContent()`: its versions go with it.
