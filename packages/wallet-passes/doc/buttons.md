# Showing the buttons

The package shows nothing: this is what the application's page needs to serve everyone.

## The buttons

- Take the official buttons of Apple and of Google, in the language of the page. Neither redraw nor animate them: both
  companies ask so. The package does not ship them.
- Give each an alternative text: "Add to Apple Wallet", "Add to Google Wallet", in the language of
  the page.
- Make the Google button 48 density-independent pixels high at least, with 8 around it.
- Show both buttons, always: do not guess the phone. Someone may buy on a computer for a phone, or for someone else.

## Beside the buttons

- Keep the ticket in PDF or on a page. A wallet is never the only way in.
- Write the state of the ticket in words, never by color alone.
- Beside the Google button, say that Google keeps the pass on its servers.

## In the pass

- `description` is what VoiceOver says of the pass: name the event, not "pass".
- Give each barcode its text under it, `altText`: it can be read aloud or typed when the reader fails.
- Give each image of Google its description, which TalkBack says.
- The colors are refused below a contrast of 4.5:1.
