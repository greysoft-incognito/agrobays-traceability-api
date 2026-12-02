<?php

/**
 * Configuration for the Eggs@Agrobays pilot tenant. Eggs are modelled purely as configuration: the commodity and dictionary come from config/commodity-templates.php.
 */
return [
    'tenant' => [
        'name' => 'Eggs@Agrobays',
        'slug' => 'eggs-agrobays',
        'settings' => ['commodity' => 'eggs', 'active_profile' => 'domestic-movement', 'public_lookup' => true],
    ],

    'template' => 'eggs',

    'sites' => [
        ['name' => 'Kaduna collection point', 'kind' => 'collection_point'],
        ['name' => 'Kaduna cold room', 'kind' => 'cold_room'],
    ],
];
