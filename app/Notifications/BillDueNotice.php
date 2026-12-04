<?php

namespace App\Notifications;

use App\Models\TenantBill;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** In-app notice sent when a landlord records a utility/other bill for a tenant. */
class BillDueNotice extends Notification
{
    use Queueable;

    public function __construct(private readonly TenantBill $bill)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $type = $this->bill->bill_type;
        $room = $this->bill->tenancy?->room?->room_name;

        return [
            'title' => $type . ' bill due ' . $this->bill->due_date->format('M j'),
            'message' => '₱' . number_format((float) $this->bill->amount, 2) . ' due ' . $this->bill->due_date->format('M j, Y') . ($room ? ' · ' . $room : ''),
            'url' => route('tenant.bills'),
            'kind' => 'bill_due',
            'bill_id' => $this->bill->bill_id,
        ];
    }
}
