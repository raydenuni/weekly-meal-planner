# 15: Kids' lunches

Status: ready-for-agent
Blocked by: 11 (Change the dinner plan)

Spec: `.scratch/first-version/spec.md`. User stories: 31 (lunch items), 48, 49, 50, 51.

## What to build

A parent keeps a list of simple items grouped as main item, fruit or veg, and snack. The week plan suggests one lunch for all the kids each weekday, which can be pinned, rerolled or changed.

## Acceptance criteria

- [ ] Items can be added, edited and retired in the three groups
- [ ] Each lunch from Monday to Friday has one item from each group, shared by all the kids
- [ ] Lunches vary through the week as far as the list allows
- [ ] Items containing any profile's allergen are never suggested, matched on the item's name and any ingredients recorded for it
- [ ] A lunch can be pinned, rerolled or changed; pins survive rerolls
- [ ] An empty group shows a prompt to add items, and the rest of the lunch is still planned
- [ ] Lunches appear with dinners in the shared week plan
