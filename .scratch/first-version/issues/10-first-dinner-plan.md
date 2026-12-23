# 10: First dinner plan

Status: resolved
Blocked by: 03 (Household profiles), 04 (Quick meals), 08 (Meat flags and vegetarian swaps)

Spec: `.scratch/first-version/spec.md`. User stories: 26 (suggesting quick meals), 31 (dinners), 32, 35, 38, 45.

## What to build

Opening next week shows a draft dinner for each day from Monday to Sunday, drawn at random from quick meals and reviewed mains. Everyone sees the same saved plan. Ratings and history start to influence the draw in 14.

## Acceptance criteria

- [x] The first visit creates one shared draft; later visits show the same one, even when two people open it at once
- [x] Only active quick meals and reviewed, available mains are suggested
- [x] A meal containing any profile's allergen is never suggested, matched against confirmed ingredients including swaps
- [x] No meal repeats within the week unless there are too few; then the week is still filled, and once history exists (13) those eaten longest ago come first
- [x] If no meal is allowed, the day is left empty with an explanation
- [x] The week follows the household's configured time zone
- [x] The planner takes its data, date and randomness as inputs, so a fixed seed gives a repeatable result
- [x] The page notes that people should still check labels for allergens

## Comments

### 2026-12-23: built

Tested with invented meals only. How often the allergy list is wrong for the household's real recipes isn't known yet.

Not built, because it has nothing to work from yet: "those eaten longest ago come first" needs the meal history from 13. Until then, repeats are spread evenly and kept off neighbouring days.

Choices the ticket left open:

- **Home page:** `/` is next week. Each week has its own address, `/weeks/2026-03-09`, and any other date in the week redirects to its Monday. The current week is linked, and says so if it has no plan. Only next week is ever drafted.
- **Time zone:** asked for before the first plan. The phone's zone is preselected if it's in the list, and nothing is saved until someone confirms. It's changed from the link under the week plan, so the menu keeps four links.
- **Empty days fill later:** a day left empty because no meal was allowed is filled when next week is opened again and one is. Planned meals never change by themselves. An empty day in the current week stays empty.
- **What an allergy covers:** `AllergyWords`. A word such as "nuts" covers its whole group in both directions: "nuts" matches cashews, and "cashews" matches an ingredient that only says "nuts". "Cheese", "butter" and "cream" mean all dairy, and "bread", "flour" and "pasta" mean wheat. Foods that often contain an allergen, such as pesto for nuts, count too, so there are false alarms.
- **"Free" and "vegan":** "nut-free" clears nuts, and "vegan" clears milk, egg, fish and shellfish. "Lactose-free" doesn't clear milk, nor "gluten-free" wheat.
- **Quick meal names count**, because "Cheese pizza" may only list "frozen pizza". A recipe's name doesn't, because it may be about an ingredient that was swapped.
- **Misspelt allergies aren't recognised**: "penuts" matches only "penuts". An allergy with no letters or digits, such as an emoji, matches every meal, so that someone notices.
- **Warnings on a saved plan** are worked out each time it's shown. A meal keeps its day, marked with whose allergy it is and which food to check. A recipe that needs review again says that it can't be checked yet, and new ingredients in its changed text are checked already.

For ticket 11:

- `week_plan_dinners` has one row for each day, with an empty meal if none was allowed. Add pins there. Lock the week's row in `week_plans` first, as `WeekPlans::draft()` does, and before reading anything in that transaction.
- `Planner::fill($days, $kept, $meals, $random)` fills only the days it's given. For a reroll, pass the pinned days as `$kept` and leave the replaced meal out of `$meals` when there is another.
- `Meals::available()` includes meals with allergens. `Allergies::in($meal->foods)` says whose allergy and which foods, for marking them in the list.

For ticket 12:

- `WeekPlans::draft()` fills every day without a meal. A day marked as eating out, leftovers or empty must be left out of that.
- `Meals::available()` gives only mains and quick meals, so sides need their own list. The page checks only the dinner's own foods: add the side's to them.

For ticket 13:

- Approval belongs on `week_plans`. Any saved week can already be opened by address, with retired and removed meals shown by name.
- `Meal` has no "last eaten" yet. Add it, and use it in `Planner::fill()` where meals repeat.
- A person who changes the time zone can change which week is "next". Saved plans keep their dates.

For ticket 14: replace the even draw in `Planner::fill()`. The planner isn't given today's date yet, only the dates to fill. Tests can set `seed` with `changeSettings()`.

For ticket 15: pass an item's name and ingredients to `Allergies::in()` as `name` and `amount` pairs.

For ticket 16: `WeekPlans::dinners()` gives any week's dinners, or null if it has no plan, so Monday can look back to Sunday.

For ticket 17: use `Recipes::toBuy()`, not `Meal::$foods`, which is only for checking allergies.
