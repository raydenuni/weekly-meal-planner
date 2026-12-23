# 09: Changed and removed recipes

Status: resolved
Blocked by: 08 (Meat flags and vegetarian swaps)

Spec: `.scratch/first-version/spec.md`. User stories: 17, 19.

## What to build

When a document's text changes, a refresh sends its recipe back for review with earlier corrections kept. When a document leaves the folder, its recipe can't be suggested but its record stays.

## Acceptance criteria

- [x] Unchanged text leaves the review alone
- [x] Changed text marks the recipe for another review; type, ingredient corrections, swaps, fine marks and the quick-to-make mark are kept
- [x] New ingredients from the changed text are offered in the review and checked for meat
- [x] A recipe is marked removed only after a complete, successful refresh in which it is missing
- [x] A removed recipe keeps its name, ratings and details, and is no longer available for planning
- [x] A document that returns to the folder is matched to its earlier recipe

## Comments

### 2026-12-23: built

Tested with invented recipes and the stand-in for Google only.

Choices the ticket left open:

- **"Changed" is worked out, not stored:** a recipe has changed when its text differs from the text that was confirmed (`reviewed_text_hash`). If the document changes back to that text, no review is needed. Offers for review are worked out from the latest text each time by `DraftChanges`, and nothing is saved until someone confirms.
- **Matching:** by the drafted name, ignoring plurals, capitals, accents and punctuation, and nothing looser. "Fish sauce" in place of "chicken stock" is a new ingredient, and the swap stays on the old one. An ingredient a person added is matched by its own name.
- **New amounts:** if the text's amount changed and nobody had corrected the old one, the form is filled in with the new one. A corrected amount is kept. Both say what the text changed from and to.
- **Gone from the text:** the ingredient stays in the form, marked, until someone ticks Remove. Once kept, it isn't asked about again. Once removed, it's offered afresh if its line comes back.
- **Removed earlier:** a draft someone removed stays out, and the review names it. If its amount in the text changed, it's shown with Remove already ticked, because "no peanuts" may have become "100g peanuts".
- **An empty folder removes nothing.** The refresh counts as failed and says there are no documents. So the last remaining recipe can't be marked removed until the folder holds another document.
- **A document that can't be read** makes the refresh incomplete, so nothing is marked removed until it can be read or leaves the folder.
- **Removed recipes** are listed last, under "Removed from Drive". Their page has no review buttons, but they can still be rated.
- **Details from before a change** stay visible on the recipe's page, under that heading.
- Pointing the app at another folder marks the recipes of the old one as removed, once the new one has documents.

Two older tests expected the behaviour this ticket replaces and were updated: a reviewed recipe stayed reviewed when its text changed, and a missing recipe kept its place in the list.

For tickets 10, 12 and 14: suggest only recipes with `reviewed` true and `removed` false. They are separate, so check both.

For ticket 13: `Recipes::get()` and `toBuy()` work for removed recipes, whose name, address and ratings don't change.

For ticket 17: `toBuy()` gives the details from the last review while a changed recipe waits.
