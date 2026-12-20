<?php

return ['timezone' => env('ACADEMY_TIMEZONE', 'Africa/Cairo'), 'email_enabled' => (bool) env('ACADEMY_EMAIL_ENABLED', false), 'source' => 'https://www.france-education-international.fr/test/tcf-canada', 'paypal' => [
    'enabled' => (bool) env('PAYPAL_ENABLED', false), 'mode' => env('PAYPAL_MODE', 'sandbox'), 'client_id' => env('PAYPAL_CLIENT_ID'), 'secret' => env('PAYPAL_CLIENT_SECRET'), 'webhook_id' => env('PAYPAL_WEBHOOK_ID'), 'merchant_id' => env('PAYPAL_MERCHANT_ID'),
]];
