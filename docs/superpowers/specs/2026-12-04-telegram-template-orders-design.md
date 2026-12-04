# Telegram orders without AI — design

- Date: 2026-12-04
- Size: small change

## Intent

The Anthropic API is billed separately from the owner's Claude Pro plan, and the owner does not want to pay for it. The Telegram bot stays, but it reads orders written in a fixed template instead of free text, so it needs no AI and no API key.

## Goals

- `/menu` lists every product variant with a number, its price, and the option groups.
- A message in the template becomes the same draft the AI produced today. The draft reply, `OK`/`CANCEL`, numbered customer choices, and saving keep working unchanged.
- A wrong line gets a reply that names the line and the problem.

## Non-goals

- Free-text or Indonesian-language parsing.
- Backdated sales from the bot (use the website).
- Inline keyboard buttons.

## Anti-goals

- Any paid API or new dependency.
- Silently guessing: an unknown number, option, date, or payment method is an error, never a default.

## Template

```
/menu

PO
Name: Bu Ani
Pickup: 06-12 10:00
2x 1 Low
1x 6
Deposit: 50000 transfer
Note: no ice

SALE
Name: Bu Ani
2x 3
Pay: cash
Note: ...
```

- The first line is `PO` or `SALE`. Keywords are English (codebase rule) and case-insensitive.
- Item line: `<qty>x <menu number> [option name ...]`. An option name is matched case-insensitively within the variant's product option groups; an unnamed group uses its default.
- `/menu` numbers variants in product id, then variant id order. The draft reply shows product names, so the owner sees a shifted number before replying `OK`.
- `Pickup:` is `DD-MM` or `DD-MM-YYYY`, with an optional `HH:MM`, in Asia/Jakarta. `DD-MM` means the current year; write the year to order for next year. A pickup before today is an error, never rolled to next year. It is required for `PO`.
- `Deposit:` (PO only) is an amount plus an optional method `cash|transfer|qris`. Missing means 0.
- `Pay:` (SALE only) is `cash|transfer|qris|later`. `later` requires `Name:`. Missing means pay later.
- `Name:` is required for `PO`, optional for `SALE`. `Note:` is optional.
- The sale date is always now.

## Approaches

- **Template parser in place of the AI (chosen).** `OrderParser::parse()` reads the template and returns the existing draft array; the controller adds `/menu`. Smallest change; the controller's validation and saving stay.
- Keep AI as a fallback: rejected, it still needs a paid key.
- Inline keyboard buttons: rejected, the owner chose typed text.

## Decided

- Approach above, menu numbers (option B), English keywords.
- Remove `anthropic-ai/sdk`, `ANTHROPIC_API_KEY`, and the Anthropic steps in the README and `docs/DESIGN.md` (owner approved the dependency removal).

## Left to the builder

- Exact error wording and the help reply for an unrecognized message.
- Whether parse errors are returned as `ValidationException` (the controller already turns those into replies) or through the existing `unclear` field.
