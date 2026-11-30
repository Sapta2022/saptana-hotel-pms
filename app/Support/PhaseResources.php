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
