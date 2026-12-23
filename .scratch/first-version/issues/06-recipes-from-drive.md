# 06: Read recipes from Google Drive

Status: resolved
Blocked by: 02 (Sign in with the shared password)

Spec: `.scratch/first-version/spec.md`. User stories: 8, 9, 10, 11, 18.

## What to build

A cook taps refresh, and the recipes in the household's Drive folder appear in the app with their text and a link to the original document. If Drive can't be reached, the app says so and keeps the recipes already loaded.

See ADR 0002. Changed and missing documents get their full handling in 09; until then, never delete a stored recipe.

## Needed from the owner

A Google service account, with only the "Recipes" folder shared with it as a viewer. Build and test with the fake folder without waiting; checking a real refresh needs this and the live site from 01.

Never ask for passwords or keys in chat, and never commit them.

## Acceptance criteria

- [x] Refresh loads every Google Doc in the folder, including when results span several pages
- [x] The app uses a service account with view-only access, and reads only the one configured folder
- [x] The service account key is outside the web root and the repository
- [x] A failed or incomplete refresh shows a clear message and removes nothing
- [x] The time of the last successful refresh is shown
- [x] Each recipe shows its stored text and opens the original document
- [x] Tests use a fake folder with invented recipes in a loose style: vague amounts, notes mixed with steps, and one with no ingredient list
- [x] Written steps, for someone who isn't a developer, cover creating the service account, sharing the folder with it as a viewer, and adding the key safely

## Comments

### 2026-12-23: built, not yet tried with real Google

The criteria are met against a stand-in for Google (`tests/fixtures/fake-google.php`), which checks the signed request, the view-only scope and the folder query. The owner's service account doesn't exist yet, so no real refresh has been run.

Choices the ticket left open:

- **What is read:** Google Docs directly inside the folder. Subfolders, shortcuts, PDFs and Word files are skipped, and shared drives aren't supported.
- **Where the key is kept:** in the private settings file, beside the database details. `bin/connect-drive` checks the uploaded key file, saves its contents there and deletes the uploaded copy. `bin/configure` keeps these settings.
- **What a partly failed refresh does:** if the list of documents is incomplete, nothing changes. If one document can't be read, the others are still saved and the page names the unreadable one.
- **Speed:** documents whose Drive version number hasn't changed aren't read again. After 20 seconds a refresh stops starting new documents and asks the cook to refresh again, because shared hosting may cut off a long request.
- **Times:** shown as "3 hours ago", because the app has no household time zone setting yet.
- **Missing documents:** their recipes stay in the list, unmarked, until ticket 09.

For ticket 09:

- `recipes.drive_id` is the Drive document id, with capital letters kept distinct.
- `GoogleDrive::documents()` returns the complete list or throws. It checks the folder first, so an unshared or binned folder is a failure and not an empty list.
- A refresh was complete only when `Recipes::refresh()` reaches its last statement, which sets `recipe_refresh.succeeded_at`. That is the place to mark missing recipes as removed.
- A new Drive version doesn't prove the text changed, since renaming also changes it. Compare the text itself.

Still to check with real Google:

- That a real key is accepted, and that the folder check, list and text export behave as documented.
- How real text exports look, including tables, checklists and documents with several tabs.
- The codes Google sends for "API not enabled" and "too many requests". The first came from user reports, not Google's documentation. An unexpected code still fails safely, with a more general message.
- Whether 20 seconds suits DreamHost's own time limit.

Google's and DreamHost's help sites were blocked where this was built. The API calls were checked against the API description inside Google's official Python packages. The setup steps were checked only against search summaries of Google's help pages. These steps weren't confirmed: the exact "New project" wording, that no payment card is asked for, that keys can be created by default on a personal Google account, and copying the file to DreamHost with `scp`.
