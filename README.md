# Tawk.to Live Chat

Live chat for your customers through [tawk.to](https://www.tawk.to), in the
AdminBolt panel. Customers start a chat from their own panel, and
administrators see every conversation and ticket in theirs.

## What it adds

| Panel | Menu | |
| --- | --- | --- |
| Client | Support, **Live Chat** | Start a chat, see when you answer, and read the common questions you wrote |
| Reseller | **Live Chat** | The same page |
| Admin | Live Chat, **Overview** | Chats, missed chats, tickets and page visits, with the last 14 days as a chart |
| Admin | Live Chat, **Conversations** | Each chat with its status: open, answered, missed or ended |
| Admin | Live Chat, **Tickets** | Messages customers left for later |
| Admin | Live Chat, **Customer Page** | The introduction, hours and common questions customers see |
| Admin | Live Chat, **Chat Settings** | The connection to your tawk.to account |

It also puts a link to Live Chat under the customer's menu, which can be
switched off, and a notice above the admin pages while no property ID is set.

## Setting it up

1. In tawk.to, under Administration, Channels, Chat Widget, find the direct
   chat link: `tawk.to/chat/AAAA/BBBB`. Enter `AAAA` as the property ID and
   `BBBB` as the widget ID in **Chat Settings**.
2. To list conversations and tickets in the panel, add a webhook in tawk.to.
   Its address is your panel's, followed by `/plugin-webhooks/tawkto/events`.
   Choose all four events, then copy the webhook's secret key into the
   panel's form for this plugin (**Chat Settings**, **Set the secret key**).
   The panel has to be reachable from the internet.

The secret key is kept in one place only, the panel's own secret setting. A
key that version 1.1 kept in the plugin's data is no longer read: enter it
again after updating. Every call is checked against the key, must carry a
time within five minutes of the server's, and an exact repeat is answered and
ignored, so a captured call cannot be played back.

## Where the chat opens, and what that means

This plugin is a link plus an inbox. The chat opens on tawk.to's own page,
not inside the panel. The panel serves a plugin's page in a sandboxed frame,
and the tawk.to widget cannot draw itself there, so it cannot be embedded in
the Live Chat page. The administrator's pages list the conversations and
tickets tawk.to reports; to answer them, use tawk.to.

Because of that, tawk.to's secure mode is not available. Secure mode belongs
to the embedded widget (a hash of the visitor's email, made with the
property's API key, passed to the widget's script), and the direct chat link
accepts neither it nor a name or an email address. The chat is tagged with
the account's username instead. The customer can edit that tag, so treat it as
a hint and not as proof of who is writing. It can be switched off in the
settings, and the plugin never holds the property's API key.

## Missed chats

tawk.to's webhook has no "missed" status, so the plugin infers it:

- When the transcript arrives, a chat is **Answered** if an agent wrote at
  least one message in it and **Missed** if none did. An agent who joined and
  wrote nothing, or a visitor who left before anyone could write, counts as
  missed.
- Before the transcript, a chat is **Ended** once its end event arrived and
  **Open** until then.
- The end event can be lost. A chat with no transcript that started more than
  a day ago is shown as **Ended**.

## What it keeps

In the plugin's own data directory, readable only by the plugin:

- the latest 300 conversations: the visitor's name, email address and country,
  the start of the first message, and when it started and ended
- the latest 300 tickets: the number, subject, and the sender's name and email
  address
- the last ten visits to the Live Chat page, and counts for the last 14 days
- short fingerprints (a hash, not the event) of the last few minutes of
  webhook calls, to ignore repeats

Whole conversations stay in tawk.to. A conversation or ticket is deleted from
the panel after the number of days set in **Chat Settings** (90 by default;
0 keeps the latest 300 of each). Each list can be cleared from its page, and
**Delete stored visitor data** on Chat Settings removes all of the above at
once.

The data lives in the plugin's `var/data`, so it is part of the panel's server
backup and comes back with a restore. When the plugin is removed with
**Delete everything**, the panel deletes that directory and the data with it;
when its data is kept, the inbox is kept too and is expired by the same
setting. The inbox can be rebuilt only from new events, never from tawk.to, so
treat it as a convenient list and not as a record.

For your privacy policy: visitors who chat give tawk.to their name and email.
This panel lists a copy of the name, email address and country for the number
of days above, and the sender of a ticket in the same way.

## Development

```bash
composer install
composer test
```

## Licence

MIT.
