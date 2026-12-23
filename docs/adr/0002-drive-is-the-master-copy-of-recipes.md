# Google Drive is the master copy of recipes

Recipes stay in the household's Drive folder and the app reads them with view-only access, so people keep writing recipes where they already do. The documents are loosely written, so the app stores its own reviewed details (type, ingredients, vegetarian swaps) beside a cached copy instead of writing back to Drive. When a document changes, the recipe needs another review.

Most of the household's recipes turned out to be PDFs printed from recipe websites, so PDFs and Word files are read as well as Google Docs. The app takes the text out of them itself, in plain PHP: view-only access rules out having Google convert them, and a separate program might not exist on shared hosting.
