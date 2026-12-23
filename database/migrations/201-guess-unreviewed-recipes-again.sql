-- Nobody has corrected these yet, so they can take the new guesses. The revision stops a review page that's already open.
UPDATE recipes SET drafted_type = NULL, revision = revision + 1 WHERE reviewed_at IS NULL;
