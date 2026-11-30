<?php

namespace App\Support;

/** Resource screens added by later phases are registered here. */
class PhaseResources
{
    public static function all(): array
    {
        return [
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
