<?php

declare(strict_types=1);

namespace MealPlanner;

enum FoodKind: string
{
    case Allergy = 'allergy';
    case Like = 'like';
    case Dislike = 'dislike';
}
