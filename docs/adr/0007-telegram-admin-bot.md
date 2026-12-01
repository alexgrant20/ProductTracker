# ADR-0007: Telegram bot for the admin to record orders

- Status: Accepted
- Date: 2026-12-01

## Context

The owner sometimes cannot open the website but still needs to record pre-orders and sales from a phone chat.

## Decision

- **Telegram**, not WhatsApp: no business verification, no per-message fees, a bot token from @BotFather is enough.
- **Webhook mode** (`POST /telegram/webhook`) so it runs on shared hosting (Rumahweb). Requests must carry the `X-Telegram-Bot-Api-Secret-Token` secret and come from a Telegram user ID listed in `TELEGRAM_ADMIN_IDS`; anything else is ignored.
- **Free-text messages parsed by Claude Haiku 5.5** (`claude-haiku-5-5`) through the official `anthropic-ai/sdk` with structured outputs. The model only fills a JSON draft; it never writes to the database. Product IDs, customers, deposits and dates are validated by the app's existing rules (`PreOrder::place()`, `Sale::checkout()`).
- **Confirm before save:** the bot replies with a summary of the draft; nothing is stored until the admin replies `OK`. `CANCEL` (or 15 minutes) discards the draft. Drafts live in the Laravel cache per chat; no new table.
- **Customer matching in code:** exact name match uses that customer; several close matches make the bot ask the admin to pick a number; no match creates a new customer on `OK` (marked "new customer" in the summary).
- **Scope v1:** create pre-orders and sales only. Pickup, settlement, cancellation and reports stay on the website.
- The admin may type in Indonesian; bot replies are in English like the rest of the UI.

## Consequences

- One new Composer dependency (`anthropic-ai/sdk`) and an Anthropic API key with billing; cost is small at bakery volume (Haiku 5.5: $0.10 / $0.50 per 1M tokens).
- Order text, including customer names, is sent to the Anthropic API.
- The bot only works once the app is deployed on HTTPS.
- Wrong parses cannot reach the database without the admin's `OK`.

## Rejected alternatives

WhatsApp Cloud API (business verification, separate number, fees), unofficial WhatsApp libraries (ban risk), Gemini free tier (prompts may be used by Google and read by human reviewers), fixed command syntax (admin must memorise formats and product codes).
