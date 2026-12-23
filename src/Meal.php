<?php

declare(strict_types=1);

namespace MealPlanner;

/** A quick meal or recipe as something to plan. */
final readonly class Meal
{
    /**
     * @param list<array{name: string, amount: ?string}> $foods what to check for allergies: the ingredients to buy,
     *     any that a recipe's new text adds, and a quick meal's own name. Not a shopping list
     * @param bool $confirmed whether a person has confirmed the ingredients as they are now
     * @param bool $gone whether it was retired or removed since, so it's only kept for plans that have it
     * @param bool $quick whether it's quick to make, as every quick meal is
     */
    public function __construct(
        public MealKind $kind,
        public int $id,
        public string $name,
        public array $foods,
        public bool $confirmed = true,
        public bool $gone = false,
        public bool $quick = false,
    ) {
    }

    public function key(): string
    {
        return $this->kind->key($this->id);
    }

    public function path(): string
    {
        return $this->kind->path($this->id);
    }
}
