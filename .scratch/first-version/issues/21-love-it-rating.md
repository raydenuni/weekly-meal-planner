# 21: A "Love it" rating

Status: resolved
Blocked by: 05 (Rate a meal for everyone)

Requested by the owner on 2026-12-23: a thumbs up didn't separate favourites from meals people merely like. Extends user story 27 in `.scratch/first-version/spec.md`.

- [x] Each person can be rated love it, thumbs up, okay or thumbs down, best first
- [x] A meal everyone loves is suggested more often than one everyone gives a thumbs up
- [x] When everyone loves a meal, the reason says so ("everyone loves it")
- [x] Ratings already recorded keep their meaning

## Comments

2026-12-23: Chose "Love it" (😍) over "two thumbs up": it reads plainly on one button and doesn't look like a double tap.

- Love it now takes the top of the taste scale (1.0) that thumbs up used to hold; thumbs up moved to 0.6. So a meal everyone loves is 4 times as likely as an unrated one, and one everyone gives a thumbs up about 2.3 times, down from 4. The numbers are in `src/SuggestionWeights.php`.
- Existing thumbs up ratings are left as they are. Rate favourites again as love it.
- Love it counts as liking a meal in the other reasons ("most of you like it").
