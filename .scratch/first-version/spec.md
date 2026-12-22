# Spec: first version of the weekly meal planner

Status: needs-triage

Awaiting the owner's review. Change to `ready-for-agent` once approved. Terms are defined in `GLOSSARY.md`.

## Problem Statement

Deciding what a vegetarian household will eat each week takes effort, and it's easy to fall back on the same few meals. People like different things, and nobody remembers what was eaten recently or who enjoyed it. Lunches follow different rules from dinners. Once the meals are chosen, someone still has to work out what to buy, from recipes with loosely written amounts.

## Solution

A phone-first website that drafts a week plan from the household's own recipes and quick meals. It favours meals people rate well and haven't eaten lately, and gives a short reason for each pick. The adults pin what they like, reroll the rest, and approve the plan. Only adults use the app; they record ratings and preferences for everyone, kids included. The app then produces a shopping list to check and copy.

## User Stories

### Signing in and profiles

1. As an adult, I want one login shared by the adults, so that nobody has to manage separate accounts.
2. As a household member, I want to stay signed in on my phone, so that the plan is quick to open.
3. As an adult, I want to record ratings and preferences for any profile without switching between people, so that I can enter everyone's opinions in one go.
4. As a parent, I want to create a profile with just a first name or nickname, so that kids' tastes count without storing personal details or giving them access.
5. As a household member, I want to edit or remove a profile, so that the household stays up to date.
6. As a household member, I want to record ingredients I like or dislike, so that suggestions suit me.
7. As a household member, I want to record allergies separately from dislikes, so that they are always respected.

### Recipes

8. As a cook, I want recipes read from our Google Drive folder, so that I can keep writing them where I do now.
9. As a cook, I want the app to have view-only access to that one folder, so that it can't change recipes or see my other files.
10. As a cook, I want to refresh recipes on demand, so that new and edited ones appear when I need them.
11. As a cook, I want to know when a refresh fails, and still use the recipes already loaded, so that a Drive problem doesn't stop planning.
12. As a cook, I want the app to guess whether a recipe is a main, side, breakfast or snack, so that I have less to fill in.
13. As a cook, I want to correct that guess, so that apple sauce is never suggested as a dinner.
14. As a cook, I want the app to pick out the ingredients, so that they can go on the shopping list.
15. As a cook, I want to correct those ingredients in the app, so that loosely written recipes still work.
16. As a cook, I want to review each new recipe once before it can be suggested, so that mistakes don't reach the plan.
17. As a cook, I want an edited recipe flagged for another review with my earlier corrections kept, so that I don't start again.
18. As a cook, I want to open the original document from the app, so that I can cook from it.
19. As a cook, I want a recipe removed from Drive to stop being suggested but stay in meal history, so that past weeks still make sense.
20. As a vegetarian, I want likely meat ingredients flagged, so that a recipe listing chicken bouillon isn't missed.
21. As a cook, I want to record a vegetarian swap for a flagged ingredient, so that the swap goes on the shopping list instead.
22. As a cook, I want to mark a flagged ingredient as fine, so that a false alarm doesn't block a recipe.
23. As a cook, I want to mark a recipe as quick to make, so that it's favoured on weeknights.

### Quick meals

24. As a household member, I want to add a quick meal with a name and a few ingredients, so that tacos or frozen pizza can be planned without a recipe.
25. As a household member, I want to edit or retire a quick meal, so that the choices stay relevant.
26. As a household member, I want quick meals suggested and rated like other meals, so that they're treated equally.

### Ratings

27. As an adult, I want to rate a meal thumbs up, okay or thumbs down for each person on one screen, so that each rating takes one tap.
28. As an adult, I want to change or clear anyone's rating, so that it reflects what they think now.
29. As a household member, I want to see everyone's ratings for a meal, so that we can choose fairly.
30. As a household member, I want a thumbs down to make a meal less likely without banning it, so that one person can't veto everything.
31. As a person with an allergy, I want meals containing that allergen never suggested, so that I can rely on the plan.

### Planning dinners

32. As a planner, I want a draft for Monday to Sunday when I open next week, so that I start from something.
33. As a planner, I want suggestions to favour well-rated meals not eaten lately, so that weeks feel varied and popular.
34. As a planner, I want meals we often reroll away suggested less, so that the app learns from our choices.
35. As a planner, I want some randomness, so that two weeks with similar data don't look identical.
36. As a planner, I want a short reason with each pick, so that I understand it.
37. As a planner, I want unrated meals to get a fair chance, so that new recipes are tried.
38. As a planner, I want a full draft even with few meals, reusing those eaten longest ago, so that a small collection still works.
39. As a planner, I want to pin a meal, so that a reroll leaves it alone.
40. As a planner, I want to reroll one day or every unpinned day, so that I can change as much as I like.
41. As a planner, I want to choose a specific meal for a day, so that I can plan around a craving.
42. As a planner, I want to add an optional side to a main, so that lighter mains become full meals.
43. As a planner, I want to mark a day as eating out, leftovers or empty, so that the plan matches real life.
44. As a planner, I want to move a meal to another day, so that I can adapt.
45. As a household member, I want to see the same plan as everyone else, so that we agree on what's for dinner.
46. As a planner, I want to approve the plan, so that everyone knows it's final and the shopping list is ready.
47. As a planner, I want to change an approved plan, so that I can adapt mid-week.

### Lunches

48. As a parent, I want one lunch planned for all the kids each weekday, so that I only make one kind.
49. As a parent, I want to keep a list of simple items grouped as main item, fruit or veg, and snack, so that lunches are built from things they eat.
50. As a parent, I want kids' lunches to vary through the week, so that they don't get bored.
51. As a parent, I want to pin, reroll or change a kids' lunch, so that it works like dinners.
52. As an adult who eats leftovers, I want my weekday lunch to default to the previous night's dinner, so that food gets used.
53. As an adult who eats leftovers, I want to be told when there was no cooked dinner the night before, so that I can choose something else.

