# 02: Sign in with the shared password

Status: ready-for-agent
Blocked by: 01 (Basic page on DreamHost)

Spec: `.scratch/first-version/spec.md`. User stories: 1, 2.

## What to build

An adult enters the household's shared password once on their phone and stays signed in. Nobody else can see any household page.

## Acceptance criteria

- [ ] The correct password signs in; a wrong one gives a clear message
- [ ] Every page except sign-in requires a session, and signed-out requests are sent to sign-in
- [ ] The session lasts across browser restarts, using a secure, HTTP-only cookie
- [ ] Repeated wrong passwords are limited, and the limit eases after a while
- [ ] The password is stored only as a hash, with documented steps to set or change it
- [ ] Signing out works, and forms that change data are protected against cross-site requests
