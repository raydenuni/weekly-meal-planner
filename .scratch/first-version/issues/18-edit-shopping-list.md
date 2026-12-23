# 18: Edit the shopping list

Status: ready-for-agent
Blocked by: 17 (Shopping list)

Spec: `.scratch/first-version/spec.md`. User stories: 62, 63, 65.

## What to build

A shopper can untick things already at home and add extra items. Those changes stay when the plan changes.

## Acceptance criteria

- [ ] Items can be unticked and ticked again; unticked items stay visible but aren't copied
- [ ] Extra items can be added, edited and removed, and are included when copying
- [ ] Unticked items and extras are kept when the plan changes
- [ ] If a plan change makes an unticked item needed for another meal, it stays unticked and its list of meals updates
- [ ] Everyone sees the same list
