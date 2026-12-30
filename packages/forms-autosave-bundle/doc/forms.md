# Forms

## The option `autosave`

The bundle adds the option `autosave` to every form type.

On a root form, `true` or an array turns drafts on:

```php
$builder = $this->createForm(PostType::class, $post, ['autosave' => true]);
$builder = $this->createForm(PostType::class, $post, ['autosave' => ['subject' => $chapter->slug, 'server' => false]]);
```

| Key | Default | |
|---|---|---|
| `subject` | `null` | The record the form edits, part of the key: `null` reads `getId()` of the form's data, `false` takes none, a text, a number, a `Stringable` or a closure that receives the form's initial data and returns one of them |
| `server` | `true` | `false` keeps this form's drafts in the browser even with the server store on |

The form's tag then carries the controller `phil--forms-autosave-bundle--autosave` and its values: the key, the version
of the structure, `ttl`, `debounce`, `max_bytes`, the labels, `invalid` after an invalid submission, and, with the
server store and a signed-in user, the URL of the draft and the name of its CSRF cookie. A `data-controller` the form
already has is kept.

On a field, `false` keeps it out of drafts and `true` puts it in, even when it is hidden:

```php
$builder
    ->add('notes', TextareaType::class)
    ->add('bankAccount', TextType::class, ['autosave' => false])   // never kept
    ->add('position', HiddenType::class, ['autosave' => true]);    // kept, though hidden
```

The field gets `data-phil-autosave="off"` or `data-phil-autosave="on"`. In a template, the same attribute on a field
or on an element around it decides for the fields inside, the nearest one winning.

On a group, a form inside the form, `false` keeps out every field it holds, except one, or a group, that says `true`.
Each field carries its own mark, so the template may render them one by one.

## Keys

A key is 32 URL-safe characters of a SHA-256 hash keyed with the configured secret, of the form's type and name, its
subject and its user. Two records edited with the same form have two drafts; two users on one browser have two drafts;
and the key tells nothing of any of them. The user is the identifier `DraftOwner` gives, null for a visitor.

A new secret gives new keys. With the old one in [`previous_secrets`](configuration.md#changing-the-secret), the form
also names the keys it had: the controller finds the draft kept under one of them, and keeps it under the current key.

## The structure version

A draft is put back only into the structure it was taken from: the version is a hash of the path and type of each
field. Adding, removing, renaming or retyping a field gives a new version, and older drafts are dropped. A collection
counts by the type of its entries, so adding an entry keeps the version.

## The fields kept

The controller keeps every named, enabled field of the form except:

- passwords, files and buttons;
- CSRF tokens: a name `_token`, ending in `[_token]`, or `_csrf_token`;
- fields whose `autocomplete` names a payment card (`cc-…`), a password or a one-time code;
- hidden fields, unless marked `on` or read by an editor;
- fields marked `off`, on themselves or around them.

The field of `phil/block-editor-bundle`, a hidden input holding a UJO (Universal JSON Output) document, is given
`data-phil-autosave-remount`: it is kept unless it is marked `off`, and when a draft is restored, its editor is mounted
again so that it reads the restored document.

**Keep consent boxes out of drafts.** The structure version does not read labels: a draft would check again a box whose
text has changed since, and consent must be given to the text shown.

```php
$builder->add('consent', CheckboxType::class, ['autosave' => false]);
```

## Submissions

A submitted form is kept in the request. When the response leaves, if the form is still valid — after the errors the
application added itself, if any — and the response is no error, `4xx` or `5xx`, its key is set in the cookie
`phil_forms_autosave_done` and its server copy is deleted. The controller reads the cookie on the next page it runs on,
forgets those drafts, and deletes the cookie. An invalid submission keeps the draft, and the page shows the submitted
values rather than the draft. An error keeps it too, as the application may have kept nothing of the form.

Only the draft that left with the form is deleted on the server. On `submit`, the controller drops the save still
waiting for the server and names the revision it holds in the cookie `phil_forms_autosave_sent_<key>`, kept a minute. A
draft at another revision, saved from another tab or device, stays and is offered the next time the form is shown. So
does the draft of a form sent without that cookie, by a script that calls `form.submit()`, which fires no `submit`
event.

A save may be on its way when the form is sent. The controller gives each save a name, a random text the server keeps
with the draft, and adds to the cookie that of the save it has no answer to: the draft of that save is deleted too. Only
a save the server treats after it answered the form still leaves a draft, until it is discarded or expires. The browser's own copy, one per
form for all its tabs, is always forgotten.
