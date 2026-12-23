# 16: Leftover lunches

Status: ready-for-agent
Blocked by: 12 (Sides and special days)

Spec: `.scratch/first-version/spec.md`. User stories: 52, 53.

## What to build

An adult who eats leftovers sees the previous night's dinner as their lunch from Monday to Friday. When there was no cooked dinner, the app says so and lets them choose something else.

## Acceptance criteria

- [ ] A profile can be marked as eating leftovers for lunch; other adults' lunches aren't planned
- [ ] Each weekday lunch defaults to the previous night's dinner, and follows changes to that dinner
- [ ] Monday looks back to Sunday in the previous week plan
- [ ] After eating out, leftovers, an empty day or a missing plan, the app says there was no cooked dinner and offers a choice
- [ ] Once meal history exists (13), a dinner marked skipped or replaced is treated the same way: only a cooked dinner becomes leftovers
- [ ] The choice can be a meal or a short written note, and a chosen lunch isn't overwritten when dinner changes
