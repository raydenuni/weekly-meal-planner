# 08: Meat flags and vegetarian swaps

Status: resolved
Blocked by: 07 (Review a recipe)

Spec: `.scratch/first-version/spec.md`. User stories: 20, 21, 22.

## What to build

During review, likely meat ingredients are flagged. The cook records a vegetarian swap or marks each one as fine before the review can finish.

## Acceptance criteria

- [x] Flags come from a maintained word list that includes less obvious items such as gelatin, fish sauce, stock and bouillon
- [x] Review can't finish while any flag is unresolved, and the page says which ones remain
- [x] A swap is stored beside the original ingredient, and the swap is what the household will buy
- [x] Marking a flag as fine clears it for that recipe only
- [x] Adding or editing an ingredient checks it again, including on a recipe already reviewed
- [x] Recipes reviewed before this ticket are checked too, and need review again if anything is flagged

## Comments

### 2026-12-23: built

Tested with invented recipes only. How often the word list is wrong on the household's real documents isn't known yet.

Choices the ticket left open:

- **Word list:** `MeatWords`. It matches whole words in the ingredient's name and amount, plus compounds such as "chickenstock" and "swordfish". "Or", "and", "with" and punctuation split a name into parts judged separately, so "chicken or vegetable stock" is flagged and "vegetable stock" isn't. "Vegan", "vegetarian" and similar clear what follows in their part; "vegetable" or "mushroom" clear only stock, broth and bouillon.
- **Some cheeses are flagged** (added later, at the owner's request): those often made with animal rennet, such as parmesan, pecorino, gruyère and manchego. Others, such as cheddar, mozzarella and feta, aren't.
- **One tick per ingredient:** it applies to what will be bought. It can clear a swap the list wrongly flags, such as "no-chicken stock". It counts only for the flagged text it was made for, ignoring capitals, accents and spacing.
- **A new name with an old swap:** the review is refused once, asking to check the swap, even if the new name isn't flagged. Saving again keeps it.
- **No saving halfway:** as in 07, nothing is saved until every flag is decided. The form keeps what was typed.
- **"Reviewed" is worked out, not stored:** a recipe is reviewed when it was confirmed and nothing in it is undecided. So recipes reviewed earlier, and words added to the list later, need no migration or command.
- **Drafting:** a few more meat and fish words were added to `FoodWords`, so that ones mentioned only in the steps are listed.

For ticket 09:

- `swap` and `fine_for` live on `recipe_ingredients`, so keeping rows keeps both. A changed name stops matching `fine_for` by itself. A changed name under a swap isn't caught outside `Recipes::review()`: if a refresh ever renames a row, it must clear `swap`.
- A recipe sent back by a flag keeps `reviewed_at`. Confirming it sets `reviewed_text_hash` to the current text. 09 must take "changed text" into account wherever `reviewed` is worked out, in both `all()` and `get()`.

For ticket 10:

- Use `reviewed` from `Recipes::all()` or `get()`, never the `reviewed_at` column.
- Match allergies against `Recipes::toBuy()`: swaps applied, removed rows left out.

For ticket 17:

- Use `Recipes::toBuy()`. Each entry has `insteadOf` when it's a swap.
- A recipe in an already approved plan can go back to review. `toBuy()` then still returns it, with any undecided ingredient as the recipe wrote it, so the list should say so.
- Quick meals aren't checked for meat.
