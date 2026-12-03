<?php

namespace App\Support;

use App\Models\Addon;
use App\Models\BlockedDate;
use App\Models\Company;
use App\Models\Coupon;
use App\Models\Guest;
use App\Models\Offer;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\SeasonalRate;
use App\Models\User;

/**
 * One place that describes every simple list-and-form screen in the back office.
 * The generic ResourceController reads this, so adding a screen is adding an entry here.
 * Field types: text, textarea, number, date, time, select, checkbox, tags, email, password.
 */
class Resources
{
    public static function get(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    public static function all(): array
    {
        $roomTypes = fn () => RoomType::query()->orderBy('sort')->pluck('name', 'id')->all();
        $roles = fn () => collect(config('hotel.roles'))->except(auth()->user()?->hasRole('manager') ? ['owner'] : ['owner', 'manager'])->all();

        return array_merge([
            'room-types' => [
                'label' => 'Room types', 'single' => 'room type', 'model' => RoomType::class, 'module' => 'setup', 'order' => 'sort',
                'columns' => ['name' => 'Name', 'base_rate' => 'Base rate', 'max_adults' => 'Adults', 'active' => 'Active'],
                'search' => ['name'],
                'fields' => [
                    ['name', 'text', 'Name', 'required' => true],
                    ['slug', 'text', 'URL slug (letters-and-dashes)', 'required' => true, 'help' => 'Used in the booking link, e.g. deluxe-double'],
                    ['description', 'textarea', 'Description'],
                    ['base_rate', 'number', 'Base rate per night (before GST)', 'required' => true],
                    ['max_adults', 'number', 'Max adults', 'required' => true, 'default' => 2],
                    ['max_children', 'number', 'Max children', 'required' => true, 'default' => 1],
                    ['amenities', 'tags', 'Amenities (comma separated)'],
                    ['channel_code', 'text', 'Channel code', 'help' => 'The room code your channel manager or OTA uses for this type. Leave blank to use the URL slug.'],
                    ['sort', 'number', 'Sort order', 'default' => 0],
                    ['active', 'checkbox', 'Show on website', 'default' => true],
                ],
            ],
            'rooms' => [
                'label' => 'Rooms', 'single' => 'room', 'model' => Room::class, 'module' => 'setup', 'order' => 'number', 'with' => ['roomType'],
                'columns' => ['number' => 'Room', 'room_type_id' => 'Type', 'floor' => 'Floor', 'status' => 'Status', 'active' => 'Active'],
                'search' => ['number', 'floor'],
                'fields' => [
                    ['number', 'text', 'Room number', 'required' => true],
                    ['room_type_id', 'select', 'Room type', 'required' => true, 'options' => $roomTypes],
                    ['floor', 'text', 'Floor'],
                    ['status', 'select', 'Status', 'options' => fn () => ['clean' => 'Clean', 'dirty' => 'Dirty', 'inspected' => 'Inspected', 'out_of_order' => 'Out of order'], 'default' => 'clean'],
                    ['features', 'tags', 'Features (comma separated)'],
                    ['notes', 'textarea', 'Notes'],
                    ['active', 'checkbox', 'In service', 'default' => true],
                ],
            ],
            'addons' => [
                'label' => 'Add-ons', 'single' => 'add-on', 'model' => Addon::class, 'module' => 'rates', 'order' => 'name',
                'columns' => ['name' => 'Name', 'price' => 'Price', 'charge_type' => 'Charged', 'gst_rate' => 'GST %', 'active' => 'Active'],
                'search' => ['name'],
                'fields' => [
                    ['name', 'text', 'Name', 'required' => true],
                    ['price', 'number', 'Price (before GST)', 'required' => true],
                    ['charge_type', 'select', 'Charged', 'options' => fn () => ['per_stay' => 'Once per stay', 'per_night' => 'Per night', 'per_person' => 'Per person'], 'default' => 'per_stay'],
                    ['gst_rate', 'number', 'GST %', 'default' => 5],
                    ['active', 'checkbox', 'Available', 'default' => true],
                ],
            ],
            'seasonal-rates' => [
                'label' => 'Seasonal rates', 'single' => 'season', 'model' => SeasonalRate::class, 'module' => 'rates', 'order' => 'start_date',
                'columns' => ['name' => 'Name', 'start_date' => 'From', 'end_date' => 'To', 'rate' => 'Fixed rate', 'percent_change' => '% change', 'active' => 'Active'],
                'search' => ['name'],
                'fields' => [
                    ['name', 'text', 'Name (e.g. Durga Puja)', 'required' => true],
                    ['room_type_id', 'select', 'Room type (blank = all)', 'options' => $roomTypes, 'nullable' => true],
                    ['start_date', 'date', 'From', 'required' => true],
                    ['end_date', 'date', 'To (last night)', 'required' => true],
                    ['rate', 'number', 'Fixed nightly rate (leave blank to use % change)', 'nullable' => true],
                    ['percent_change', 'number', '% change on base rate (e.g. 25 or -10)', 'nullable' => true],
                    ['days_of_week', 'text', 'Only these days (0=Sun ... 6=Sat, e.g. 5,6)', 'nullable' => true],
                    ['active', 'checkbox', 'Active', 'default' => true],
                ],
            ],
            'coupons' => [
                'label' => 'Coupons', 'single' => 'coupon', 'model' => Coupon::class, 'module' => 'rates', 'order' => 'code',
                'columns' => ['code' => 'Code', 'type' => 'Type', 'value' => 'Value', 'used' => 'Used', 'valid_to' => 'Valid to', 'active' => 'Active'],
                'search' => ['code'],
                'fields' => [
                    ['code', 'text', 'Code', 'required' => true, 'upper' => true],
                    ['type', 'select', 'Type', 'options' => fn () => ['percent' => 'Percent off', 'fixed' => 'Fixed amount off'], 'default' => 'percent'],
                    ['value', 'number', 'Value', 'required' => true],
                    ['min_nights', 'number', 'Minimum nights', 'default' => 1],
                    ['valid_from', 'date', 'Valid from', 'nullable' => true],
                    ['valid_to', 'date', 'Valid to', 'nullable' => true],
                    ['usage_limit', 'number', 'Usage limit (blank = unlimited)', 'nullable' => true],
                    ['active', 'checkbox', 'Active', 'default' => true],
                ],
            ],
            'offers' => [
                'label' => 'Website offers', 'single' => 'offer', 'model' => Offer::class, 'module' => 'rates', 'order' => 'title',
                'columns' => ['title' => 'Title', 'badge' => 'Badge', 'coupon_code' => 'Coupon', 'valid_to' => 'Valid to', 'active' => 'Active'],
                'search' => ['title'],
                'fields' => [
                    ['title', 'text', 'Title', 'required' => true],
                    ['description', 'textarea', 'Description'],
                    ['badge', 'text', 'Badge (e.g. Save 15%)'],
                    ['coupon_code', 'text', 'Coupon code to show'],
                    ['valid_to', 'date', 'Valid to', 'nullable' => true],
                    ['active', 'checkbox', 'Show on website', 'default' => true],
                ],
            ],
            'blocked-dates' => [
                'label' => 'Blocked dates', 'single' => 'block', 'model' => BlockedDate::class, 'module' => 'rates', 'order' => 'start_date',
                'columns' => ['start_date' => 'From', 'end_date' => 'To', 'room_type_id' => 'Room type', 'room_id' => 'Room', 'reason' => 'Reason'],
                'search' => ['reason'],
                'fields' => [
                    ['start_date', 'date', 'From', 'required' => true],
                    ['end_date', 'date', 'To (last blocked night)', 'required' => true],
                    ['room_type_id', 'select', 'Whole room type (blank = specific room below)', 'options' => $roomTypes, 'nullable' => true],
                    ['room_id', 'select', 'Specific room', 'options' => fn () => Room::query()->orderBy('number')->pluck('number', 'id')->all(), 'nullable' => true],
                    ['reason', 'text', 'Reason (renovation, event...)'],
                ],
            ],
            'companies' => [
                'label' => 'Corporate and agent accounts', 'single' => 'account', 'model' => Company::class, 'module' => 'rates', 'order' => 'name',
                'columns' => ['name' => 'Name', 'type' => 'Type', 'contact_name' => 'Contact', 'phone' => 'Phone', 'credit_limit' => 'Credit limit', 'active' => 'Active'],
                'search' => ['name', 'contact_name', 'phone'],
                'fields' => [
                    ['name', 'text', 'Name', 'required' => true],
                    ['type', 'select', 'Type', 'options' => fn () => ['corporate' => 'Corporate', 'agent' => 'Travel agent'], 'default' => 'corporate'],
                    ['gstin', 'text', 'GSTIN'],
                    ['contact_name', 'text', 'Contact person'],
                    ['phone', 'text', 'Phone'],
                    ['email', 'email', 'Email'],
                    ['address', 'text', 'Address'],
                    ['credit_limit', 'number', 'Credit limit (billing to company)', 'default' => 0],
                    ['commission_percent', 'number', 'Commission % (agents)', 'default' => 0],
                    ['active', 'checkbox', 'Active', 'default' => true],
                ],
            ],
            'guests' => [
                'label' => 'Guests', 'single' => 'guest', 'model' => Guest::class, 'module' => 'guests', 'order' => '-id',
                'columns' => ['name' => 'Name', 'phone' => 'Phone', 'email' => 'Email', 'nationality' => 'Nationality', 'stays_count' => 'Stays', 'vip' => 'VIP'],
                'search' => ['name', 'phone', 'email', 'id_number', 'passport_no'],
                'fields' => [
                    ['name', 'text', 'Full name', 'required' => true],
                    ['phone', 'text', 'Phone'],
                    ['email', 'email', 'Email'],
                    ['address', 'text', 'Address'],
                    ['city', 'text', 'City'],
                    ['nationality', 'text', 'Nationality', 'default' => 'Indian'],
                    ['is_foreign', 'checkbox', 'Foreign national (Form C needed)'],
                    ['id_type', 'select', 'ID type', 'options' => fn () => ['aadhaar' => 'Aadhaar', 'passport' => 'Passport', 'voter' => 'Voter ID', 'driving' => 'Driving licence', 'pan' => 'PAN'], 'nullable' => true],
                    ['id_number', 'text', 'ID number'],
                    ['passport_no', 'text', 'Passport number (foreign guests)'],
                    ['visa_no', 'text', 'Visa number'],
                    ['visa_expiry', 'date', 'Visa expiry', 'nullable' => true],
                    ['vip', 'checkbox', 'VIP guest'],
                    ['notes', 'textarea', 'Notes (preferences, allergies...)'],
                ],
            ],
            'users' => [
                'label' => 'Staff logins', 'single' => 'staff login', 'model' => User::class, 'module' => 'hr', 'order' => 'name',
                'scope' => fn ($q) => $q->where('hotel_id', Tenant::id()),
                'defaults' => fn () => ['hotel_id' => Tenant::id()],
                'columns' => ['name' => 'Name', 'email' => 'Email', 'role' => 'Role', 'designation' => 'Designation', 'phone' => 'Phone', 'active' => 'Active'],
                'search' => ['name', 'email'],
                'fields' => [
                    ['name', 'text', 'Name', 'required' => true],
                    ['email', 'email', 'Email (login)', 'required' => true],
                    ['phone', 'text', 'Phone'],
                    ['designation', 'text', 'Designation'],
                    ['joined_on', 'date', 'Joined on'],
                    ['monthly_salary', 'number', 'Monthly salary (gross)', 'help' => 'Used for the payroll sheet. Only managers and accounts can see it.'],
                    ['role', 'select', 'Access (role)', 'required' => true, 'options' => $roles, 'help' => 'Better: add people from Departments, which sets this for you.'],
                    ['department_id', 'select', 'Department', 'options' => fn () => \App\Models\Department::query()->orderBy('sort')->pluck('name', 'id')->all(), 'nullable' => true],
                    ['password', 'password', 'Password (leave blank to keep)', 'help' => 'At least 8 characters'],
                    ['active', 'checkbox', 'Can sign in', 'default' => true],
                ],
            ],
        ], PhaseResources::all(), ErpResources::all());
    }
}
