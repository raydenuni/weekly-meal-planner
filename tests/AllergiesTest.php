<?php

declare(strict_types=1);

namespace MealPlanner\Tests;

use PHPUnit\Framework\Attributes\DataProvider;

/** Which ingredients keep a meal out of the plan. */
final class AllergiesTest extends AppTestCase
{
    use PlansWeeks;

    private Browser $browser;

    /** @return array<string, array{string, list<string>, list<string>}> an allergy, what must be kept out, and up to 7 foods that are fine */
    public static function allergies(): array
    {
        return [
            'nuts' => [
                'Nuts',
                ['Cashews', 'chopped WALNUTS', 'Hazelnut spread', 'peanut butter', 'pine nuts', 'Green pesto', 'marzipan', 'almond milk', 'mixed nuts (unsalted)', 'Pecan pie', 'vegan cheese', 'almond milk chocolate'],
                ['Coconut milk', 'Butternut squash', 'Nutmeg', 'Doughnuts', 'Water chestnuts', 'Chestnut mushrooms', 'Nut-free granola'],
            ],
            'cashew nuts' => ['cashew nuts', ['Cashews', 'Mixed nuts', 'nut roast', 'Pistachios', 'pesto', 'cashew cream'], ['Pine nuts', 'Almonds', 'Coconut', 'Brazil nuts', 'Peanuts']],
            'peanut' => ['peanut', ['Peanuts', 'salted pea-nuts', 'mixed nuts', 'satay sauce', 'groundnut oil', '2 tbsp PB'], ['Garden peas', 'Beans', 'Almonds', 'Pears']],
            'dairy' => [
                'Dairy',
                ['Parmesan', 'crème fraîche', 'Cheddar cheese', 'Cheeseburgers', 'buttermilk', 'Greek yoghurt', 'ghee', 'paneer cubes', 'lactose-free milk', 'butter or vegan butter', 'Milk chocolate', 'coconut cream cheese', 'non-dairy creamer', 'cheese, 1 bag'],
                ['Coconut milk', 'Oat milk', 'Butter beans', 'Peanut butter', 'Butter (vegan)', 'Dairy-free cheese', 'Cream of tartar'],
            ],
            "cow's milk" => ["cow's milk", ['Mozzarella', 'Butter', 'Double cream'], ['Soya milk', 'Rice']],
            'parmesan' => ['parmesan', ['Parmesan shavings', 'Grated cheese', 'Pesto'], ['Tomatoes', 'Vegan cheese']],
            'gluten' => [
                'gluten',
                ['Plain flour', 'Spaghetti', 'Breadcrumbs', 'pearl barley', 'couscous', 'soy sauce', 'naan', 'Porridge oats', 'seitan', 'gluten-free flour or plain flour', 'Burger buns', 'wheat-free bread', 'not gluten-free pasta'],
                ['Rice flour', 'Cornflour', 'Buckwheat', 'Gluten-free pasta', 'Flour (gluten free)', 'Rice noodles', 'Goats cheese'],
            ],
            'wheat' => ['Wheat', ['self-raising flour', 'Wholewheat pasta', 'bulgur', 'tortillas', 'gluten-free flour'], ['Buckwheat', 'Quinoa', 'Corn tortillas', 'Wheat-free pasta', 'Pearl barley']],
            'spelt' => ['spelt', ['Spelt flakes', 'Flour', 'Bread'], ['Potatoes', 'Rice']],
            'egg' => [
                'egg',
                ['Eggs', 'free-range eggs', 'Mayonnaise', 'egg noodles', 'Meringue', 'Quorn pieces', 'eggnog', 'Eggs and dairy-free cheese'],
                ['Eggplant', 'Egg-free mayonnaise', 'Vegan mayo', 'Nutmeg', 'Reggiano', 'Rice noodles', 'Eggless mayo'],
            ],
            'mayonnaise' => ['mayonnaise', ['mayo', 'Eggs'], ['Eggplant', 'Rice']],
            'soy' => ['Soy', ['Tofu', 'soya mince', 'Edamame beans', 'Miso paste', 'tamari', 'soybean oil', 'Beancurd'], ['Kidney beans', 'Green beans', 'Rice', 'Chickpeas']],
            'sesame' => ['sesame seeds', ['Tahini', 'Hummus', 'sesame oil', 'mixed seeds', "Za'atar", 'halva'], ['Cumin seeds', 'Sunflower seeds', 'Pumpkin seeds', 'Rice']],
            'shellfish' => ['shellfish', ['Prawns', 'crabmeat', 'oyster sauce', 'Mussels', 'seafood mix', 'kimchi'], ['Oyster mushrooms', 'Crab apples', 'Salmon', 'Vegan prawns']],
            'prawns' => ['prawns', ['Shrimp paste', 'Shellfish', 'crab'], ['Rice', 'Tuna']],
            'fish' => ['fish', ['Salmon', 'swordfish', 'Anchovies', 'Worcestershire sauce', 'seafood'], ['Prawns', 'Vegan fish sauce', 'Rice']],
            'nightshades' => ['nightshades', ['Tomatoes', 'New potatoes', 'Aubergine', 'red pepper', 'Peppers', 'smoked paprika'], ['Sweet potato', 'Black pepper', 'Courgette', 'Rice']],
            'celery' => ['celery', ['Celeriac', 'vegetable stock cube', 'celery salt', 'Celery seeds'], ['Cucumber', 'Lettuce']],
            // Anything a person types, with no list to help.
            'plurals' => ['Strawberries', ['strawberry jam', 'STRAWBERRY'], ['Raspberries', 'Blueberries']],
            'more plurals' => ['potato', ['Potatoes', 'potato starch'], ['Tomatoes', 'Rice']],
            'accents' => ['jalapeno', ['Jalapeños', "jalapen\u{303}o peppers"], ['Parsnips', 'Rice']],
            'accents typed' => ['Açaí', ['acai powder'], ['Rice', 'Curry powder']],
            'another name' => ['eggplant', ['Aubergines', 'Egg plant'], ['Eggs', 'Rice']],
            'qualified' => ['raw tomatoes (severe)', ['Tomato', 'passata', 'cherry tomatoes'], ['Potatoes', 'Raw carrots']],
            'vague words' => ['sunflower oil', ['Sunflower seeds'], ['Olive oil', 'Rice']],
            'short words' => ['pear', ['Pears', 'tinned pears'], ['Pearl barley', 'Peas', 'Peaches']],
            'apple' => ['apple', ['Applesauce', 'cooking apples'], ['Pineapple', 'Rice']],
            'two in one' => ['eggs and milk', ['Eggs', 'Cheddar'], ['Rice', 'Lentils']],
            'gluten-free' => ['gluten-free', ['Bread'], ['Rice']],
            'oats' => ['oats', ['Oatmeal', 'oatcakes'], ['Goats cheese', 'Rice']],
            'green beans' => ['green beans', ['Green bean', 'mixed beans'], ['Kidney beans', 'Green peppers']],
            'chickpeas' => ['chickpeas', ['Hummus', 'chick peas', 'mixed beans'], ['Kidney beans', 'Rice']],
            'chilli' => ['chilli', ['Chili flakes', 'Jalapeños', 'sriracha'], ['Garlic', 'Rice']],
            'not a word' => ["\u{1F95C}", ['Rice', 'Peanuts'], []],
            'unknown' => ['quinoa', ['Tricolour quinoa', 'quinoaflakes'], ['Rice', 'Millet']],
        ];
    }

