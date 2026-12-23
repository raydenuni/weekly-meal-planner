# 05: Rate a meal for everyone

Status: ready-for-agent
Blocked by: 03 (Household profiles), 04 (Quick meals)

Spec: `.scratch/first-version/spec.md`. User stories: 3 (ratings), 27, 28, 29.

## What to build

An adult opens a meal and records thumbs up, okay or thumbs down for each household member on one screen, one tap per rating. This works for quick meals now and must accept recipes once they exist (06).

## Acceptance criteria

- [ ] One screen shows every profile and its current rating for the meal
- [ ] One tap sets a rating without leaving the screen; ratings can be changed or cleared
- [ ] Several people's ratings can be recorded in one visit
- [ ] Unrated is shown differently from okay
- [ ] Removing a profile removes its ratings
