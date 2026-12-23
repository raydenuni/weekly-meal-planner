# 12: Sides and special days

Status: resolved
Blocked by: 11 (Change the dinner plan)

Spec: `.scratch/first-version/spec.md`. User stories: 31 (sides), 42, 43.

## What to build

A planner can add an optional side to a main, or mark a day as eating out, leftovers or empty.

## Acceptance criteria

- [x] A side can be added, changed or removed on a day whose dinner is a main
- [x] Only reviewed, available sides are offered, and sides containing a household allergen are never suggested
- [x] A side stays with its main when the meal is moved, and is removed when the main is replaced
- [x] A day can be marked as eating out, leftovers or empty, and changed back to a meal
- [x] Rerolling the week leaves these marked days alone

## Comments

### 2026-12-23: built

Tested with invented meals and recipes only, at phone width in Chromium. The new pages use plain forms, so they work without JavaScript. Not tried with a real screen reader.

Choices the ticket left open:

- **Sides** are added by a person on the day's page. Drafts have none. A side needs a dinner that is a recipe still typed as a main. A side with a household allergen isn't listed, and the server refuses it. The page says that some were left out. A side already saved is checked each time it's shown, and warns if it has an allergen, needs review again or was removed.
- **Keeping a side:** it moves with its main. Choosing the same main again, or pinning, keeps it. Any other meal, or marking the day, drops it.
- **Marking** drops the day's dinner, side and pin, and isn't recorded as a reroll. Marked days can be moved.
- **Changing back:** the day's page has "Suggest a dinner", which draws one that everyone can eat, and the usual list of meals to choose from. A suggestion isn't pinned; a chosen meal is.
- **Leftovers** show the dinner and side from the night before, with any allergy warning. Monday looks at Sunday of the week before. If nothing was cooked, the day says why. A second night of leftovers counts as not cooked, the same as ticket 16 has it for lunches.

For ticket 13: `week_plan_dinners.kind` says what a day was for. Only `meal` days with a meal count as eaten, and `side_id` is the recipe eaten with it. A `meal` day without a meal is one that nothing could be suggested for. Leftovers, eating out and empty days have neither meal nor side.

For ticket 14: `WeekPlans::mark()` draws a single dinner through `Planner::fill()`, so weighting in `Planner::draw()` covers it.

For ticket 16: `WeekPlans::nightBefore($day)` gives the day before, across weeks, or null without a plan. A cooked dinner is `kind === DayKind::Meal` with a `meal`; include its `side`. `templates/leftovers.php` and `WeekPages::leftovers()` show the dinner-time version.

For ticket 17: add `Recipes::toBuy()` for `side_id` too. Marked days have no meal or side, so they add nothing by themselves.
