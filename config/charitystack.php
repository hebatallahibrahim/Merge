<?php

declare(strict_types=1);

/*
 * CharityStack hosts the donation forms on baitulmaal.org/donate. The
 * secret signs its webhook deliveries; the form ID is the Water
 * Sponsorship Form's.
 */
return [
    'webhook_secret' => env('CHARITYSTACK_WEBHOOK_SECRET'),
    'water_form_id' => env('CHARITYSTACK_WATER_FORM_ID'),
];
