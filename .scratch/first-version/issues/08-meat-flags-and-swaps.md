# 08: Meat flags and vegetarian swaps

Status: ready-for-agent
Blocked by: 07 (Review a recipe)

Spec: `.scratch/first-version/spec.md`. User stories: 20, 21, 22.

## What to build

During review, likely meat ingredients are flagged. The cook records a vegetarian swap or marks each one as fine before the review can finish.

## Acceptance criteria

- [ ] Flags come from a maintained word list that includes less obvious items such as gelatin, fish sauce, stock and bouillon
- [ ] Review can't finish while any flag is unresolved, and the page says which ones remain
- [ ] A swap is stored beside the original ingredient, and the swap is what the household will buy
- [ ] Marking a flag as fine clears it for that recipe only
- [ ] Adding or editing an ingredient checks it again, including on a recipe already reviewed
- [ ] Recipes reviewed before this ticket are checked too, and need review again if anything is flagged
