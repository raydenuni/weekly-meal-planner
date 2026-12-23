# Weekly meal planner

Plans a week of vegetarian meals for one household and turns the agreed week into a shopping list.

- Putting it online, and publishing updates: [docs/dreamhost-setup.md](docs/dreamhost-setup.md)
- What it will do: [the spec](.scratch/first-version/spec.md) and its [tickets](.scratch/first-version/issues/)
- Words used in the project: [GLOSSARY.md](GLOSSARY.md)

## Development

Needs PHP 8.3 with `pdo_mysql`, `mbstring`, `curl` and `openssl`, Composer, and MySQL 8 (`mysqld` and `mysql`). The scripts start their own private MySQL server.

| Command | What it does |
| --- | --- |
| `bin/test` | Runs all tests against a temporary database |
| `bin/serve` | Runs the app at http://localhost:8000, keeping its data in `var/` |
| `bin/migrate` | Applies new database changes; safe to run again |
| `bin/configure` | Asks for database details and saves them outside this folder |
| `bin/connect-drive` | Connects the recipe folder in Google Drive, using a service account's key file |
| `bin/set-password` | Sets or changes the household password, and signs every device out |
| `bin/publish` | On the server: gets the latest version and updates the database |

Database changes are numbered files in `database/migrations/`, such as `001-create-profiles.sql`. Each holds **one** SQL statement, because MySQL can't undo a table change that fails partway. Never edit a file once it has been published; add another.

From ticket 04 on, numbers start with the ticket's own number, so that work done in parallel doesn't clash: ticket 04 uses `040` to `049`, and ticket 12 uses `120` to `129`.

Tests never contact Google. `tests/fixtures/fake-google.php` is a small server that stands in for it, and the `google` setting, used only in tests, points the app there.

Ingredients that may not be vegetarian are flagged during review, using the word list in `src/MeatWords.php`. Add a word there when one is missed; recipes it flags go back for review by themselves.

What each allergy covers is listed in `src/AllergyWords.php`: "nuts" includes cashews, and "bread" means wheat. Add a word there when one is missed, with a test in `tests/AllergiesTest.php`.

How likely each meal is to be suggested depends on ratings, preferences, meal history, rerolls and variety. All the numbers are in `src/SuggestionWeights.php`. The foods compared for variety are in `src/MainIngredients.php`: add one there when a week has too much of it.

The shopping list is worked out from the approved plan each time it's shown. Which names count as the same item, and the form of a copied line, are in `src/ShoppingList.php`.

Plans are drawn at random. Tests can fix the outcome with the `seed` setting, as they stop the clock with `clock`.

The app has no runtime packages, so Composer isn't needed on the server. Only `public/` is served to the web.
