<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Addon;
use App\Models\AddonGroup;
use App\Models\Category;
use App\Models\Item;
use App\Models\ItemVariant;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * 32 real menu items across 6 categories. All prices are PKR minor units (paisa).
 * Rs 100 = 10000. Cost prices are approximate food-cost figures for margin reporting.
 */
class ItemSeeder extends Seeder
{
    /** [category slug, name, description, price Rs, cost Rs, spicy, veg, prep min, featured] */
    private array $items = [
        // Burgers
        ['burgers', 'Classic Smash Burger', 'Double smashed beef patty, cheddar, pickles, house sauce, toasted brioche.', 649, 320, false, false, 12, true],
        ['burgers', 'Zinger Stack Burger', 'Crispy fried chicken fillet, cheese, jalapeno mayo, lettuce, brioche bun.', 549, 260, true, false, 12, true],
        ['burgers', 'BBQ Beef Burger', 'Flame-grilled beef, smoky BBQ glaze, onion rings, cheddar, brioche.', 749, 370, false, false, 14, false],
        ['burgers', 'Mushroom Swiss Burger', 'Beef patty, sauteed mushrooms, Swiss cheese, garlic mayo.', 699, 340, false, false, 14, false],
        ['burgers', 'Chicken Fajita Burger', 'Grilled chicken strips, peppers, fajita spice, chipotle mayo.', 599, 290, true, false, 13, false],
        ['burgers', 'Veggie Crunch Burger', 'Crispy vegetable patty, cheese, mint chutney, lettuce, wholemeal bun.', 449, 200, false, true, 10, false],
        // Fried Chicken
        ['fried-chicken', 'Crispy Broast (2 pc)', 'Brined overnight, pressure-fried, served with fries and garlic sauce.', 499, 230, false, false, 15, true],
        ['fried-chicken', 'Crispy Broast (4 pc)', 'Four pieces of broast with fries, coleslaw and two sauces.', 899, 420, false, false, 18, false],
        ['fried-chicken', 'Hot Wings (6 pc)', 'Tossed in fiery buffalo sauce with ranch dip.', 549, 260, true, false, 14, false],
        ['fried-chicken', 'Chicken Strips (5 pc)', 'Buttermilk strips with honey mustard dip.', 499, 240, false, false, 12, false],
        ['fried-chicken', 'Nashville Hot Chicken', 'Cayenne-brushed fried chicken, pickles, white bread, ranch.', 649, 310, true, false, 15, false],
        ['fried-chicken', 'Popcorn Chicken', 'Bite-size crispy chicken pops with cheese sauce dip.', 399, 180, false, false, 10, false],
        // Pizza
        ['pizza', 'Chicken Tikka Pizza (Small)', 'Tikka chicken, onions, green chillies, mozzarella, desi masala base.', 699, 330, true, false, 20, true],
        ['pizza', 'Chicken Tikka Pizza (Large)', 'Tikka chicken, onions, green chillies, mozzarella, desi masala base.', 1299, 620, true, false, 22, false],
        ['pizza', 'Pepperoni Pizza (Medium)', 'Double pepperoni, mozzarella, oregano, tomato sauce.', 1099, 520, false, false, 20, false],
        ['pizza', 'BBQ Chicken Pizza (Medium)', 'Smoky BBQ chicken, red onion, coriander, mozzarella.', 1149, 540, false, false, 20, false],
        ['pizza', 'Veggie Supreme Pizza (Medium)', 'Capsicum, mushroom, onion, sweetcorn, olives, mozzarella.', 999, 450, false, true, 20, false],
        ['pizza', 'Cheese Blast Pizza (Small)', 'Triple mozzarella, cheddar dust, garlic butter crust.', 799, 360, false, true, 18, false],
        // Wraps & Shawarma
        ['wraps-shawarma', 'Chicken Shawarma Wrap', 'Char-grilled chicken shawarma, garlic sauce, pickles, fries inside.', 349, 160, false, false, 8, true],
        ['wraps-shawarma', 'Beef Shawarma Wrap', 'Slow-roasted beef shawarma, tahini, onions, sumac.', 449, 210, false, false, 9, false],
        ['wraps-shawarma', 'Malai Boti Wrap', 'Creamy malai boti, mint chutney, onions, paratha wrap.', 399, 190, false, false, 10, false],
        ['wraps-shawarma', 'Zinger Wrap', 'Crispy zinger strips, cheese, jalapeno mayo, tortilla wrap.', 449, 210, true, false, 9, false],
        ['wraps-shawarma', 'Falafel Wrap', 'Crisp falafel, hummus, pickled veg, tahini, soft wrap.', 329, 140, false, true, 9, false],
        ['wraps-shawarma', 'Shawarma Platter', 'Chicken and beef shawarma, rice, garlic sauce, salad, pita.', 899, 430, false, false, 15, false],
        // Fries & Sides
        ['fries-sides', 'Masala Fries', 'Fries dusted with chaat masala, imli drizzle, onions.', 249, 90, true, true, 8, true],
        ['fries-sides', 'Cheese Loaded Fries', 'Fries smothered in cheese sauce, jalapenos, chicken bits.', 399, 160, false, false, 10, false],
        ['fries-sides', 'Plain Fries (Regular)', 'Golden, salted, crisp outside and fluffy inside.', 199, 70, false, true, 7, false],
        ['fries-sides', 'Garlic Mayo Fries', 'Fries with roasted garlic mayo and herbs.', 299, 110, false, true, 8, false],
        ['fries-sides', 'Coleslaw', 'Crunchy cabbage and carrot slaw, creamy dressing.', 149, 60, false, true, 5, false],
        ['fries-sides', 'Onion Rings', 'Beer-battered onion rings with BBQ dip.', 299, 120, false, true, 9, false],
        // Drinks & Desserts
        ['drinks-desserts', 'Mint Margarita', 'Fresh mint, lemon, soda, crushed ice.', 199, 70, false, true, 5, false],
        ['drinks-desserts', 'Cold Drink (Can)', 'Chilled soft drink, choice of cola, lemon or orange.', 120, 60, false, true, 2, false],
        ['drinks-desserts', 'Oreo Crunch Shake', 'Thick vanilla shake blended with Oreo crumbs, whipped cream.', 449, 180, false, true, 8, true],
        ['drinks-desserts', 'Chocolate Fudge Brownie', 'Warm fudge brownie with chocolate sauce.', 299, 130, false, true, 6, false],
        ['drinks-desserts', 'Mango Lassi', 'Thick mango lassi, cardamom, pistachio dust.', 249, 90, false, true, 5, false],
        ['drinks-desserts', 'Chocolate Lava Cake', 'Molten-centre chocolate cake, served warm.', 349, 150, false, true, 8, false],
    ];

