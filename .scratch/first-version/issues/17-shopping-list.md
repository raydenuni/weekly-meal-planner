# 17: Shopping list

Status: ready-for-agent
Blocked by: 13 (Approve a plan and keep meal history), 15 (Kids' lunches), 16 (Leftover lunches)

Spec: `.scratch/first-version/spec.md`. User stories: 58, 59, 60, 61, 64.

## What to build

Approving a week plan produces a shopping list that shows what each item is for and can be copied as plain text into AnyList.

## Acceptance criteria

- [ ] The list covers dinners, sides, quick meals, kids' lunches and any meal chosen in place of a leftover lunch
- [ ] Leftovers, eating out and empty days add nothing
- [ ] Vegetarian swaps replace the original ingredients
- [ ] The same ingredient from several meals is one item, with amounts side by side as written; nothing is converted or added up
- [ ] Each item shows which meals it is for
- [ ] Copy gives plain text with one item per line and works on a phone
- [ ] The list follows later changes to an approved plan, and a draft has no list
