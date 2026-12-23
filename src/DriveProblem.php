<?php

declare(strict_types=1);

namespace MealPlanner;

/** Google Drive couldn't be read. The message is shown to people, so it never holds Google's own error text. */
final class DriveProblem extends \RuntimeException
{
    /** @param bool $isWholeDrive false when other documents may still be readable */
    public function __construct(string $message, public readonly bool $isWholeDrive = true)
    {
        parent::__construct($message);
    }
}