    public function run(): void
    {
        $categories = Category::all()->keyBy('slug');

        foreach ($this->items as [$slug, $name, $description, $priceRs, $costRs, $spicy, $veg, $prep, $featured]) {
            Item::firstOrCreate(
                ['slug' => Str::slug($name)],
                [
                    'category_id' => $categories[$slug]->id,
                    'name' => $name,
                    'description' => $description,
                    'base_price_minor' => $priceRs * 100,
                    'cost_price_minor' => $costRs * 100,
                    'is_available' => true,
                    'is_featured' => $featured,
                    'is_spicy' => $spicy,
                    'is_vegetarian' => $veg,
                    'prep_time_minutes' => $prep,
                    'sort_order' => 0,
                ],
            );
        }

        $this->seedAddons();
        $this->seedVariants();
    }

    private function seedAddons(): void
    {
        $toppings = AddonGroup::firstOrCreate(['name' => 'Extra Toppings'], ['min_select' => 0, 'max_select' => 5]);
        foreach ([['Extra Cheese', 8000], ['Jalapenos', 5000], ['Extra Patty', 20000], ['Fried Egg', 6000], ['Beef Bacon', 12000]] as [$name, $price]) {
            Addon::firstOrCreate(['addon_group_id' => $toppings->id, 'name' => $name], ['price_minor' => $price, 'is_available' => true]);
        }
        $sauces = AddonGroup::firstOrCreate(['name' => 'Extra Sauces'], ['min_select' => 0, 'max_select' => 3]);
        foreach ([['Garlic Sauce', 3000], ['Cheese Sauce', 5000], ['BBQ Sauce', 3000], ['Ranch Dip', 4000]] as [$name, $price]) {
            Addon::firstOrCreate(['addon_group_id' => $sauces->id, 'name' => $name], ['price_minor' => $price, 'is_available' => true]);
        }
        $drinks = AddonGroup::firstOrCreate(['name' => 'Add a Drink'], ['min_select' => 0, 'max_select' => 1]);
        Addon::firstOrCreate(['addon_group_id' => $drinks->id, 'name' => 'Cold Drink Can'], ['price_minor' => 10000, 'is_available' => true]);

        Item::whereHas('category', fn ($q) => $q->where('slug', 'burgers'))->each(
            fn (Item $item) => $item->addonGroups()->syncWithoutDetaching([$toppings->id, $sauces->id, $drinks->id])
        );
        Item::whereHas('category', fn ($q) => $q->where('slug', 'fried-chicken'))->each(
            fn (Item $item) => $item->addonGroups()->syncWithoutDetaching([$sauces->id, $drinks->id])
        );
    }

    private function seedVariants(): void
    {
        $pizza = Item::where('name', 'Pepperoni Pizza (Medium)')->first();
        if ($pizza) {
            ItemVariant::firstOrCreate(['item_id' => $pizza->id, 'name' => 'Small'], ['price_minor' => 79900, 'sort_order' => 1]);
            ItemVariant::firstOrCreate(['item_id' => $pizza->id, 'name' => 'Large'], ['price_minor' => 159900, 'sort_order' => 3]);
        }
        $fries = Item::where('name', 'Plain Fries (Regular)')->first();
        if ($fries) {
            ItemVariant::firstOrCreate(['item_id' => $fries->id, 'name' => 'Large'], ['price_minor' => 29900, 'sort_order' => 2]);
        }
    }
}
