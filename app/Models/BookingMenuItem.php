<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookingMenuItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'booking_id',
        'menu_item_id',
        'custom_note',
        'managed_by_host',
        'host_deduction_type',
        'host_deduction_value',
        'sort_order',
    ];

    protected $casts = [
        'managed_by_host' => 'boolean',
        'host_deduction_value' => 'float',
        'sort_order' => 'integer',
    ];

    /**
     * Get the booking.
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /**
     * Get the associated menu item.
     */
    public function menuItem(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class);
    }
}
