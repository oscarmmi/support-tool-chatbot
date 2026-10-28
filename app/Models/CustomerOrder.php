<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomerOrder extends Model
{
    protected $fillable = [
        'order_ref',
        'status',
        'eta_date',
        'item_summary',
    ];

    protected function casts(): array
    {
        return ['eta_date' => 'date'];
    }

    /** @return HasMany<SupportTicket, $this> */
    public function supportTickets(): HasMany
    {
        return $this->hasMany(SupportTicket::class, 'order_ref', 'order_ref');
    }
}
