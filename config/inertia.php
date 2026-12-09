<?php

/*
 * Only what differs from the package's own settings. The pages live in
 * resources/js/pages, in small letters. Linux tells "Pages" from "pages", so the
 * tests must look in the right folder.
 */
return [

    'testing' => [

        'ensure_pages_exist' => true,

        'page_paths' => [

            resource_path('js/pages'),

        ],

        'page_extensions' => [

            'js',
            'jsx',
            'svelte',
            'ts',
            'tsx',
            'vue',

        ],

    ],

];
