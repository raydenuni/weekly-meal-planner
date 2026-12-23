# 01: Basic page on DreamHost

Status: resolved
Blocked by: None (can start immediately)

Spec: `.scratch/first-version/spec.md`. User stories: none directly; foundation for all of them.

## What to build

Opening the app's address on a phone shows a basic page over HTTPS that confirms the app can reach its database. The same page runs locally and in the tests. Publishing an update is a short, repeatable, documented procedure.

This ticket also sets up what later tickets rely on: database schema changes that can be applied repeatably, configuration and secrets kept outside the web root and the repository, and tests that send requests to the app's HTTP interface using a real test database. Later tickets add fakes for Drive, the clock and randomness at the edges.

## Needed from the owner

A domain or subdomain, a MySQL database, and a DreamHost user that can upload files. The app can be built and tested locally without these, but the ticket isn't done until the page is live.

Never ask for passwords or keys in chat, and never commit them.

## Acceptance criteria

- [x] The page renders well at phone width and reports whether the database is reachable, without revealing connection details
- [x] A database failure shows a plain error page, not a stack trace or credentials
- [x] An HTTP-level test covers the page against a real test database, and one documented command runs all tests
- [x] Schema changes are applied by one repeatable command that is safe to run twice
- [x] Only the public entry point and assets are inside the web root; secrets are ignored by git and an example configuration has placeholders only
- [x] The PHP version and extensions used are confirmed to be available on the owner's DreamHost plan
- [x] Written steps, for someone who isn't a developer, cover the DreamHost setup, adding secrets safely, publishing an update and checking it worked
- [x] The page is live over HTTPS at the owner's address, and plain HTTP redirects to it

## Comments

2026-12-23: Built and tested in development, including under Apache with the layout used on DreamHost. What remains is for the owner: follow `docs/dreamhost-setup.md`. The first `bin/publish` confirms the PHP version and extension on the server; the last step of the guide confirms HTTPS and the redirect. Tick the two open boxes then.

2026-12-23: The owner set it up on DreamHost and connected Google Drive. They confirmed that the page is live over HTTPS, that plain HTTP redirects to it, and that `config.example.php` is not served. The app running there shows that the PHP version and extensions are available.
