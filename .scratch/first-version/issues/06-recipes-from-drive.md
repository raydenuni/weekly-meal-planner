# 06: Read recipes from Google Drive

Status: ready-for-agent
Blocked by: 02 (Sign in with the shared password)

Spec: `.scratch/first-version/spec.md`. User stories: 8, 9, 10, 11, 18.

## What to build

A cook taps refresh, and the recipes in the household's Drive folder appear in the app with their text and a link to the original document. If Drive can't be reached, the app says so and keeps the recipes already loaded.

See ADR 0002. Changed and missing documents get their full handling in 09; until then, never delete a stored recipe.

## Needed from the owner

A Google service account, with only the "Recipes" folder shared with it as a viewer. Build and test with the fake folder without waiting; checking a real refresh needs this and the live site from 01.

Never ask for passwords or keys in chat, and never commit them.

## Acceptance criteria

- [ ] Refresh loads every Google Doc in the folder, including when results span several pages
- [ ] The app uses a service account with view-only access, and reads only the one configured folder
- [ ] The service account key is outside the web root and the repository
- [ ] A failed or incomplete refresh shows a clear message and removes nothing
- [ ] The time of the last successful refresh is shown
- [ ] Each recipe shows its stored text and opens the original document
- [ ] Tests use a fake folder with invented recipes in a loose style: vague amounts, notes mixed with steps, and one with no ingredient list
- [ ] Written steps, for someone who isn't a developer, cover creating the service account, sharing the folder with it as a viewer, and adding the key safely
