# 16: Leftover lunches

Status: resolved
Blocked by: 12 (Sides and special days)

Spec: `.scratch/first-version/spec.md`. User stories: 52, 53.

## What to build

An adult who eats leftovers sees the previous night's dinner as their lunch from Monday to Friday. When there was no cooked dinner, the app says so and lets them choose something else.

## Acceptance criteria

- [x] A profile can be marked as eating leftovers for lunch; other adults' lunches aren't planned
- [x] Each weekday lunch defaults to the previous night's dinner, and follows changes to that dinner
- [x] Monday looks back to Sunday in the previous week plan
- [x] After eating out, leftovers, an empty day or a missing plan, the app says there was no cooked dinner and offers a choice
- [x] Once meal history exists (13), a dinner marked skipped or replaced is treated the same way: only a cooked dinner becomes leftovers
- [x] The choice can be a meal or a short written note, and a chosen lunch isn't overwritten when dinner changes

## Comments

### 2026-12-23: built

Tested with invented people and meals only, at phone width in Chromium, light and dark, with and without JavaScript. Not tried with a real screen reader or on a real phone.

Choices the ticket left open:

- **Setting:** "Eats leftovers for lunch" on a profile's page, off by default.
- **Per person:** each person has their own lunch. Those who haven't chosen anything share one line, so a day stays short on a phone. To have two people eat something else, choose for each.
- **Where:** under the kids' lunch on each weekday, with one "Change" or "Choose lunch" link to that day's page (`/weeks/{monday}/adult-lunches/{day}`). All its forms are plain ones.
- **Worked out, not saved:** leftovers come from `MealHistory::cookedOn()` for the night before each time they're shown, side included, whether or not that plan is approved. Only choices are saved.
- **Dinner marked as leftovers:** it eats the same food as that day's lunch. The lunch is still shown, with "check there's enough", because the app doesn't know amounts.
- **Choosing:** an available meal or a note of up to 200 characters, whether or not there are leftovers. A meal has no side. "Back to leftovers" removes the choice.
- **Allergies:** only those of the people eating. A chosen meal with an allergen can be saved; the list marks it and the week page warns. A note can't be checked.
- **Past weeks** show only what was chosen, because who ate leftovers then isn't saved. A choice stays if the person later turns the setting off.
- **Turning it off** hides that person's choices in this week and next. They return if it's turned on again. Removing a profile deletes its choices.
- **Approval** is refused if a choice, or who eats leftovers, changed since the page was opened. Lunches don't count in meal history.
- **Old pages:** a change is refused if that person's choice for the day has changed since the page was opened.

For ticket 17:

- The `adult_lunches` table holds the choices. A row with `meal_id` adds that meal's ingredients, once for each person who chose it. A row with a `note` adds nothing.
- Count only people who still have `profiles.eats_leftovers`; `AdultLunches::eaters()` lists them and `AdultLunches::saved($week)` gives everyone's choices.
- A chosen meal that has since been retired still counts. A chosen recipe has no side.
- Leftovers themselves add nothing.
