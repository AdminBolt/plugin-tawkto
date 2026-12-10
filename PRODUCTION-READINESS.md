# Tawk.to: what is left before production

Status: **needs finishing**. Assessed on `origin/main` (1.1.1) on 2026-12-10. Updated for 1.2.1.

The settings, the customer page, the admin Conversations and Tickets pages and the webhook all work, and webhook calls are HMAC-verified. But the product is thin: the chat itself opens on tawk.to's site, and the customer link is weak.

## Must do

- [ ] **Identify the customer securely.** The customer is identified only by an editable `?tags=<username>` (`src/Ui/LiveChatPage.php`). Use tawk.to's secure mode (a server-side hash of the visitor) and prefill name and email, so a customer cannot pose as another.
  Left open, re-checked for 1.2.1 (nothing built, so nothing half-working ships): tawk.to's secure mode (an HMAC of the visitor's email with the property's API key) only exists for the embedded widget, which cannot run inside the panel's sandboxed plugin frame. The direct chat link takes no hash, name or email, so there is nothing to sign or prefill. The README now says the tag is a hint, not proof. Closing it needs a panel UI that lets a plugin load a third-party widget, or tawk.to adding signed parameters to the direct link.
  Two more facts found for 1.2.1. (1) The client panel gives a plugin page no email: the signed viewer is `id`, `name` (the username), `username` and `role` (`app/FilamentClient/Pages/PluginPage.php`), so the identifier tawk.to hashes is not there; the client API's `account()->show()` would have to supply name and email, which needs that API permission approved. (2) An iframe page is served with `Content-Security-Policy: sandbox allow-scripts allow-forms` and no `allow-same-origin` (`PluginUiController`), so the widget script would run with an opaque origin, without cookies or storage, and could not keep a chat. To build it once the panel allows the widget: add a secret `api_key` setting, compute `hash_hmac('sha256', $email, $apiKey)` on the server only, hand `{name, email, hash}` to the page through a `data()` action, set `Tawk_API.visitor` before the embed script loads, and show the administrator a note while the key is empty.
- [x] **Decide the in-panel experience.** The chat opens on tawk.to's own page (`README.md`). Either embed the widget in the panel or state clearly in the listing that the plugin is a link plus an inbox.
  Done in 1.2.0: the widget cannot be embedded (see above), so the plugin is stated to be a link plus an inbox in `README.md` and in the manifest description that the store listing shows.
- [x] **Visitor data retention.** Visitor names, emails and countries and ticket sender emails (up to 300 each) are stored in plain JSON (`src/Inbox.php`) with no expiry beyond the cap and a manual "clear". Add an expiry setting and include the data in the plugin data policy.
  Done in 1.2.0: a retention setting (default 90 days, 0 keeps the latest 300), expiry on write and on read, a `Delete stored visitor data` action, and a privacy paragraph in `README.md`.
- [x] **Backup and removal.** The inbox data is not backed up and there is no purge on uninstall. Add a `backup`/`restore` step or document that the inbox is disposable, and wire "Delete everything" to remove it.
  Done in 1.2.0: the inbox is in `var/data`, which the server backup already takes and which "Delete everything" removes; no provision script is needed. Documented in `README.md`, plus the manual purge action.

## Should do

- [x] **Webhook replay.** There is no replay protection on the webhook. Reject events older than a few minutes or seen before.
  Done in 1.2.0: events must carry a time within five minutes, and an exact repeat is answered and ignored.
- [x] **One place for the webhook secret.** It lives in `settings.json` and in the panel's secret setting, with "last saved wins" (`src/Settings.php`). Keep only the panel secret.
  Done in 1.2.0: only the panel's secret setting is read; the plugin's own copy is gone. A key an older version stored must be entered again, and the settings page says so.
- [x] **Locking.** `Activity::opened` is not locked, unlike `Inbox`. Lock it.
  Done in 1.2.0: `Activity` reads and writes under a lock, on a store read afresh (this also fixes lost updates from a cached store).
- [x] **Missed chats.** The "missed" status is inferred from the transcript, and a lost end event counts as ended after 24 hours. Document it or use tawk.to's own status if available.
  Done in 1.2.0: tawk.to's webhook has no status, so the inference is documented in `Inbox::status()` and `README.md`.
- [x] **Tests.** About 20 tests. Add tests for the ticket webhook route.
  Done in 1.2.0: tests for the ticket route (signature, no id, truncation, no body stored), replay, retention, purge, the secret and visit counting.

## Shared with every plugin

- [ ] `plugin.json` asks for `panel >=1.9.9` and `sdk ^1.0.10`. Confirm the panel release that ships the plugin system and publish SDK 1.0.10 as a GitHub release.
  SDK half done: SDK 1.0.10 is published as a GitHub release (https://github.com/AdminBolt/plugin-sdk/releases/tag/1.0.10). Left open: the panel version is still to be confirmed by the release owner.
