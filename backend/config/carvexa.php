<?php

return [
    'customer_url' => env('CUSTOMER_APP_URL', 'http://localhost:5173'),
    'admin_url' => env('ADMIN_APP_URL', 'http://localhost:5174'),

    'cloudinary' => [
        'cloud_name' => env('CLOUDINARY_CLOUD_NAME'),
        'api_key' => env('CLOUDINARY_API_KEY'),
        'api_secret' => env('CLOUDINARY_API_SECRET'),
        'root_folder' => env('CLOUDINARY_ROOT_FOLDER', 'carvexa'),
        // Seconds a server-side private download URL stays valid (never sent to clients).
        'private_url_ttl' => 60,
    ],

    'razorpay' => [
        'key_id' => env('RAZORPAY_KEY_ID'),
        'key_secret' => env('RAZORPAY_KEY_SECRET'),
        'webhook_secret' => env('RAZORPAY_WEBHOOK_SECRET'),
    ],

    /*
     | Upload collections. "private" collections are stored with Cloudinary type=authenticated and are
     | only ever streamed through the API after an authorisation check.
     */
    'media_collections' => [
        'service_image' => ['visibility' => 'public', 'mimes' => ['jpg', 'jpeg', 'png', 'webp', 'avif'], 'max_kb' => 5120],
        'category_image' => ['visibility' => 'public', 'mimes' => ['jpg', 'jpeg', 'png', 'webp', 'avif'], 'max_kb' => 5120],
        'package_image' => ['visibility' => 'public', 'mimes' => ['jpg', 'jpeg', 'png', 'webp', 'avif'], 'max_kb' => 5120],
        'banner_image' => ['visibility' => 'public', 'mimes' => ['jpg', 'jpeg', 'png', 'webp', 'avif'], 'max_kb' => 8192],
        'coupon_image' => ['visibility' => 'public', 'mimes' => ['jpg', 'jpeg', 'png', 'webp', 'avif'], 'max_kb' => 5120],
        'content_image' => ['visibility' => 'public', 'mimes' => ['jpg', 'jpeg', 'png', 'webp', 'avif'], 'max_kb' => 8192],
        'vehicle_rc' => ['visibility' => 'private', 'mimes' => ['pdf', 'jpg', 'jpeg', 'png'], 'max_kb' => 10240],
        'insurance_policy' => ['visibility' => 'private', 'mimes' => ['pdf', 'jpg', 'jpeg', 'png'], 'max_kb' => 10240],
        'insurance_enquiry' => ['visibility' => 'private', 'mimes' => ['pdf', 'jpg', 'jpeg', 'png'], 'max_kb' => 10240],
        'insurance_claim' => ['visibility' => 'private', 'mimes' => ['pdf', 'jpg', 'jpeg', 'png'], 'max_kb' => 10240],
        'insurance_quotation' => ['visibility' => 'private', 'mimes' => ['pdf'], 'max_kb' => 10240],
        'expense_receipt' => ['visibility' => 'private', 'mimes' => ['pdf', 'jpg', 'jpeg', 'png'], 'max_kb' => 10240],
    ],
];
