# 11: Change the dinner plan

Status: resolved
Blocked by: 10 (First dinner plan)

Spec: `.scratch/first-version/spec.md`. User stories: 39, 40, 41, 44.

## What to build

A planner can pin dinners, reroll one day or every unpinned day, choose a specific meal, and move a meal to another day.

## Acceptance criteria

- [x] Pins survive every reroll and can be removed
- [x] One day, or all unpinned days, can be rerolled
- [x] A reroll offers a different meal whenever another allowed one exists
- [x] A planner can pick any available meal for a day, including one already in the week; meals containing a household allergen are clearly marked
- [x] A chosen meal is pinned
- [x] Moving a meal to an occupied day swaps the two, and pins move with their meals
- [x] Each reroll is recorded with the meal replaced, the date, and whether it was for one day or the week, for use in 14

## Comments

### 2026-12-23: built

Tested with invented meals only, at phone width in Chromium, with and without JavaScript. Not tried with a real screen reader.

Choices the ticket left open:

- **What can be changed:** next week and the current week. Past weeks refuse every change. A current week with no plan has nothing to change.
- **Days gone by:** "Reroll unpinned days" on the current week starts from today, so that it doesn't rewrite what was probably eaten. A day that has passed can still be pinned, rerolled, chosen or moved on its own.
- **Old pages:** each change carries what the page showed. A day's reroll or choice is refused if that day's meal or pin has changed since; pin and unpin only if its meal has. Moving and rerolling the week are refused if anything in the week has changed.
- **Different before unrepeated:** a reroll gives a different meal even if it has to be one already in the week. Otherwise a week reroll avoids repeats.
- **No other meal:** the day keeps its meal and says so, even if that meal now has an allergen.
- **Choose and move** are on a page for the day, behind "Change". A meal with an allergen is listed with the warning, and can be chosen.
- **Moving** swaps everything about the two dinners, and doesn't pin anything by itself. An empty day can't be pinned, but can be rerolled or given a chosen meal.

Reroll records are in the `rerolls` table: `day` (the dinner's date), `meal_kind` and `meal_id` (the meal replaced), `whole_week`, and `rerolled_at` in UTC. Nothing is recorded when the meal stays, when an empty day is filled, or for choosing and moving.

For ticket 12:

- Put the side picker and the day marks on the day's page (`templates/day.php`, `WeekPages::showDay()`). Add POST routes with `WeekPages::dayChange()`, and make the changes through `WeekPlans::change()`, which locks the week.
- A side or mark is a new column on `week_plan_dinners`. Read it in `WeekPlans::saved()`, include it in `dayState()` and `stateIn()`, and swap it in `move()`.
- `put()` is where a meal is replaced, so remove the side there. `draft()`, `reroll()` and `rerollWeek()` must skip marked days.

For ticket 15:

- Give lunches their own table and class, and draft them from `WeekPages::show()` after `WeekPlans::draft()`. Lock the same `week_plans` row first: `WeekPlans::change()` is private, so share it rather than write another.
- On the week page, put lunches inside each day's `<li>`, without a nested list (the tests read a day up to the first `</li>`). Forms with the `plan-action` class are sent by `week.js`: give each button its own `id`, and extend `summary()`, which reads out the dinner.
- `dayState()`, `weekState()` and the `PlanNote` wording are about dinners. Lunch forms need their own `seen`.

For ticket 13: a plan can be changed until its week ends. Skips and replacements are what correct history.

For ticket 14: `Planner::fill()` and `Planner::replace()` both draw through `Planner::draw()`, so put the weighting there. `replace()` tries 50 draws and keeps the first that spreads meals most evenly; with weights, check that this doesn't flatten them.
