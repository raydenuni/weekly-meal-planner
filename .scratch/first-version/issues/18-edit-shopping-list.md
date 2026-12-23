# 18: Edit the shopping list

Status: resolved
Blocked by: 17 (Shopping list)

Spec: `.scratch/first-version/spec.md`. User stories: 62, 63, 65.

## What to build

A shopper can untick things already at home and add extra items. Those changes stay when the plan changes.

## Acceptance criteria

- [x] Items can be unticked and ticked again; unticked items stay visible but aren't copied
- [x] Extra items can be added, edited and removed, and are included when copying
- [x] Unticked items and extras are kept when the plan changes
- [x] If a plan change makes an unticked item needed for another meal, it stays unticked and its list of meals updates
- [x] Everyone sees the same list

## Comments

### 2026-12-23: built

Tested with invented meals and extras only, at phone width in Chromium, light and dark, with and without JavaScript, with two browsers on one list, including what reached the clipboard. Not tried on a real phone or with a screen reader.

Choices the ticket left open:

- **Unticking** is kept for one week, by the item's grouped name. The next week starts with everything ticked. An unticked item stays in its place, with an empty box, its name struck through and "Have it already". It stays unticked if the plan needs more of it, and its amounts and meals update.
- **Ticking** sets one item rather than switching it, and each is saved by itself, so two people can't undo each other's ticks on different items. On the same item the later tap wins. Without JavaScript the page reloads at that item.
- **Seeing each other's changes:** the list on screen updates when you tick something or reload, not by itself. Reload before copying if someone else has been editing.
- **Extras** belong to one week. The name (up to 100 characters) is put on one line; the amount is optional. They're listed in the order added, and copied after the plan's items. They have no tick: remove one that isn't needed. Removing doesn't ask first.
- **An extra named like an ingredient** stays a line of its own, with a note saying so. It's copied even if the ingredient is unticked, because someone asked for it.
- **Changing an extra** that someone else has changed or removed since the page was opened does nothing, and says so.
- **Past weeks:** the list can be read and copied, with no way to change it.

