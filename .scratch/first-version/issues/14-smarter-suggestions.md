# 14: Smarter suggestions with reasons

Status: resolved
Blocked by: 05 (Rate a meal for everyone), 11 (Change the dinner plan), 13 (Approve a plan and keep meal history)

Spec: `.scratch/first-version/spec.md`. User stories: 6 (using preferences), 26 (using ratings), 30, 33, 34, 36, 37.

## What to build

Suggestions favour meals people like and haven't eaten lately, learn from rerolls, and give a short reason for each pick. Some randomness remains.

Follow the spec's "Suggestion score", "Suggestion choice", "Reroll signal" and "Reasons" decisions.

## Acceptance criteria

- [x] Well-rated meals and liked ingredients are favoured; thumbs down and dislikes make a meal less likely without banning it
- [x] Meals eaten recently or often are less likely
- [x] Meals rerolled away are less likely; a single-day reroll counts more than a week reroll, and the effect fades
- [x] Unrated meals get a fair chance
- [x] Quick-to-make meals are favoured on weeknights, and main ingredients vary across the week
- [x] Each suggested pick shows a short reason that comes from the parts of its score that mattered most
- [x] Allergy, review, pin and no-repeat rules still hold
- [x] All weights live in one place
- [x] Tests check tendencies over many seeds and hard rules, not exact scores

## Comments

### 2026-12-23: built

Tested with invented meals only, at phone width in Chromium, with and without JavaScript. How well the plans suit the household's real meals and ratings isn't known yet.

**Tuning:** every number is in `src/SuggestionWeights.php`, with what it does. Each meal's weight is its parts multiplied together, so 2 means twice as likely and 0.5 half as likely. The foods that are compared for variety are in `src/MainIngredients.php`.

Choices the ticket left open:

- **Several opinions:** a meal's taste is mostly the average of everyone, no opinion counting as neutral, with a quarter of the say going to the least happy person. Two likes and one dislike cancel out; three likes and one dislike still favour the meal a little.
- **Liked and disliked ingredients** count for less than a rating, and less still once that person has rated the meal. Matching is stricter than for allergies: disliking olives doesn't count against olive oil.
- **Recency** looks at the nearest other time a meal is eaten or planned, before or after the day, including the weeks on either side. Days gone by in a week nobody approved count here too, because they were probably eaten. Meal history is unchanged.
- **Rerolls:** a day's reroll halves the chance and a week's takes off 15%, and both halve in effect every three weeks. Rerolling the same meal several times on one date counts once, and rerolls never cut the chance to less than a quarter.
- **Variety** compares foods a dinner can be built around. Common ones such as onion, cheese and tomatoes count only when the meal is named after them. A food that isn't on the list is ignored. Sides aren't compared.
- **Too few meals:** never eaten, then longest ago, still comes first. Weights only decide between equals. Whole-week rerolls keep the first of the most even draws, so weights aren't flattened.
- **Reasons** name the one or two parts that raised the score most. They name nobody and never mention a dislike. When nothing stood out, they say it was a lucky dip. A meal chosen by hand has no reason, and neither do suggestions saved before this ticket. Reasons show on the current and next week, but not beside an allergy warning.
- A reason is what was true when the meal was drawn, and isn't updated when the rest of the week changes.

**Simulation:** four runs of 26 weeks for four invented people, two with 18 meals that could be suggested and two with 9, with regular rerolls.

- With 18 meals, those that everyone liked came up 13 to 17 times, unrated ones 9 to 11, and the one that everyone disliked 3 or 4. None of the 18 vanished. The usual gap was about two weeks, the shortest 3 days.
- With 9 meals, 7 are needed each week, so favourites came up nearly every week and the disliked one 7 to 11 times. The shortest gap was 2 days.
- Weeks repeated about two main ingredients. "You haven't had it for 5 weeks" is rare in a small collection, because few meals wait that long.
