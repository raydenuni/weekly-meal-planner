# 14: Smarter suggestions with reasons

Status: ready-for-agent
Blocked by: 05 (Rate a meal for everyone), 11 (Change the dinner plan), 13 (Approve a plan and keep meal history)

Spec: `.scratch/first-version/spec.md`. User stories: 6 (using preferences), 26 (using ratings), 30, 33, 34, 36, 37.

## What to build

Suggestions favour meals people like and haven't eaten lately, learn from rerolls, and give a short reason for each pick. Some randomness remains.

Follow the spec's "Suggestion score", "Suggestion choice", "Reroll signal" and "Reasons" decisions.

## Acceptance criteria

- [ ] Well-rated meals and liked ingredients are favoured; thumbs down and dislikes make a meal less likely without banning it
- [ ] Meals eaten recently or often are less likely
- [ ] Meals rerolled away are less likely; a single-day reroll counts more than a week reroll, and the effect fades
- [ ] Unrated meals get a fair chance
- [ ] Quick-to-make meals are favoured on weeknights, and main ingredients vary across the week
- [ ] Each suggested pick shows a short reason that comes from the parts of its score that mattered most
- [ ] Allergy, review, pin and no-repeat rules still hold
- [ ] All weights live in one place
- [ ] Tests check tendencies over many seeds and hard rules, not exact scores
