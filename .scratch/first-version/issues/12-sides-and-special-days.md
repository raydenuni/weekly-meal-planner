# 12: Sides and special days

Status: ready-for-agent
Blocked by: 11 (Change the dinner plan)

Spec: `.scratch/first-version/spec.md`. User stories: 31 (sides), 42, 43.

## What to build

A planner can add an optional side to a main, or mark a day as eating out, leftovers or empty.

## Acceptance criteria

- [ ] A side can be added, changed or removed on a day whose dinner is a main
- [ ] Only reviewed, available sides are offered, and sides containing a household allergen are never suggested
- [ ] A side stays with its main when the meal is moved, and is removed when the main is replaced
- [ ] A day can be marked as eating out, leftovers or empty, and changed back to a meal
- [ ] Rerolling the week leaves these marked days alone
