<?php

return [
    // Slug of the hotel shown on the public site when no domain match is found.
    // Demo payments let you show the online-payment flow without a Razorpay account. Never enable on a live hotel.
    'demo_payments' => env('HOTEL_DEMO_PAYMENTS', false),

    // Unpaid online bookings release their rooms after this many hours.
    'pending_hold_hours' => 24,

    'default_slug' => env('HOTEL_DEFAULT_SLUG', 'grand-saptana'),

    // GST on rooms: rate depends on the rate charged per night (effective 22 Sep 2025).
    // Each row: [upper limit of the nightly rate (inclusive), GST %]. The last row has no limit.
    // Have the hotel's CA confirm whether "declared tariff" or "invoiced tariff" decides the slab.
    'gst_room_slabs' => [
        ['upto' => 1000, 'rate' => 0],
        ['upto' => 7500, 'rate' => 5],
        ['upto' => null, 'rate' => 18],
    ],
    // 'invoiced' = slab by the rate actually charged; 'declared' = slab by the room type's base rate.
    'gst_slab_basis' => env('HOTEL_GST_BASIS', 'invoiced'),
    'gst_food_rate' => 5,
    'gst_service_rate' => 18,

    // Form C: foreign guests must be reported within this many hours of arrival.
    'form_c_hours' => 24,

    // Business day starts at this hour for night audit purposes (informational).
    'invoice_prefix' => 'INV',

    'roles' => [
        'owner' => 'Owner',
        'manager' => 'Manager',
        'front_desk' => 'Front desk',
        'housekeeping' => 'Housekeeping',
        'kitchen' => 'Kitchen / restaurant',
        'maintenance' => 'Maintenance',
        'accountant' => 'Accountant',
        'staff' => 'Staff',
    ],
];
