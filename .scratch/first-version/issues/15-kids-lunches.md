# 15: Kids' lunches

Status: resolved
Blocked by: 11 (Change the dinner plan)

Spec: `.scratch/first-version/spec.md`. User stories: 31 (lunch items), 48, 49, 50, 51.

## What to build

A parent keeps a list of simple items grouped as main item, fruit or veg, and snack. The week plan suggests one lunch for all the kids each weekday, which can be pinned, rerolled or changed.

## Acceptance criteria

- [x] Items can be added, edited and retired in the three groups
- [x] Each lunch from Monday to Friday has one item from each group, shared by all the kids
- [x] Lunches vary through the week as far as the list allows
- [x] Items containing any profile's allergen are never suggested, matched on the item's name and any ingredients recorded for it
- [x] A lunch can be pinned, rerolled or changed; pins survive rerolls
- [x] An empty group shows a prompt to add items, and the rest of the lunch is still planned
- [x] Lunches appear with dinners in the shared week plan

## Comments

### 2026-12-23: built

Tested with invented items only, at phone width in Chromium, with and without JavaScript. Not tried with a real screen reader or on a real phone.

Choices the ticket left open:

- **Where the list is:** `/lunch-items`, reached from the week page and the Quick meals page. The menu keeps four links.
- **Items:** a name (unique across all groups, retired ones included), a group, and up to 30 optional ingredients. Allergies are checked against the name and the ingredients.
- **Variety:** items in a group are used as evenly as possible first, then kept off neighbouring days, then whole lunches are kept different. So with only two items in every group, the lunches alternate between two.
- **Separate rerolls:** "Reroll all unpinned dinners" and "Reroll all unpinned lunches" are two buttons. Lunch rerolls aren't recorded anywhere.
- **A reroll** gives every part of a lunch a different item where its group has another. A part with no other item stays.
- **Pins** are for a whole lunch. Changing one part pins it. An empty part of a pinned lunch is still filled when an item appears.
- **Empty parts** are filled when next week is opened again. In the current week, and in an approved plan, they stay empty until someone rerolls or changes the lunch. A part can't be emptied by hand.
- **No items:** with no active items and nothing planned, the week page shows only the link to the list.
- **Retired items** stay in saved lunches, marked as retired.
- **Old pages:** as with dinners. A reroll or change is refused if anything in that lunch has changed, pin and unpin only if its items have.
- **Changing an item's group** doesn't move it in lunches already saved.

With ticket 13, which was built at the same time:

- Lunches are under the same week as dinners, so approval covers them, and an approved plan can still be changed. The app doesn't fill an approved plan by itself.
- Approval is refused if a dinner or a lunch has changed since the page was opened. The form sends `lunches_seen` as well as `seen`, and `WeekPlans::approve()` checks both under the lock.
- Before approving, the page says how many lunches have a part missing, unless the household has no active lunch items.

For ticket 16:

- One day's kids' lunch is `templates/week-lunch.php`, a `div.lunch` inside the day's `<li>`. Put the leftover lunch beside it, without a nested list, and use its own class names: the tests read `class="dinner"`, `class="pinned"` and `class="lunch-pinned"`.
- Lunch routes are under `/weeks/{date}/lunches/`, and `week.js` treats any form under that path as a kids' lunch change. Extend that for the adults' lunch.

For ticket 17:

- `LunchPlans::saved()` gives each weekday's item ids by group, and `LunchItems::all()` the items. An item with ingredients needs those bought, with amounts as typed; one without any is bought by its name. A part may be null, and a retired item that is still planned counts.

