# 13: Approve a plan and keep meal history

Status: resolved
Blocked by: 12 (Sides and special days)

Spec: `.scratch/first-version/spec.md`. User stories: 46, 47, 54, 55, 56, 57.

## What to build

A planner approves the week so everyone knows it's final, and can still change it. Once a day passes, its meal counts as eaten unless someone marks it skipped or records what was eaten instead.

## Acceptance criteria

- [x] A plan clearly shows whether it is a draft or approved
- [x] An approved plan can still be changed and stays approved
- [x] Meals in approved plans count as eaten once their day has passed in the household's time zone; drafts never count
- [x] A meal can be marked skipped, or replaced with what was actually eaten, and either can be undone
- [x] A replacement can be an existing meal or a short written note
- [x] Eating out, leftovers and empty days don't count as eating a new meal
- [x] Past weeks can be browsed, including meals since retired or removed from Drive

## Comments

### 2026-12-23: built

Tested with invented meals only, at phone width in Chromium. Every new page uses plain forms and links, so it works without JavaScript. Not tried with a real screen reader.

Choices the ticket left open:

- **Empty days:** a week can be approved with days that have no dinner, and the page says how many. They count as nothing eaten. The app no longer fills them by itself once the plan is approved; a person still can.
- **Approving:** covers the whole week. It can't be undone. A page from before the plan changed is refused. Next week, the current week and any past week with a plan can be approved.
- **Late approval:** a past week that was never approved is approved from a confirmation page, reached from the week's page, because it can't be taken back. Past week pages still have no forms of their own.
- **What can be recorded:** today and earlier days, in the current week (approved or not) and in past approved weeks. A record on a draft counts only if the week is approved.
- **Where:** each such day has a "What we ate" link to its own page: skipped, ate a meal from the list, ate something else (a note of up to 200 characters), or undo. The plan stays as it was.
- **Days without a planned dinner** (eating out, leftovers, empty) can't be skipped, but can record a meal or a note.
- **A record belongs to the date**, not to the planned meal. It stays if the day's dinner is changed or moved, until someone undoes it. "Reroll unpinned days" leaves recorded days alone.
- **A replacement has no side.** The planned side doesn't count.
- **Leftovers:** a skipped dinner leaves none, and neither does a note, because the app can't name it. A replacement meal leaves leftovers of that meal, without a side, because it's what was really eaten. That includes quick meals, as for planned dinners.
- **Too few meals:** when there are fewer meals than days to fill, those never eaten come first, then those eaten longest ago. With enough meals the draw is as before. Rerolls stay random, so that they still offer something different.

For ticket 14: `MealHistory::lastEaten($today)` gives the date each meal or side was last eaten, and `timesEaten($today, $days)` how often in the last `$days` days, both by `Meal::key()`. `$today` is the date in the household's time zone and doesn't count. `Planner::fill()` already takes `lastEaten`, but only uses it when there are too few meals; `WeekPlans::draft()` and `mark()` pass it through.

For ticket 16: `MealHistory::cookedOn($day)` says what is cooked on a night, across weeks, with records applied. It gives `meal`, `side` and, when there is no meal, `why`. It replaces `WeekPlans::nightBefore()`, so look up the date before yourself.

For ticket 17: `WeekPlans::isApproved($week)` says whether there is a list. Records don't change what was planned.
