# JavaScript

## The controller

`assets/src/autosave_controller.js`, registered as `phil--forms-autosave-bundle--autosave`, runs on the form's tag,
where the option `autosave` puts it.

| Value | Default | |
|---|---|---|
| `key` | | The draft's key |
| `previousKeys` | `[]` | The keys the form had under the [replaced secrets](configuration.md#changing-the-secret), newest first |
| `version` | | The version of the form's structure |
| `ttl` | `604800` | Seconds a draft is kept |
| `debounce` | `800` | Milliseconds after the last change before a save; never under 100 |
| `serverDebounce` | `5000` | Milliseconds after the last save before the draft is sent to the server; never under 1,000 |
| `maxBytes` | `262144` | How large a draft is kept |
| `endpoint` | | The URL of the server's draft; none keeps drafts in the browser |
| `previousEndpoints` | `[]` | The URLs of the server's drafts under those keys |
| `csrf` | | The name of the CSRF cookie of the endpoint |
| `invalid` | `false` | The form comes back from an invalid submission |
| `labels` | English | The texts of the live region, the notice and its buttons |

When it connects, the controller forgets the drafts the server said were sent, reads the draft of its key, and, unless
the form comes back invalid, puts it back and shows the notice. With an endpoint, it then reads the server's draft: put
back when the browser had none and nothing was typed meanwhile; otherwise told as newer when it is another revision than
the one this browser read, holds other values, and is not a save of this page whose answer was lost. Each `input` or `change` saves once the typing stops; `submit` and
`pagehide` save at once. `submit` also drops the save waiting for the server, which the next change schedules again, and
tells the server the [revision sent](forms.md#submissions).

One save is on its way to the server at a time. One the server did not keep is told in the notice, and sent again when
the browser says the network is back, at the next change, or with the button `retry`.

Its actions are those of the notice's buttons:

| Action | |
|---|---|
| `discard` | Puts back the values the page was shown with, removes the draft, here and on the server; when either fails, the notice stays to try again |
| `dismiss` | Hides the notice; after a conflict, the values in the form replace the newer draft at the next save |
| `useServer` | Puts the newer draft of the server in the form |
| `retry` | Sends to the server at once the draft it did not keep |

It dispatches `phil--forms-autosave-bundle--autosave:restored`, with the fields put back in `detail.fields` — only those the
form still keeps, with the values they now have —, and
`phil--forms-autosave-bundle--autosave:discarded`, once the draft is deleted. Each field it changes receives a bubbling
`change` event.

## The status

The live region is the target `status`, `role="status"` and `aria-live="polite"`: it says each save, a restore, a
discard done or failed, a conflict, a save the server did not keep, a draft too large, or a browser that refuses
storage. The notice is the target `notice`, with its `message` and the buttons `useServer`, `retry`, `discard` and
`dismiss`, each shown only when it applies. The bundle's template and the kits' `AutosaveStatus` draw them; without them,
the controller adds its own at the top of the form. It adds the button `retry` to a notice that has none.

| The server | The notice says |
|---|---|
| Cannot be reached, or fails | `failed`: the text stays in this browser. When this browser did not keep it either, `failedUnkept` instead: to copy it before leaving the page |
| Answers `403` | `refused`: the person may be signed out |
| Kept another draft meanwhile | `conflict`, with the button `useServer` |
| Kept a draft of another version of the form | `otherVersion`: it cannot be shown here, and the text can only replace it |

A failure also gives `lastSaved`, the time of the last draft the server kept since the page was opened, `{time}`, in the
language of the page, with the date when it was another day.

A form that grows past `maxBytes` keeps the last draft saved below it, until it expires or the form is sent: the status
says `tooLargeKept`, that the draft before the latest changes is still there, or `tooLarge` when there is none that
could be put back. When the browser kept the draft and the server refuses its size, the status says `tooLargeServer`:
it is on this device only.

## The modules

| Module | |
|---|---|
| `lib/fields.js` | Which fields are kept, their values read and written back, two sets compared, editors mounted again |
| `lib/storage.js` | Drafts in local storage under `phil-autosave:<key>`, every access guarded; the cookies of sent forms |
| `lib/debounce.js` | A step run once the changes stop, flushed or cancelled |
| `lib/csrf.js` | A new token for each request that changes a draft, in a header and a cookie |
| `lib/server.js` | `DraftClient`: read, save by revision, discard; a failed request answered, never thrown |
| `lib/ui.js` | The English labels, the page's labels merged, the status and notice built when the template has none |

## Local storage

A draft is stored as `{"v": 1, "version", "savedAt", "expiresAt", "revision", "fields"}`. `expiresAt` is written with
each save, from the `ttl` of that moment: raising `ttl` later does not bring an expired draft back, and lowering it
applies at once. A draft kept by an earlier version receives its expiry the next time its form is opened. A private
window, blocked storage or a full quota leaves the form working without drafts, and the status says so. A draft of
another version, expired, dated more than a minute ahead, or that is no draft at all is removed when read.
