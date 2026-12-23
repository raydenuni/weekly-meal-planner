# 10: First dinner plan

Status: ready-for-agent
Blocked by: 03 (Household profiles), 04 (Quick meals), 08 (Meat flags and vegetarian swaps)

Spec: `.scratch/first-version/spec.md`. User stories: 26 (suggesting quick meals), 31 (dinners), 32, 35, 38, 45.

## What to build

Opening next week shows a draft dinner for each day from Monday to Sunday, drawn at random from quick meals and reviewed mains. Everyone sees the same saved plan. Ratings and history start to influence the draw in 14.

## Acceptance criteria

- [ ] The first visit creates one shared draft; later visits show the same one, even when two people open it at once
- [ ] Only active quick meals and reviewed, available mains are suggested
- [ ] A meal containing any profile's allergen is never suggested, matched against confirmed ingredients including swaps
- [ ] No meal repeats within the week unless there are too few; then the week is still filled, and once history exists (13) those eaten longest ago come first
- [ ] If no meal is allowed, the day is left empty with an explanation
- [ ] The week follows the household's configured time zone
- [ ] The planner takes its data, date and randomness as inputs, so a fixed seed gives a repeatable result
- [ ] The page notes that people should still check labels for allergens
