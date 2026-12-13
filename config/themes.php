<?php

/*
| The eight color directions from the design canvas ("Palettes" artboard). The super admin picks
| one in Admin → Appearance; it is exposed to the storefront as CSS variables (see docs/07).
| Keys: cv canvas, sf surface, ink, mu muted text, ac accent, onac on-accent, ln line,
| dk dark, ondk on-dark, cats (6 category tile colors), mixc (4 mixed-carton colors).
*/

return [
    'default' => 'category_pastels',

    'palettes' => [
        'stone_lime' => [
            'name' => 'Stone and lime', 'from' => 'Inspired by Ramp',
            'cv' => '#FFFFFF', 'sf' => '#F4F2F0', 'ink' => '#0C0A08', 'mu' => '#6D6C6B', 'ac' => '#E4F222', 'onac' => '#0C0A08', 'ln' => '#DFDDDB', 'dk' => '#1A1919', 'ondk' => '#FFFFFF',
            'cats' => ['#F4F2F0', '#EDEBE7', '#F4F2F0', '#EDEBE7', '#F4F2F0', '#EDEBE7'],
            'mixc' => ['#E4F222', '#0C0A08', '#9C9A97', '#D2CECB'],
        ],
        'ink_rose' => [
            'name' => 'Ink and rose', 'from' => 'Inspired by Square',
            'cv' => '#FFFFFF', 'sf' => '#F6F1EE', 'ink' => '#1A1A1A', 'mu' => '#6B6460', 'ac' => '#A63F5E', 'onac' => '#FFFFFF', 'ln' => '#E8E0DC', 'dk' => '#1A1A1A', 'ondk' => '#FFFFFF',
            'cats' => ['#F6F1EE', '#F7E1E6', '#F6F1EE', '#F7E1E6', '#F6F1EE', '#F7E1E6'],
            'mixc' => ['#A63F5E', '#1A1A1A', '#E9A6B8', '#B9AEA8'],
        ],
        'category_pastels' => [
            'name' => 'Category pastels', 'from' => 'Inspired by Ankorstore',
            'cv' => '#FFFFFF', 'sf' => '#F3F1EC', 'ink' => '#111111', 'mu' => '#5E5E5A', 'ac' => '#111111', 'onac' => '#FFFFFF', 'ln' => '#E6E6E2', 'dk' => '#111111', 'ondk' => '#FFFFFF',
            'cats' => ['#CDEFE3', '#FCDCC5', '#F6EBB5', '#D3E6F7', '#F9D3DF', '#E3E8D0'],
            'mixc' => ['#7FCFB3', '#F2A97C', '#E5CF5E', '#88B7E0'],
        ],
        'offwhite_fuchsia' => [
            'name' => 'Off-white and fuchsia', 'from' => 'Made for the cosmetics trade',
            'cv' => '#F7F7F5', 'sf' => '#EBEBE8', 'ink' => '#000000', 'mu' => '#5E5E5A', 'ac' => '#D0106F', 'onac' => '#FFFFFF', 'ln' => '#DEDED9', 'dk' => '#000000', 'ondk' => '#FFFFFF',
            'cats' => ['#EBEBE8', '#F9DCE8', '#EBEBE8', '#F9DCE8', '#EBEBE8', '#F9DCE8'],
            'mixc' => ['#D0106F', '#000000', '#F29CC3', '#A9A9A4'],
        ],
        'clay_cream' => [
            'name' => 'Clay and cream', 'from' => 'Warm, natural beauty',
            'cv' => '#FBF7F2', 'sf' => '#F1E8DD', 'ink' => '#2A211C', 'mu' => '#6E625A', 'ac' => '#A84A24', 'onac' => '#FFFFFF', 'ln' => '#E6DBCE', 'dk' => '#2A211C', 'ondk' => '#FBF7F2',
            'cats' => ['#F1E8DD', '#EAD7C4', '#F1E8DD', '#EAD7C4', '#F1E8DD', '#EAD7C4'],
            'mixc' => ['#A84A24', '#2A211C', '#D9A27E', '#B9AA9C'],
        ],
        'forest_mist' => [
            'name' => 'Forest and mist', 'from' => 'Calm, clean beauty',
            'cv' => '#FFFFFF', 'sf' => '#EEF2EE', 'ink' => '#13201A', 'mu' => '#5C6862', 'ac' => '#1F4D3A', 'onac' => '#FFFFFF', 'ln' => '#DCE3DE', 'dk' => '#13201A', 'ondk' => '#FFFFFF',
            'cats' => ['#EEF2EE', '#E1EBE3', '#EEF2EE', '#E1EBE3', '#EEF2EE', '#E1EBE3'],
            'mixc' => ['#1F4D3A', '#7FA88F', '#C7D9CC', '#13201A'],
        ],
        'cobalt_butter' => [
            'name' => 'Cobalt and butter', 'from' => 'Bold and bright',
            'cv' => '#FFFDF5', 'sf' => '#FBF1C9', 'ink' => '#0F1222', 'mu' => '#5D6070', 'ac' => '#2742D6', 'onac' => '#FFFFFF', 'ln' => '#ECE6CC', 'dk' => '#0F1222', 'ondk' => '#FFFDF5',
            'cats' => ['#FBF1C9', '#E3E8FB', '#FBF1C9', '#E3E8FB', '#FBF1C9', '#E3E8FB'],
            'mixc' => ['#2742D6', '#0F1222', '#F2D96B', '#9AA6EB'],
        ],
        'coral_charcoal' => [
            'name' => 'Coral and charcoal', 'from' => 'Energetic and direct',
            'cv' => '#FFFFFF', 'sf' => '#F5F3F1', 'ink' => '#222326', 'mu' => '#646569', 'ac' => '#C8432B', 'onac' => '#FFFFFF', 'ln' => '#E5E2DF', 'dk' => '#222326', 'ondk' => '#FFFFFF',
            'cats' => ['#F5F3F1', '#FBE0D8', '#F5F3F1', '#FBE0D8', '#F5F3F1', '#FBE0D8'],
            'mixc' => ['#C8432B', '#222326', '#F0A48F', '#B7B5B2'],
        ],
    ],
];
