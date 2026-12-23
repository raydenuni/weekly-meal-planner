<?php

declare(strict_types=1);

namespace MealPlanner;

/** A review that can't be saved until someone decides about flagged ingredients or looks at a swap again. */
final class UnresolvedFlags extends InvalidInput
{
    /** @param list<int> $changedSwaps positions of the rows whose ingredient changed under a swap */
    public function __construct(string $message, public readonly array $changedSwaps)
    {
        parent::__construct($message);
    }
}
