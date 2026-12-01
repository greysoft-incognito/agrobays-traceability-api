<?php

namespace App\Profiles\UsFoodSafety;

/**
 * The FDA Food Traceability List, matched to a commodity by name.
 */
final class FoodTraceabilityList
{
    /**
     * List entry => words that identify it in a commodity name.
     */
    public const ENTRIES = [
        'Shell eggs' => ['egg'],
        'Leafy greens' => ['leafy', 'lettuce', 'spinach', 'kale', 'cabbage', 'arugula'],
        'Herbs (fresh)' => ['herb', 'basil', 'cilantro', 'parsley'],
        'Tomatoes (fresh)' => ['tomato'],
        'Peppers (fresh)' => ['pepper'],
        'Cucumbers (fresh)' => ['cucumber'],
        'Melons (fresh)' => ['melon'],
        'Tropical tree fruits (fresh)' => ['mango', 'papaya', 'guava', 'pineapple', 'jackfruit'],
        'Sprouts (fresh)' => ['sprout'],
        'Finfish' => ['fish', 'catfish', 'tilapia', 'tuna'],
        'Crustaceans' => ['shrimp', 'prawn', 'crab', 'lobster', 'crayfish'],
        'Molluscan shellfish' => ['oyster', 'clam', 'mussel', 'scallop'],
        'Soft cheeses' => ['cheese'],
        'Nut butters' => ['nut_butter', 'peanut_butter'],
        'Ready-to-eat deli salads' => ['deli_salad'],
    ];

    public static function entryFor(string $commodity): ?string
    {
        $name = str($commodity)->lower()->snake()->value();

        foreach (self::ENTRIES as $entry => $words) {
            foreach ($words as $word) {
                if (str_contains($name, $word)) {
                    return $entry;
                }
            }
        }

        return null;
    }
}