    /**
     * @param array<string> $kept
     * @param list<string> $fine
     */
    #[DataProvider('allergies')]
    public function testMealsWithAnAllergenAreKeptOutOfThePlan(string $allergy, array $kept, array $fine): void
    {
        $this->browser = $this->openAppSignedIn();
        $this->liveIn('Europe/London');
        $this->addProfile('Robin');
        $this->addAllergy('/profiles/1', $allergy);
        $names = [];
        foreach ([...array_values($kept), ...$fine] as $i => $ingredient) {
            $names["Dinner $i"] = $ingredient;
            $this->addQuickMeal("Dinner $i", ['Salt', $ingredient]);
        }

        // With at most 7 allowed meals, each must be planned before any is repeated.
        $planned = array_unique(array_filter(self::dinners($this->browser->get('/'))));
        $planned = array_values(array_map(static fn (string $name) => $names[$name], $planned));

        sort($planned);
        sort($fine);
        self::assertSame($fine, $planned);
    }

    public function testTheNameOfAQuickMealAndItsAmountsCountToo(): void
    {
        $this->browser = $this->openAppSignedIn();
        $this->liveIn('Europe/London');
        $this->addProfile('Robin', 'nuts');
        $this->addProfile('Sam', 'dairy, kiwi');
        $this->addQuickMeal('Cheese toasties', ['Bread', 'Filling']);
        $this->browser->post('/quick-meals', ['name' => 'Bowl', 'ingredient_name' => ['Butter'], 'ingredient_amount' => ['or peanut butter']]);
        $this->addQuickMeal('Kiwi salad', ['Lettuce']);
        $this->addQuickMeal('Rice and peas');

        self::assertSame(['Rice and peas'], array_values(array_unique(self::dinners($this->browser->get('/')))));
    }
}
