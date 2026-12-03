<?php

return [
    // Slug of the hotel shown on the public site when no domain match is found.
    // Demo payments let you show the online-payment flow without a Razorpay account. Never enable on a live hotel.
    'demo_payments' => env('HOTEL_DEMO_PAYMENTS', false),

    // Unpaid online bookings release their rooms after this many hours.
    'pending_hold_hours' => 24,

    // Who issues the subscription invoices (Phase 9). Fill in your legal details before sending any invoice.
    'seller' => [
        'name' => env('SELLER_NAME', 'Saptana'),
        'address' => env('SELLER_ADDRESS', ''),
        'gstin' => env('SELLER_GSTIN', ''),
    ],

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
    // GST charged on your own subscription invoices to hotels. Confirm with your CA.
    'saas_gst' => 18,

    // SAC (service) codes printed on invoices. Confirm these with the hotel's CA before going live.
    'sac' => ['room' => '9963', 'restaurant' => '996331', 'minibar' => '996331', 'laundry' => '999712', 'spa' => '999722', 'transport' => '9964', 'other' => '9997'],
    // GST % suggested when a charge is posted to the folio (staff can change it).
    'folio_gst' => ['restaurant' => 5, 'minibar' => 18, 'laundry' => 18, 'spa' => 18, 'transport' => 5, 'other' => 18],
    'folio_categories' => ['restaurant' => 'Restaurant', 'minibar' => 'Minibar', 'laundry' => 'Laundry', 'spa' => 'Spa', 'transport' => 'Transport', 'other' => 'Other / damage / late check-out'],
    // Staff, attendance and payroll
    'shifts' => ['morning' => ['Morning', '07:00', '15:00'], 'general' => ['General', '09:00', '18:00'], 'evening' => ['Evening', '15:00', '23:00'], 'night' => ['Night', '23:00', '07:00'], 'off' => ['Off', null, null]],
    'late_grace_minutes' => 15,
    'attendance_block_offsite' => false, // true: refuse clock-in away from the hotel (otherwise it is allowed and flagged for the manager)
    'full_day_hours' => 6,               // worked at least this long = full day
    'half_day_hours' => 3,               // at least this long = half day, less = absent
    'weekly_off_day' => 0,               // day treated as off when a staff member has no roster entry (0 = Sunday)
    'leave_allowance' => ['casual' => 12, 'sick' => 10, 'earned' => 15], // paid days per year
    // Housekeeping
    'require_inspection' => true,        // a cleaned room becomes "clean"; a supervisor inspects it to make it "inspected"
    'housekeeping_auto_assign' => true,  // give new tasks to the housekeeper with the fewest open tasks
    'housekeeping_due_hour' => 14,       // stay-over cleaning is due by this hour
    'default_checklist' => ['Strip and change bed linen', 'Clean and disinfect bathroom', 'Dust and wipe surfaces', 'Vacuum or mop floor', 'Empty bins', 'Restock towels and toiletries', 'Check minibar and amenities', 'Check lights, AC and TV work'],
    'gst_food_rate' => 5,
    'gst_service_rate' => 18,

    // Form C: foreign guests must be reported within this many hours of arrival.
    'form_c_hours' => 24,

    // Business day starts at this hour for night audit purposes (informational).
    'invoice_prefix' => 'INV',

    // Access profiles. A department gives its users one of these.
    'roles' => [
        'owner' => 'Owner',
        'manager' => 'Manager',
        'front_desk' => 'Front desk',
        'housekeeping' => 'Housekeeping',
        'waiter' => 'Waiter / restaurant',
        'kitchen' => 'Kitchen',
        'laundry' => 'Laundry',
        'maintenance' => 'Maintenance',
        'accountant' => 'Accountant',
        'hr' => 'HR & admin',
        'store' => 'Store & purchase',
        'spa' => 'Spa & wellness',
        'banquet' => 'Banquets & events',
        'staff' => 'General staff',
    ],

    // Categories used for stock items and expenses.
    'stock_categories' => ['housekeeping' => 'Housekeeping supplies', 'kitchen' => 'Kitchen and food', 'laundry' => 'Laundry supplies', 'maintenance' => 'Maintenance and spares', 'general' => 'General'],
    'expense_categories' => ['petty_cash' => 'Petty cash', 'repairs' => 'Repairs', 'utilities' => 'Electricity, water, gas', 'supplies' => 'Supplies', 'vendor' => 'Supplier payments', 'salary_advance' => 'Salary advance', 'transport' => 'Transport', 'marketing' => 'Marketing', 'other' => 'Other'],
    'laundry_services' => ['regular' => 'Regular (next day)', 'express' => 'Express (same day)'],
    'laundry_express_percent' => 50, // extra charged on express service

    // Banquets, spa, vendor bills
    'banquet_types' => ['wedding' => 'Wedding', 'reception' => 'Reception', 'birthday' => 'Birthday / anniversary', 'corporate' => 'Corporate / conference', 'party' => 'Party', 'other' => 'Other'],
    'banquet_gst' => ['hall' => 18, 'food' => 18],
    'banquet_prefix' => 'BQ',
    'payment_methods' => ['cash' => 'Cash', 'upi' => 'UPI', 'card' => 'Card', 'bank' => 'Bank transfer', 'cheque' => 'Cheque'],
    'default_credit_days' => 30,
];
