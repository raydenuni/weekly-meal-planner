# 11: Change the dinner plan

Status: ready-for-agent
Blocked by: 10 (First dinner plan)

Spec: `.scratch/first-version/spec.md`. User stories: 39, 40, 41, 44.

## What to build

A planner can pin dinners, reroll one day or every unpinned day, choose a specific meal, and move a meal to another day.

## Acceptance criteria

- [ ] Pins survive every reroll and can be removed
- [ ] One day, or all unpinned days, can be rerolled
- [ ] A reroll offers a different meal whenever another allowed one exists
- [ ] A planner can pick any available meal for a day, including one already in the week; meals containing a household allergen are clearly marked
- [ ] A chosen meal is pinned
- [ ] Moving a meal to an occupied day swaps the two, and pins move with their meals
- [ ] Each reroll is recorded with the meal replaced, the date, and whether it was for one day or the week, for use in 14