### Meal history

54. As a household member, I want planned meals counted as eaten once their day has passed, so that history needs no effort.
55. As a household member, I want to mark a meal as skipped, so that it doesn't count as eaten.
56. As a household member, I want to record what we ate instead, so that history is accurate.
57. As a household member, I want to look back at past weeks, so that I can find something we enjoyed.

### Shopping list

58. As a shopper, I want a list made from the approved plan, including sides, quick meals and kids' lunches, so that nothing is missed.
59. As a shopper, I want the same ingredient from several meals grouped, so that I can see the total need.
60. As a shopper, I want amounts shown as the recipes wrote them, so that vague amounts aren't turned into false precision.
61. As a shopper, I want to see which meal each item is for, so that I can judge how much to buy.
62. As a shopper, I want to untick things we already have, so that I don't buy them again.
63. As a shopper, I want to add extra items, so that the list covers the whole shop.
64. As a shopper, I want to copy the list as plain text with one item per line, so that I can paste it into AnyList.
65. As a shopper, I want my unticked and extra items kept when the plan changes, so that I don't redo work.

## Implementation Decisions

- **Platform:** PHP and MySQL on the owner's DreamHost shared hosting. No always-running process. See ADR 0001.
- **Pages:** server-rendered, designed for a phone first, with small amounts of JavaScript for pin, reroll and rating.
- **Drive access:** a Google service account with view-only access to the one recipe folder. Its key is stored outside the web root and outside the repository.
- **Recipe source:** Drive holds the recipe text. The app stores a cached copy plus the household's review of it: type, ingredients, swaps and quick-to-make mark. See ADR 0002.
- **Refresh:** started by a person. It compares each document with the cached copy. Changed text sends the recipe back for review with earlier corrections kept. An incomplete or failed refresh never removes recipes.
- **Ingredient extraction:** plain rules, not AI. The result is a draft for a person to confirm. A recipe with no recognisable ingredient lines goes to review with an empty list.
- **Review gate:** only reviewed recipes can be suggested. A flagged meat ingredient must be swapped or marked fine before review can finish.
- **Meat flags:** matched against a maintained word list that includes less obvious items such as gelatin, fish sauce and stock.
- **Allergies:** matched against confirmed ingredients and applied as a hard exclusion to dinners, sides and kids' lunch items. The app helps with planning and isn't a guarantee: people still check labels.
- **Suggestion score:** combines ratings and preferences from all profiles, time since last eaten, how often the meal was eaten recently, how often it was rerolled away, and a weeknight bonus for quick-to-make meals. It also favours a mix of main ingredients across the week.
- **Suggestion choice:** a weighted random draw using that score, without repeating a meal within the week unless there are too few. The weights live in one place so they can be tuned. No machine learning.
- **Reroll signal:** rerolling a single day counts more than rerolling the whole week, and the effect fades with time.
- **Reasons:** generated from the parts of the score that mattered most, so they always match the actual choice.
- **Week:** Monday to Sunday in the household's time zone. A week plan is either a draft or approved.
- **Meal history:** derived from approved plans plus skips and replacements. Drafts never count as eaten.
- **Leftovers:** Monday's leftover lunch looks back to Sunday's dinner in the previous week plan.
- **Shopping list grouping:** by ingredient name, with amounts listed side by side. Units aren't converted or added up.
- **Users:** only adults use the app. Profiles describe people and aren't logins. There is no "current profile", and any adult can edit any profile. The app doesn't record which adult made a change.
- **Sign-in:** one password shared by the adults, stored hashed, with limits on repeated attempts and a long-lived secure session. HTTPS only.
- **Main modules:** recipe source, recipe review, planner, meal history, shopping list, and profiles. The planner takes its data, the current date and its randomness as inputs, so its results can be reproduced.

## Testing Decisions

- A good test describes what a household member sees or can do, and survives a rewrite of the internals.
- **One main seam: the app's HTTP interface.** Tests send requests and check the resulting pages and later behaviour, using a real test database.
- Three things are replaced at the edges: Google Drive with a fake folder, the clock with a fixed date, and randomness with a fixed seed.
- Behaviour to cover: rating a meal for several profiles from one screen, allergy exclusion, the review gate, meat flags and swaps, pins surviving rerolls, small collections, skipped meals, Monday leftovers, failed refreshes, and list edits surviving plan changes.
- Suggestion tests check tendencies and hard rules, not exact scores.
- Test recipes are invented in the style of the real ones: loose amounts, notes mixed with steps, and one with no ingredient list. No real household data goes in the repository.
- There are no earlier tests in this codebase to follow.

## Out of Scope

- Sending the list to AnyList. That is step two and gets its own spec, after a test of whether an unofficial library can run on the shared hosting. See ADR 0003.
- Importing recipes from web links, and AI suggestions.
- Editing Drive documents from the app.
- Planning breakfasts and snacks, beyond storing those recipe types.
- Nutrition, budgets, pantry stock and scaling recipes by number of people.
- Access for children, separate logins, permissions or more than one household.
- Calendar or Todoist connections, notifications and offline use.

## Further Notes

These details were not discussed and are proposed here for the owner to check:

- A recipe must be reviewed once before it can be suggested (stories 16 and 17).
- The leftover lunch is planned Monday to Friday, like the kids' lunches. Other adults' lunches aren't planned.
- Amounts on the shopping list are listed, not added up (story 60).
- Rerolling a single day counts as a stronger signal than rerolling the whole week.

The owner needs to create the Google service account and share the recipe folder with it, and to provide a domain or subdomain and a MySQL database on DreamHost.
