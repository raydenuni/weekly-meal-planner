<?php

declare(strict_types=1);

namespace MealPlanner;

/** A recipe's text or details changed after a person opened them, so what they sent may be out of date. */
final class RecipeChanged extends \RuntimeException
{
}
