# Where things stand

Last updated 2026-12-23.

- The first version is live on the owner's DreamHost, connected to their Google Drive. Tickets 01 to 21 are resolved.
- Tickets 19 (PDFs and Word files) and 20 (dessert type) are on `main`. The owner hasn't confirmed publishing them with `bin/publish`, or that the PDFs load on DreamHost.
- Next for the owner: profiles with allergies first, then quick meals, then reviewing recipes, starting with favourite dinners.

## Not confirmed yet

- Loading about 65 files on DreamHost. It will probably take several refreshes, because each one stops after 20 seconds.
- Word files need PHP's zip extension on the server. Without it they load empty and the error log says why.
- How AnyList treats the amounts in brackets on a pasted shopping list (`ShoppingList::line()` sets the format).
- Use on a real phone or with a screen reader.

## Ideas mentioned, not requested

Don't start these unless the owner asks.

- Sending the shopping list straight to AnyList: gets its own spec first. See `docs/adr/0003-anylist-through-an-unofficial-library.md`.
- A button to split a file with two recipes (ticket 19).
- Labels the household makes up, beside the fixed recipe types (ticket 20).
- Planning an occasional dessert.

## Working with the owner

- Push straight to `main`. No pull requests unless they ask.
- Keep updates short and in plain language.
- Never ask for passwords or keys in chat, and keep real household recipes and data out of the repository.
