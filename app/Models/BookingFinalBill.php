<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BookingFinalBill extends Model
{
    use HasFactory, LogsActivity;

    protected $fillable = [
        'booking_id',
        'guest_count',
        'per_plate_price',
        'package_amount',
        'hall_charges',
        'extra_charges',
        'vendor_charges',
        'host_deduction_amount',
        'discount_amount',
        'tax_amount',
        'tax_rate',
        'subtotal',
        'grand_total',
        'notes',
        'created_by',
        'fbr_invoice_number',
        'fbr_sync_status',
        'fbr_sync_time',
        'usin',
        'qr_code',
        'fbr_response_message',
    ];

    protected $casts = [
        'guest_count' => 'integer',
        'fbr_sync_time' => 'datetime',
        'per_plate_price' => 'float',
        'package_amount' => 'float',
        'hall_charges' => 'float',
        'extra_charges' => 'float',
        'vendor_charges' => 'float',
        'host_deduction_amount' => 'float',
        'discount_amount' => 'float',
        'tax_amount' => 'float',
        'tax_rate' => 'float',
        'subtotal' => 'float',
        'grand_total' => 'float',
    ];

    /**
     * Get the booking associated with this final bill.
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /**
     * Get the final bill's extra services.
     */
    public function extraServices(): HasMany
    {
        return $this->hasMany(BookingFinalBillExtraService::class, 'final_bill_id');
    }

    /**
     * Get the user who recorded this final bill.
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
