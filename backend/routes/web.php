<?php

use Illuminate\Support\Facades\Route;

// This server only hosts the Carvexa REST API. The websites are separate apps.
Route::get('/', fn () => response()->json([
    'name' => 'Carvexa API',
    'tagline' => 'Everything your car needs.',
    'api' => url('/api/v1'),
    'health' => url('/up'),
    'customer_website' => config('carvexa.customer_url'),
    'admin_portal' => config('carvexa.admin_url'),
]));
