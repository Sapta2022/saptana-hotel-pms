<?php

namespace App\Support;

/** Resource screens added by later phases are registered here. */
class PhaseResources
{
    public static function all(): array
    {
        return [
            'menu-categories' => [
                'label' => 'Menu categories', 'single' => 'category', 'model' => \App\Models\MenuCategory::class, 'module' => 'pos', 'order' => 'sort',
                'columns' => ['name' => 'Name', 'sort' => 'Order', 'active' => 'Shown'],
                'search' => ['name'],
                'fields' => [
                    ['name', 'text', 'Name', 'required' => true],
                    ['sort', 'number', 'Sort order', 'default' => 0],
                    ['active', 'checkbox', 'Shown on the order screen', 'default' => true],
                ],
            ],
            'menu-items' => [
                'label' => 'Menu items', 'single' => 'menu item', 'model' => \App\Models\MenuItem::class, 'module' => 'pos', 'order' => 'name', 'with' => ['category'],
                'columns' => ['name' => 'Dish', 'menu_category_id' => 'Category', 'price' => 'Price', 'gst_rate' => 'GST %', 'veg' => 'Veg', 'available' => 'Available'],
                'search' => ['name'],
                'fields' => [
                    ['name', 'text', 'Dish or drink', 'required' => true],
                    ['menu_category_id', 'select', 'Category', 'required' => true, 'options' => fn () => \App\Models\MenuCategory::query()->orderBy('sort')->pluck('name', 'id')->all()],
                    ['price', 'number', 'Price (before GST)', 'required' => true],
                    ['gst_rate', 'number', 'GST %', 'default' => 5, 'help' => 'Food 5% (no input credit) or 18% (with input credit), alcohol is outside GST. Confirm your slab with your CA.'],
                    ['veg', 'checkbox', 'Vegetarian', 'default' => true],
                    ['available', 'checkbox', 'Available today', 'default' => true],
                ],
            ],
            'service-items' => [
                'label' => 'Minibar, laundry & spa prices', 'single' => 'service', 'model' => \App\Models\ServiceItem::class, 'module' => 'services', 'order' => 'category',
                'columns' => ['category' => 'Group', 'name' => 'Item', 'price' => 'Price', 'gst_rate' => 'GST %', 'active' => 'Active'],
                'search' => ['name', 'category'],
                'fields' => [
                    ['category', 'select', 'Group', 'required' => true, 'options' => fn () => collect(config('hotel.folio_categories'))->except('restaurant')->all()],
                    ['name', 'text', 'Item', 'required' => true],
                    ['price', 'number', 'Price (before GST)', 'required' => true],
                    ['gst_rate', 'number', 'GST %', 'default' => 18],
                    ['active', 'checkbox', 'Active', 'default' => true],
                ],
            ],
            'rate-plans' => [
                'label' => 'Rate plans', 'single' => 'rate plan', 'model' => \App\Models\RatePlan::class, 'module' => 'rates', 'order' => 'name',
                'columns' => ['name' => 'Plan', 'code' => 'Code', 'meal_plan' => 'Meals', 'percent_change' => '% vs room rate', 'fixed_rate' => 'Fixed rate', 'min_nights' => 'Min nights', 'refundable' => 'Refundable', 'active' => 'Active'],
                'search' => ['name', 'code'],
                'fields' => [
                    ['name', 'text', 'Plan name', 'required' => true],
                    ['code', 'text', 'Short code', 'required' => true, 'upper' => true, 'help' => 'For example MEMBER, CORP, NONREF, BB.'],
                    ['kind', 'select', 'Kind', 'options' => fn () => ['standard' => 'Standard', 'member' => 'Member', 'corporate' => 'Corporate', 'non_refundable' => 'Non-refundable', 'package' => 'Package'], 'default' => 'standard'],
                    ['meal_plan', 'select', 'Meals included', 'options' => fn () => ['EP' => 'Room only (EP)', 'CP' => 'Breakfast (CP)', 'MAP' => 'Breakfast + one meal (MAP)', 'AP' => 'All meals (AP)']],
                    ['percent_change', 'number', 'Change vs the day\'s room rate (%)', 'default' => 0, 'help' => 'Use -10 for ten percent cheaper, 15 for fifteen percent dearer. Ignored if a fixed rate is set.'],
                    ['fixed_rate', 'number', 'Fixed nightly rate (before GST)', 'help' => 'Leave blank to use the percent change.'],
                    ['min_nights', 'number', 'Minimum nights', 'default' => 1],
                    ['company_id', 'select', 'Only for this corporate account', 'options' => fn () => \App\Models\Company::query()->orderBy('name')->pluck('name', 'id')->all(), 'help' => 'Leave blank for everyone.'],
                    ['refundable', 'checkbox', 'Refundable (guests may cancel on the website)', 'default' => true],
                    ['public', 'checkbox', 'Show on the booking website', 'default' => true],
                    ['active', 'checkbox', 'Active', 'default' => true],
                ],
            ],
            'packages' => [
                'label' => 'Packages', 'single' => 'package', 'model' => \App\Models\Package::class, 'module' => 'rates', 'order' => 'name',
                'columns' => ['name' => 'Package', 'nights' => 'Nights', 'price' => 'Price for the stay', 'active' => 'Active'],
                'search' => ['name'],
                'fields' => [
                    ['name', 'text', 'Package name', 'required' => true],
                    ['description', 'textarea', 'Description'],
                    ['room_type_id', 'select', 'Room type', 'options' => fn () => \App\Models\RoomType::query()->orderBy('sort')->pluck('name', 'id')->all(), 'help' => 'Leave blank to offer it on every room type.'],
                    ['nights', 'number', 'Nights', 'required' => true, 'default' => 2],
                    ['price', 'number', 'Price for the whole stay (before GST)', 'required' => true],
                    ['inclusions', 'tags', 'What is included', 'help' => 'Comma separated, for example: Breakfast, Dinner for two, Late check-out.'],
                    ['active', 'checkbox', 'Active', 'default' => true],
                ],
            ],
            'subscription-plans' => [
                'label' => 'Subscription plans', 'single' => 'plan', 'model' => \App\Models\SubscriptionPlan::class, 'module' => 'chain', 'order' => 'monthly_price',
                'columns' => ['name' => 'Plan', 'code' => 'Code', 'monthly_price' => 'Per month (before GST)', 'max_rooms' => 'Room limit', 'active' => 'Active'],
                'search' => ['name', 'code'],
                'fields' => [
                    ['name', 'text', 'Plan name', 'required' => true],
                    ['code', 'text', 'Short code', 'required' => true, 'upper' => true],
                    ['monthly_price', 'number', 'Price per month (before GST)', 'required' => true],
                    ['max_rooms', 'number', 'Room limit', 'help' => 'Leave blank for no limit.'],
                    ['modules', 'tags', 'Modules included', 'help' => 'Comma separated keys. Leave blank to include everything. Keys: '.implode(', ', \App\Services\Subscriptions::OPTIONAL).'. Bookings, room chart, guests, billing and setup are always on.'],
                    ['active', 'checkbox', 'Offer this plan', 'default' => true],
                ],
            ],
            'message-templates' => [
                'label' => 'Message templates', 'single' => 'template', 'model' => \App\Models\MessageTemplate::class, 'module' => 'messages', 'order' => 'key',
                'columns' => ['key' => 'Template', 'channel' => 'Channel', 'subject' => 'Subject', 'active' => 'On'],
                'search' => ['key', 'subject'],
                'fields' => [
                    ['key', 'select', 'Template', 'required' => true, 'options' => fn () => \App\Services\Messenger::KEYS],
                    ['channel', 'select', 'Channel', 'required' => true, 'options' => fn () => ['email' => 'Email', 'whatsapp' => 'WhatsApp']],
                    ['subject', 'text', 'Subject (email only)'],
                    ['body', 'textarea', 'Message', 'required' => true, 'help' => 'Fill-ins: {guest_name} {hotel} {hotel_phone} {reference} {room_type} {check_in} {check_out} {checkin_time} {checkout_time} {total} {balance} {link} {amount} {invoice_no}'],
                    ['active', 'checkbox', 'Send this message', 'default' => true],
                ],
            ],
        ];
    }
}
