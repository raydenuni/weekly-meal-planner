# 17: Shopping list

Status: resolved
Blocked by: 13 (Approve a plan and keep meal history), 15 (Kids' lunches), 16 (Leftover lunches)

Spec: `.scratch/first-version/spec.md`. User stories: 58, 59, 60, 61, 64.

## What to build

Approving a week plan produces a shopping list that shows what each item is for and can be copied as plain text into AnyList.

## Acceptance criteria

- [x] The list covers dinners, sides, quick meals, kids' lunches and any meal chosen in place of a leftover lunch
- [x] Leftovers, eating out and empty days add nothing
- [x] Vegetarian swaps replace the original ingredients
- [x] The same ingredient from several meals is one item, with amounts side by side as written; nothing is converted or added up
- [x] Each item shows which meals it is for
- [x] Copy gives plain text with one item per line and works on a phone
- [x] The list follows later changes to an approved plan, and a draft has no list

## Comments

### 2026-12-23: built

Tested with invented meals, recipes and people only, at phone width in Chromium, light and dark, with and without JavaScript, including what reached the clipboard. Not tried on a real phone, with a screen reader, or pasted into AnyList.

Choices the ticket left open:

- **Where:** `/weeks/{monday}/shopping-list`, linked under "Approved" on the week page. A draft's address says why there's no list. It's worked out each time it's shown, so past weeks show what their plan calls for with today's recipes and quick meals.
- **Records:** skips and replacements don't change the list. It follows the plan: shopping usually happens before the week, and a night can only be recorded once it has come, by when its food has normally been bought. Changing the plan itself does change the list. The page says this once something is recorded.
- **Same ingredient:** names that differ only in capitals, accents, punctuation, spacing or singular and plural. Every other word counts, so "tomatoes", "tinned tomatoes" and "chopped tomatoes" are three items. The name is shown as first written that week.
- **Amounts:** side by side with "; ", one for each time it's needed, repeats included. If only some have one, it ends "plus 2 with no amount given".
- **Copied line:** `Name (amount; amount)`, or just the name. The name comes first so that AnyList's item starts with it. **How AnyList treats the brackets hasn't been checked**: its help pages couldn't be reached from here. To change the form, see `ShoppingList::line()`.
- **Order:** alphabetical. Guessing shop aisles from names would put things like coconut milk in the wrong place, and a wrong order is harder to shop from than the alphabet.
- **Lunches:** a lunch item without ingredients is bought by its name. A chosen meal counts once for each person; in this week and next, only for those who still eat leftovers.
- **Needs review:** noted above the list and beside each use. A removed recipe or retired meal that's still planned stays, without a note.

