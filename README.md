# Tawk.to Live Chat

The [tawk.to](https://www.tawk.to) chat widget, in the AdminBolt customer
panel, with the customer already introduced to whoever answers.

An operator pastes two identifiers into the plugin's settings. Customers get a
**Live Chat** page in their own panel and a line under their navigation that
points at it. The agent who picks the conversation up already knows who they
are talking to, because the panel told tawk.to rather than asking the customer
to type it in.

- **Configured from the admin panel.** The property ID, widget ID and API key
  are set on the plugin's own page, under Plugins - Tawk.to. The API key field
  is write-only: it is never sent back to the page, and leaving it blank keeps
  the one already stored.
- **Shown to the end user.** A Live Chat page in the client panel, and a link
  to it under the customer's navigation on every other page.
- **The customer is already known.** Their name and email address come from
  the panel's signed viewer envelope, never from the browser.
- **Optionally proven.** With an API key the plugin signs each address with
  tawk.to's secure mode, so an agent can trust that the person in the chat is
  the account holder.
- **Checkable.** One button on the admin page asks tawk.to whether the two
  identifiers name a property that exists, which is the one thing an operator
  cannot tell by reading the settings back.

## Settings

Set them on the plugin's admin page, under Plugins - Tawk.to.

| Setting | |
| --- | --- |
| Property ID | The `AAAA` in the `embed.tawk.to/AAAA/BBBB` line of your widget code, under Administration - Chat Widget in tawk.to. |
| Widget ID | The `BBBB` half. `default` unless you made a second widget on the property. |
| API key for secure mode | Optional, from Administration - Property Settings. Write-only in the panel. |
| Tell tawk.to who the customer is | On by default. Off means every chat starts anonymous. |
| How the chat opens | Maximised on load, left as a closed bubble, or drawn inline for a widget set to Inline in tawk.to. |
| Link to live chat from the sidebar | On by default. |

Secure mode has two halves. This plugin signs the customer's email address
with the API key; tawk.to only checks that signature once Secure Mode is
switched on in the property's own settings. Turn on one without the other and
chat still works, it is just not verified.

### Why the form is on the plugin's page

It should not be. The SDK's answer to configuration is the manifest's
`settings` block: the panel renders the form, encrypts what is typed into it
and hands it back through `runtime.json`, which is the right home for a
credential. This plugin still declares its settings there.

What the panel does today is write those settings at their declared defaults
and offer nothing to change them with, and a `secret` has no default by rule.
So the API key that turns secure mode on could never be set at all. Until the
panel grows that form, the plugin carries its own.

The rule between the two is that the saved value wins and the manifest default
sits underneath it. The plugin keeps what was saved in its own directory,
alongside the `runtime.json` that already holds a live panel API secret, in a
file only the plugin's own system user can read.

## What it draws

| Where | What |
| --- | --- |
| Client, **Support - Live Chat** | The widget, loaded with the customer's identity already applied. |
| Client, under the navigation | One line linking to that page. |
| Admin, **Plugins - Tawk.to** | The settings form, what is connected, whether tawk.to answered, and the last ten customers to open the page. |
| Admin, above every page | A warning, only while no property ID is set. |

## Why the chat page is a frame

Almost every plugin page should be declarative: the plugin describes the page
and the panel draws it with its own components, so it matches the panel, keeps
the operator's theme, and has no markup to escape.

A chat widget is a third-party script, and there is no declarative way to say
"load this script" - deliberately, because a panel that let a plugin put a
script on its own pages would not be a boundary at all. So the Live Chat page
is the other kind: a small built front end the panel serves in a sandboxed
frame, off the panel's origin, with no session cookie and no access to the
panel's DOM.

The front end is a shell. It asks the plugin for one answer and applies it:
which widget to load, and who the panel says is looking. The API key is never
part of that answer; the only thing derived from it that reaches the browser
is one visitor's signature.

For the same reason the widget cannot follow a customer onto every panel page.
That would need a script in the panel's own document head, which no slot can
put there. A [slot](https://github.com/AdminBolt/plugin-sdk/blob/main/docs/slots.md)
carries a description, not markup, so what the sidebar gets is a link.

## What it keeps

Who opened the chat page, when, and the last ten of them, in the plugin's own
store. Not the conversations, which are tawk.to's. The list is clearable from
the admin page; the counts stay.

The one thing cached per account is the contact email address, for a day, so
that opening chat does not cost an API call to the panel every time.

## Run it locally

```bash
composer install
composer test
```

The SDK is resolved from Packagist. To develop against a checkout of it
sitting beside this plugin:

```bash
composer config --json repositories.sdk \
  '{"type":"path","url":"../../../plugin-sdk","options":{"symlink":true}}'
```

The tests stand the whole plugin up without a panel or a browser: the pages
are functions of a signed envelope, and the one call this plugin makes outside
the panel goes through the SDK's transport, so a fake HTTP client sees it.

## If the widget does not appear

The frame loads `embed.tawk.to`, and the widget then talks to tawk.to's own
hosts. A panel served under a strict content security policy has to allow
those, or the page will say the chat window could not load and offer the
customer tawk.to's own chat URL instead.

## Licence

MIT.
