# 13: Approve a plan and keep meal history

Status: ready-for-agent
Blocked by: 12 (Sides and special days)

Spec: `.scratch/first-version/spec.md`. User stories: 46, 47, 54, 55, 56, 57.

## What to build

A planner approves the week so everyone knows it's final, and can still change it. Once a day passes, its meal counts as eaten unless someone marks it skipped or records what was eaten instead.

## Acceptance criteria

- [ ] A plan clearly shows whether it is a draft or approved
- [ ] An approved plan can still be changed and stays approved
- [ ] Meals in approved plans count as eaten once their day has passed in the household's time zone; drafts never count
- [ ] A meal can be marked skipped, or replaced with what was actually eaten, and either can be undone
- [ ] A replacement can be an existing meal or a short written note
- [ ] Eating out, leftovers and empty days don't count as eating a new meal
- [ ] Past weeks can be browsed, including meals since retired or removed from Drive
