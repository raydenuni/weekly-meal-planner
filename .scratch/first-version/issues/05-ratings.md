# 05: Rate a meal for everyone

Status: resolved
Blocked by: 03 (Household profiles), 04 (Quick meals)

Spec: `.scratch/first-version/spec.md`. User stories: 3 (ratings), 27, 28, 29.

## What to build

An adult opens a meal and records thumbs up, okay or thumbs down for each household member on one screen, one tap per rating. This works for quick meals now and must accept recipes once they exist (06).

## Acceptance criteria

- [x] One screen shows every profile and its current rating for the meal
- [x] One tap sets a rating without leaving the screen; ratings can be changed or cleared
- [x] Several people's ratings can be recorded in one visit
- [x] Unrated is shown differently from okay
- [x] Removing a profile removes its ratings

## Comments

2026-12-23: Built. Choices the ticket left open:

- Ratings are on each meal's own page (quick meal or recipe) under "Ratings": above the form on a quick meal, below the text on a recipe.
- Each person has three buttons (thumbs up, okay, thumbs down) and, once rated, a "Clear" button. Tapping the chosen one again leaves it set, so a double tap can't lose a rating.
- Not rated says "Not rated" and has dashed buttons. The chosen button is filled, ticked and marked as pressed for screen readers.
- Any recipe can be rated, whatever its type and whether or not it has been reviewed. Retired quick meals can be rated too.
- With JavaScript a tap saves in place; without it the form reloads the page at that person. A button only shows as chosen once the server has confirmed it.
- One `ratings` table covers both kinds of meal (`meal_kind`, `meal_id`). It has no foreign key to the meal, because quick meals and recipes are never deleted.
- Ratings aren't shown on the lists of meals.
