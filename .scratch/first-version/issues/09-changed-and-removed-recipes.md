# 09: Changed and removed recipes

Status: ready-for-agent
Blocked by: 08 (Meat flags and vegetarian swaps)

Spec: `.scratch/first-version/spec.md`. User stories: 17, 19.

## What to build

When a document's text changes, a refresh sends its recipe back for review with earlier corrections kept. When a document leaves the folder, its recipe can't be suggested but its record stays.

## Acceptance criteria

- [ ] Unchanged text leaves the review alone
- [ ] Changed text marks the recipe for another review; type, ingredient corrections, swaps, fine marks and the quick-to-make mark are kept
- [ ] New ingredients from the changed text are offered in the review and checked for meat
- [ ] A recipe is marked removed only after a complete, successful refresh in which it is missing
- [ ] A removed recipe keeps its name, ratings and details, and is no longer available for planning
- [ ] A document that returns to the folder is matched to its earlier recipe
