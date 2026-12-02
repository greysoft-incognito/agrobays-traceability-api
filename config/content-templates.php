<?php

/*
|--------------------------------------------------------------------------
| Content templates
|--------------------------------------------------------------------------
|
| Wording and images that platform admins may replace from the admin API. Each field's default
| is used until an admin saves their own, and returns when they reset it. Text fields take the
| placeholders listed under `args`, written as :name.
|
*/

return [
    'disk' => env('TEMPLATES_DISK', env('FILESYSTEM_DISK', 'local')),

    'templates' => [
        'certificate' => [
            'label' => 'Document PDF',
            'description' => 'The header, footer and logo printed on every issued certificate and package PDF.',
            'public' => false,
            'args' => ['workspace', 'app_name'],
            'fields' => [
                'issuer' => [
                    'label' => 'Issuer line',
                    'kind' => 'text',
                    'max' => 120,
                    'default' => ':workspace',
                ],
                'footer' => [
                    'label' => 'Footer',
                    'kind' => 'text',
                    'max' => 300,
                    'default' => 'Generated from the traceability record. The content hash covers the JSON package of this document.',
                ],
                'verify_label' => [
                    'label' => 'Verify link heading',
                    'kind' => 'text',
                    'max' => 60,
                    'default' => 'Verify',
                ],
                'logo' => [
                    'label' => 'Logo',
                    'kind' => 'image',
                    'default' => null,
                ],
            ],
        ],

        'crate_page' => [
            'label' => 'Public crate page',
            'description' => 'What shoppers read when they look up a crate code from the label.',
            'public' => true,
            'args' => ['app_name'],
            'fields' => [
                'traced_badge' => [
                    'label' => 'Badge for a fully traced crate',
                    'kind' => 'text',
                    'max' => 40,
                    'default' => 'Traced to source',
                ],
                'partly_traced_badge' => [
                    'label' => 'Badge for a partly traced crate',
                    'kind' => 'text',
                    'max' => 40,
                    'default' => 'Partly traced',
                ],
                'journey_heading' => [
                    'label' => 'Journey heading',
                    'kind' => 'text',
                    'max' => 60,
                    'default' => 'Its journey',
                ],
                'privacy_named' => [
                    'label' => 'Privacy note when the farm is named',
                    'kind' => 'text',
                    'max' => 300,
                    'default' => "The farm's name is shown because the farm agreed to it. Personal details of farmers and buyers are never shown here.",
                ],
                'privacy_pseudonymous' => [
                    'label' => 'Privacy note when the farm is not named',
                    'kind' => 'text',
                    'max' => 300,
                    'default' => 'Farms are shown by pseudonym. Personal details of farmers and buyers are never shown here.',
                ],
                'missing_title' => [
                    'label' => 'Unknown code heading',
                    'kind' => 'text',
                    'max' => 80,
                    'default' => 'We could not find this crate',
                ],
                'missing_message' => [
                    'label' => 'Unknown code message',
                    'kind' => 'text',
                    'max' => 300,
                    'default' => 'Check the code on the label. Codes look like AB-2291.',
                ],
            ],
        ],
    ],
];
