<?php

declare(strict_types=1);

namespace MealPlanner;

use PDO;

/** Lets one person at a time change a saved week, whichever part of it they change. */
final readonly class WeekLock
{
    public function __construct(private PDO $database)
    {
    }

    /**
     * Runs a change in a transaction while no one else can change the week. Everything the change depends on must be
     * read inside it.
     *
     * @template T
     * @param \Closure(): T $change
     * @return T
     */
    public function during(Week $week, \Closure $change): mixed
    {
        $this->database->beginTransaction();
        try {
            // It must be the transaction's first statement, so that what is read next is up to date.
            $lock = $this->database->prepare('SELECT monday FROM week_plans WHERE monday = ? FOR UPDATE');
            $lock->execute([$week->key()]);
            if ($lock->fetch() === false) {
                throw new NotFound("No plan for {$week->key()}.");
            }
            $result = $change();
            $this->database->commit();
            return $result;
        } catch (\Throwable $e) {
            $this->database->rollBack();
            throw $e;
        }
    }
}
