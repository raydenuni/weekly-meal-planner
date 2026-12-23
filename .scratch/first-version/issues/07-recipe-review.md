# 07: Review a recipe

Status: ready-for-agent
Blocked by: 06 (Read recipes from Google Drive)

Spec: `.scratch/first-version/spec.md`. User stories: 12, 13, 14, 15, 16, 23.

## What to build

Each new recipe waits for review with a guessed type and a draft ingredient list. A cook corrects both, can mark the recipe as quick to make, and confirms it.

## Acceptance criteria

- [ ] The app guesses main, side, breakfast or snack, and the cook can change it
- [ ] Ingredients are drafted by plain rules, not AI, with amounts kept as written
- [ ] A recipe with no recognisable ingredient lines reaches review with an empty list instead of failing
- [ ] Ingredients can be added, edited and removed next to the recipe's text
- [ ] A recipe can be marked as quick to make
- [ ] The recipe list shows clearly which recipes need review and which are reviewed
- [ ] A reviewed recipe's details can be corrected later
