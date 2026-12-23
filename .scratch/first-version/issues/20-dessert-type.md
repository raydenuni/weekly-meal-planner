# 20: A dessert type for recipes

Status: resolved
Blocked by: 07 (Review a recipe)

Requested by the owner on 2026-12-23. Extends user story 12 in `.scratch/first-version/spec.md`.

- [x] Dessert is a choice in the review, and the app guesses it from names such as "Rum cake"
- [x] Desserts are never suggested, like breakfasts and snacks
- [x] Recipes nobody has reviewed yet are guessed again. Reviewed ones are left alone

## Comments

2026-12-23: The types stay a fixed list in `RecipeType`, not data. Each one means something to the planner: only mains and sides are planned. A type the household made up would have no such meaning. If they want to sort recipes their own way, labels beside the type would fit better.
