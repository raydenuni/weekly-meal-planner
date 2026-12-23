# 02: Sign in with the shared password

Status: resolved
Blocked by: 01 (Basic page on DreamHost)

Spec: `.scratch/first-version/spec.md`. User stories: 1, 2.

## What to build

An adult enters the household's shared password once on their phone and stays signed in. Nobody else can see any household page.

## Acceptance criteria

- [x] The correct password signs in; a wrong one gives a clear message
- [x] Every page except sign-in requires a session, and signed-out requests are sent to sign-in
- [x] The session lasts across browser restarts, using a secure, HTTP-only cookie
- [x] Repeated wrong passwords are limited, and the limit eases after a while
- [x] The password is stored only as a hash, with documented steps to set or change it
- [x] Signing out works, and forms that change data are protected against cross-site requests

## Comments

2026-12-23: Choices the spec left open: a device stays signed in for 180 days after it was last used; five wrong passwords from one internet connection (or 100 overall) pause sign-in for 15 minutes; changing the password signs every device out.
