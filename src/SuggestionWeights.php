<?php

declare(strict_types=1);

namespace MealPlanner;

/**
 * Every number that decides how likely a meal is to be suggested. Tune suggestions here, and nowhere else.
 *
 * Each allowed meal gets a weight for each day: the parts below multiplied together. A part of 1 changes nothing, 2
 * makes the meal twice as likely as it would be, and 0.5 half as likely. Meals are then drawn at random by weight.
 * No part may be 0, so that every meal keeps some chance.
 */
final class SuggestionWeights
{
    /**
     * Taste. A meal that everyone loves is this many times as likely as one nobody has an opinion on, and one that
     * everyone gives a thumbs down is as many times less likely.
     */
    public const TASTE = 4.0;

    /** What each rating says, from -1 to 1. No rating and no preference is 0, so new meals beat disliked ones. */
    public const RATINGS = ['love' => 1.0, 'up' => 0.6, 'okay' => 0.05, 'down' => -1.0];

    /** What having an ingredient that someone likes or dislikes says, on the same scale. It counts once, not per ingredient. */
    public const LIKED_INGREDIENT = 0.5;
    public const DISLIKED_INGREDIENT = -0.7;
    /** How much of that is left once the person has rated the meal itself, which says more. */
    public const INGREDIENTS_WHEN_RATED = 0.25;

    /**
     * How much the least happy person counts on their own; the rest is the average of everyone. At 0 one strong
     * dislike is lost in the average, and at 1 it decides alone. At 0.25, two people liking a meal and one disliking
     * it cancel out.
     */
    public const LEAST_HAPPY = 0.25;

    /**
     * Days between this day and the nearest other time that the meal is eaten or planned, and what that does.
     * In between, it's worked out in proportion. The last one also holds for anything longer.
     */
    public const DAYS_APART = [1 => 0.002, 2 => 0.02, 4 => 0.05, 7 => 0.12, 14 => 0.45, 21 => 0.8, 28 => 1.0, 42 => 1.35, 63 => 1.6];

    /** A meal that hasn't been eaten yet, once the household has eaten something. Before that it's 1 for all. */
    public const NEVER_EATEN = 1.4;

    /** For each time beyond the first that a meal was eaten or planned in this many days. */
    public const OFTEN_DAYS = 56;
    public const OFTEN = 0.85;

    /** Being rerolled away once, on its own or with the whole week. Several times multiply. */
    public const REROLLED_DAY = 0.5;
    public const REROLLED_WEEK = 0.85;
    /** After this many days a reroll counts half as much, after twice as many a quarter, and so on. */
    public const REROLL_HALF_LIFE_DAYS = 21;
    /** Rerolls never push a meal below this. */
    public const REROLLED_LEAST = 0.25;

    /** A meal that is quick to make, Monday to Friday. */
    public const QUICK_ON_WEEKNIGHTS = 1.6;

    /** For each other dinner of the week made mainly of the same things, or less for some of the same, but never below the least. */
    public const SAME_MAIN_INGREDIENTS = 0.45;
    public const SAME_MAIN_INGREDIENTS_LEAST = 0.1;

    /** A part must make the meal at least this many times as likely to be given as a reason. */
    public const WORTH_MENTIONING = 1.1;
}
