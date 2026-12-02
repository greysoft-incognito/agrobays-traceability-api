<?php

/**
 * Starter configurations for a new workspace's commodity: the commodity type and the data
 * dictionary keys its field forms use. Onboarding installs one; admins edit it afterwards.
 */
return [
    'eggs' => [
        'commodity' => [
            'key' => 'eggs',
            'name' => 'Table eggs',
            'unit' => 'crate',
            'pieces_per_unit' => 30,
            'piece_name' => 'egg',
            'grades' => ['A', 'B', 'reject'],
            'stages' => ['origin', 'production', 'harvest', 'aggregation', 'storage', 'processing', 'distribution', 'buyer'],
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
    ],

    'maize' => [
        'commodity' => [
            'key' => 'maize',
            'name' => 'Maize (grain)',
            'unit' => 'kg',
            'pieces_per_unit' => null,
            'piece_name' => null,
            'grades' => ['Grade 1', 'Grade 2', 'Grade 3', 'reject'],
            'stages' => ['origin', 'production', 'harvest', 'aggregation', 'storage', 'processing', 'distribution', 'buyer'],
        ],
        'dictionary' => [
            ['key' => 'crop.variety', 'label' => 'Variety', 'group' => 'production', 'value_type' => 'string', 'subjects' => ['origin']],
            ['key' => 'crop.planting_date', 'label' => 'Planting date', 'group' => 'production', 'value_type' => 'date', 'subjects' => ['origin']],
            ['key' => 'crop.area_ha', 'label' => 'Area planted', 'group' => 'production', 'value_type' => 'number', 'unit' => 'ha', 'subjects' => ['origin']],
            ['key' => 'crop.inputs', 'label' => 'Fertiliser and chemicals used', 'group' => 'production', 'value_type' => 'string', 'subjects' => ['origin']],
            ['key' => 'production.date', 'label' => 'Harvest date', 'group' => 'production', 'value_type' => 'date', 'subjects' => ['batch']],
            ['key' => 'quality.moisture_pct', 'label' => 'Moisture', 'group' => 'quality', 'value_type' => 'number', 'unit' => '%', 'subjects' => ['batch'], 'help' => 'Safe storage is usually 13% or below.'],
            ['key' => 'quality.foreign_matter_pct', 'label' => 'Foreign matter', 'group' => 'quality', 'value_type' => 'number', 'unit' => '%', 'subjects' => ['batch']],
            ['key' => 'quality.broken_kernels_pct', 'label' => 'Broken kernels', 'group' => 'quality', 'value_type' => 'number', 'unit' => '%', 'subjects' => ['batch']],
            ['key' => 'quality.aflatoxin_ppb', 'label' => 'Aflatoxin', 'group' => 'quality', 'value_type' => 'number', 'unit' => 'ppb', 'subjects' => ['batch']],
            ['key' => 'storage.fumigated', 'label' => 'Fumigated', 'group' => 'storage', 'value_type' => 'boolean', 'subjects' => ['batch']],
            ['key' => 'location.latitude', 'label' => 'Latitude', 'group' => 'location', 'value_type' => 'number', 'subjects' => ['batch']],
            ['key' => 'location.longitude', 'label' => 'Longitude', 'group' => 'location', 'value_type' => 'number', 'subjects' => ['batch']],
            ['key' => 'location.accuracy_m', 'label' => 'GPS accuracy', 'group' => 'location', 'value_type' => 'number', 'unit' => 'm', 'subjects' => ['batch']],
            ['key' => 'handover.driver', 'label' => 'Driver', 'group' => 'handover', 'value_type' => 'string', 'subjects' => ['batch']],
            ['key' => 'handover.vehicle', 'label' => 'Vehicle', 'group' => 'handover', 'value_type' => 'string', 'subjects' => ['batch']],
            ['key' => 'handover.declared_total', 'label' => 'Declared total', 'group' => 'handover', 'value_type' => 'number', 'unit' => 'kg', 'subjects' => ['batch']],
            ['key' => 'actor.cooperative', 'label' => 'Cooperative', 'group' => 'general', 'value_type' => 'string', 'subjects' => ['actor']],
        ],
    ],
];
