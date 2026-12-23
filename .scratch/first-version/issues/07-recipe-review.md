# 07: Review a recipe

Status: resolved
Blocked by: 06 (Read recipes from Google Drive)

Spec: `.scratch/first-version/spec.md`. User stories: 12, 13, 14, 15, 16, 23.

## What to build

Each new recipe waits for review with a guessed type and a draft ingredient list. A cook corrects both, can mark the recipe as quick to make, and confirms it.

## Acceptance criteria

- [x] The app guesses main, side, breakfast or snack, and the cook can change it
- [x] Ingredients are drafted by plain rules, not AI, with amounts kept as written
- [x] A recipe with no recognisable ingredient lines reaches review with an empty list instead of failing
- [x] Ingredients can be added, edited and removed next to the recipe's text
- [x] A recipe can be marked as quick to make
- [x] The recipe list shows clearly which recipes need review and which are reviewed
- [x] A reviewed recipe's details can be corrected later

## Comments

### 2026-12-23: built

Tested with invented recipes only. How well the drafts suit the household's real documents isn't known yet.

Choices the ticket left open:

- **Pages:** the recipe page shows whether it's reviewed and, once it is, its details. The review has its own page, `/recipes/{id}/review`, with the text above the form on a phone and beside it on a wide screen.
- **Drafting:** `IngredientDraft` reads lines that look like ingredients, then searches the steps, notes and name for foods in `FoodWords` that aren't listed yet. It lists too much when unsure, so "don't add sugar" still drafts sugar. A food that's only mentioned in passing and isn't in `FoodWords` can be missed. The page asks the cook to compare the list with the text.
- **When it's drafted:** when recipes are next looked at, not during the refresh. This also covers recipes loaded before this ticket.
- **An empty list can't be confirmed:** at least one ingredient is needed, because allergies are matched against the list.
- **No saving halfway:** an unreviewed recipe is saved only by confirming it.
- **Changes while the form is open:** if the text or details changed meanwhile, nothing is saved. The form comes back with what was typed, plus any new ingredients at the end.
- **Limits:** 200 ingredients, 200 characters for a name and 100 for an amount. The same ingredient can be listed twice, since recipes do that.

For ticket 08:

- `recipe_ingredients.id` stays the same when an ingredient is edited. Saving goes through `Recipes::review()`, which both confirms and corrects.
- A review can't be saved unfinished yet, so 08 may need that if swaps are recorded one at a time.

For ticket 09:

- `drafted_name` and `drafted_amount` hold what the rules drafted, and are empty for an ingredient a person added. A drafted ingredient that a person removed stays with `removed = 1`, so anything reading this table must leave those out. `recipes.drafted_type` holds the guessed type.
- New text gives an unreviewed recipe a fresh draft. A reviewed recipe stays reviewed, and its saved text is replaced.
- `reviewed_text_hash` is the SHA-256 of the text that was confirmed. Compare it with `SHA2(text, 256)` to find recipes whose text changed after their review, including before 09 exists. Correcting details later doesn't update it, so 09 must set it when a recipe is reviewed again.
