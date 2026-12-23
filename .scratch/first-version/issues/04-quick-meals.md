# 04: Quick meals

Status: resolved
Blocked by: 02 (Sign in with the shared password)

Spec: `.scratch/first-version/spec.md`. User stories: 24, 25.

## What to build

A household member can add a quick meal, such as tacos, with a name and a few ingredients to buy, then edit or retire it.

## Acceptance criteria

- [x] A quick meal can be added with a name and ingredients, and edited later
- [x] An ingredient can have an optional amount, kept exactly as written
- [x] A retired quick meal leaves the active list but its record is kept, and it can be brought back

## Comments

2026-12-23: Choices the ticket left open:

- Each ingredient is its own row with a name and an optional amount. The amount is stored exactly as typed, with no trimming, parsing or conversion. An amount that is only spaces counts as no amount.
- The form has a row of inputs for each ingredient. "Add more ingredients" re-shows the form with three more blank rows and saves nothing, so typed text survives. A quick meal takes up to 30 ingredients, and names and amounts take up to 100 characters each.
- A quick meal needs a name and at least one ingredient. Ingredient names must be unique within a meal, ignoring case.
- Quick meal names are unique across active and retired meals, ignoring case. A name that is already retired is refused with a pointer to bring it back, rather than creating a second meal.
- Retiring has no confirmation, because it can be undone. It is kept as a flag on the record, with no date. Retired meals can still be edited, and can be brought back from the list or from their own page.
- Saving an edit replaces the meal's ingredient list. The quick meal keeps its id; ingredient rows don't keep ids, since nothing refers to them yet.
- Saving a new meal or an edit opens that meal's page. Retiring and bringing back return to the list.
