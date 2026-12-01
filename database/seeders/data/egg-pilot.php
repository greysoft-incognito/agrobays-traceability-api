<?php

/**
 * Configuration for the Eggs@Agrobays pilot tenant. Eggs are modelled purely as configuration.
 */
return [
    'tenant' => [
        'name' => 'Eggs@Agrobays',
        'slug' => 'eggs-agrobays',
        'settings' => ['commodity' => 'eggs', 'active_profile' => 'domestic-movement', 'public_lookup' => true],
    ],

    'commodity' => [
        'key' => 'eggs',
        'name' => 'Table eggs',
        'unit' => 'crate',
        'pieces_per_unit' => 30,
        'piece_name' => 'egg',
        'grades' => ['A', 'B', 'reject'],
        'stages' => ['origin', 'production', 'harvest', 'aggregation', 'storage', 'processing', 'distribution', 'buyer'],
    ],

    'sites' => [
        ['name' => 'Kaduna collection point', 'kind' => 'collection_point'],
        ['name' => 'Kaduna cold room', 'kind' => 'cold_room'],
    ],

    'dictionary' => [
        ['key' => 'flock.size', 'label' => 'Flock size', 'group' => 'production', 'value_type' => 'integer', 'unit' => 'birds', 'subjects' => ['origin']],
        ['key' => 'flock.age_weeks', 'label' => 'Flock age', 'group' => 'production', 'value_type' => 'integer', 'unit' => 'weeks', 'subjects' => ['origin']],
        ['key' => 'feed.type', 'label' => 'Feed type', 'group' => 'production', 'value_type' => 'enum', 'options' => ['layer mash', 'pellets', 'mixed'], 'subjects' => ['origin']],
        ['key' => 'production.date', 'label' => 'Production date', 'group' => 'production', 'value_type' => 'date', 'subjects' => ['batch']],
        ['key' => 'hygiene.shell_clean', 'label' => 'Shells clean', 'group' => 'hygiene', 'value_type' => 'boolean', 'subjects' => ['batch']],
        ['key' => 'hygiene.cracks_checked', 'label' => 'Checked for cracks', 'group' => 'hygiene', 'value_type' => 'boolean', 'subjects' => ['batch']],
        ['key' => 'hygiene.candled', 'label' => 'Candled', 'group' => 'hygiene', 'value_type' => 'boolean', 'subjects' => ['batch']],
        ['key' => 'hygiene.temperature_c', 'label' => 'Storage temperature', 'group' => 'hygiene', 'value_type' => 'number', 'unit' => '°C', 'subjects' => ['batch']],
        ['key' => 'hygiene.inspector_note', 'label' => 'Inspector note', 'group' => 'hygiene', 'value_type' => 'string', 'subjects' => ['batch']],
        ['key' => 'harvest.set_aside_pieces', 'label' => 'Pieces set aside', 'group' => 'harvest', 'value_type' => 'integer', 'unit' => 'egg', 'subjects' => ['batch']],
        ['key' => 'harvest.pieces_per_unit', 'label' => 'Pieces per crate', 'group' => 'harvest', 'value_type' => 'integer', 'unit' => 'egg', 'subjects' => ['batch']],
        ['key' => 'location.latitude', 'label' => 'Latitude', 'group' => 'location', 'value_type' => 'number', 'subjects' => ['batch']],
        ['key' => 'location.longitude', 'label' => 'Longitude', 'group' => 'location', 'value_type' => 'number', 'subjects' => ['batch']],
        ['key' => 'location.accuracy_m', 'label' => 'GPS accuracy', 'group' => 'location', 'value_type' => 'number', 'unit' => 'm', 'subjects' => ['batch']],
        ['key' => 'handover.driver', 'label' => 'Driver', 'group' => 'handover', 'value_type' => 'string', 'subjects' => ['batch']],
        ['key' => 'handover.vehicle', 'label' => 'Vehicle', 'group' => 'handover', 'value_type' => 'string', 'subjects' => ['batch']],
        ['key' => 'handover.declared_total', 'label' => 'Declared total', 'group' => 'handover', 'value_type' => 'number', 'unit' => 'crate', 'subjects' => ['batch']],
        ['key' => 'actor.cooperative', 'label' => 'Cooperative', 'group' => 'general', 'value_type' => 'string', 'subjects' => ['actor']],
    ],
];
