# 03: Household profiles

Status: resolved
Blocked by: 02 (Sign in with the shared password)

Spec: `.scratch/first-version/spec.md`. User stories: 3 (preferences), 4, 5, 6, 7.

## What to build

An adult can add, edit and remove a profile for each household member, and record that person's likes, dislikes and allergies. Any adult can edit any profile without switching between people.

## Acceptance criteria

- [x] A profile needs only a first name or nickname, and asks for no other personal details
- [x] Liked and disliked ingredients can be added and removed
- [x] Allergies are recorded and shown separately from dislikes
- [x] Removing a profile asks for confirmation
- [x] There is no "current profile", and the app doesn't record which adult made a change

## Comments

2026-12-23: Choices the spec left open: names must be different from each other; several ingredients can be added at once with commas; liking an ingredient removes it from that person's dislikes, and the other way round, while allergies are independent of both.
