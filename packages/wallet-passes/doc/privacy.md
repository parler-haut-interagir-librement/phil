# Privacy and limits

## What goes to whom

The library keeps nothing.

| To | What |
|---|---|
| Apple | The push token of the device, and an empty notification. The pass goes from your server to the phone. |
| Google | All that is on the class and the object, the message of the barcode included. The name of the holder only if you give it. |

A person may also share the passes between their own devices through iCloud or their Google account: that is their
choice.

## Exporting

For a person who asks for their data, give the passes, the wallet of each and the dates. Neither the push token nor the
identifier of the device is shown in clear: say how many devices.

## Erasing

- **Apple**: delete the registrations and the devices. A file already on a phone cannot be erased from afar.
- **Google**: there is no deletion. Call `putObject()` with the same identifiers, without the name, and with
  `ObjectState::Inactive`. `setState()` alone would leave the name there.

A ticket that was sold may stay valid after that: it is for the application to decide.

## Limits

- A phone without a network may show an old ticket. **The door decides**, never the pass.
- `sharingProhibited` removes the share button, but prevents neither a copy nor a screen capture.
- A notification of Apple may be lost: the phone also asks from time to time.
- A new account at Google is in demo mode, for its test accounts only.
- The package has not been tried on a phone yet.

| What | At most |
|---|---|
| An image | 1 MiB |
| A `.pkpass` file | 5 MiB |
| The message of a barcode | 512 bytes |
| The languages of a text | 10 |
| A text | 4,096 characters |
| The serial number | 64 characters |
| The link of Google | 1,800 characters |
