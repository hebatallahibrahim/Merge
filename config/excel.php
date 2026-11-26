<?php

// Ported from the CRS.


/*
 * Only the settings that differ from the package defaults
 * (vendor/maatwebsite/excel/config/excel.php); the rest are merged in automatically.
 */
return [
    'value_binder' => [
        // BUG-045: never write user text as an Excel formula in exports.
        'default' => App\Crs\Support\SafeExcelValueBinder::class,
    ],
];
