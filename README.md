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
   Choose all four events, then copy the webhook's secret key into
   **Chat Settings**. The panel has to be reachable from the internet.

## Where the chat opens

On tawk.to's own page, not inside the panel. The panel isolates a plugin's
frame from everything around it, and the tawk.to widget cannot draw itself
there. For the same reason the customer's name and email address cannot be
filled in, and tawk.to's secure mode cannot be used. The chat is tagged with
the account's username instead, which the customer could change, so treat it
as a hint and not as proof.

## What it keeps

In the plugin's own data directory, readable only by the plugin:

- the latest 300 conversations: the visitor's name, email address and country,
  the start of the first message, and when it started and ended
- the latest 300 tickets: the number, subject, and the sender's name and email
  address
- the last ten visits to the Live Chat page, and counts for the last 14 days

Whole conversations stay in tawk.to. Each list can be cleared from its page.

## Development

```bash
composer install
composer test
```

## Licence

MIT.
