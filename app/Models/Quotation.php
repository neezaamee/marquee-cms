<?php

namespace App\Models;

use App\Traits\BelongsToBranch;
use App\Traits\BelongsToTenant;
use App\Traits\HasAuditColumns;
use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Quotation extends Model
{
    use HasFactory, SoftDeletes, BelongsToTenant, BelongsToBranch, HasAuditColumns, LogsActivity;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_SENT = 'sent';
    public const STATUS_ACCEPTED = 'accepted';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_CONVERTED = 'converted';

    protected $fillable = [
        'marquee_id',
        'branch_id',
        'quotation_number',
        'lead_id',
        'customer_id',
        'client_name',
        'client_phone',
        'client_email',
        'client_city',
        'event_type_id',
        'hall_id',
        'slot_id',
        'package_id',
        'event_date',
        'start_time',
        'end_time',
        'guest_count',
        'no_food',
        'per_plate_price',
        'package_amount',
        'hall_charges',
        'extra_charges',
        'discount_amount',
        'security_deposit',
        'tax_rate',
        'tax_amount',
        'subtotal',
        'grand_total',
        'quotation_date',
        'valid_until',
        'status',
        'notes',
        'terms_and_conditions',
        'converted_booking_id',
        'converted_at',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'event_date' => 'date',
        'quotation_date' => 'date',
        'valid_until' => 'date',
        'converted_at' => 'datetime',
        'guest_count' => 'integer',
        'no_food' => 'boolean',
        'per_plate_price' => 'decimal:2',
        'package_amount' => 'decimal:2',
        'hall_charges' => 'decimal:2',
        'extra_charges' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'security_deposit' => 'decimal:2',
        'tax_rate' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'subtotal' => 'decimal:2',
        'grand_total' => 'decimal:2',
    ];

    public function marquee(): BelongsTo
    {
        return $this->belongsTo(Marquee::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function eventType(): BelongsTo
    {
        return $this->belongsTo(EventType::class);
    }

    public function hall(): BelongsTo
    {
        return $this->belongsTo(Hall::class);
    }

    public function halls(): BelongsToMany
    {
        return $this->belongsToMany(Hall::class, 'quotation_halls')->withTimestamps();
    }

    public function slot(): BelongsTo
    {
        return $this->belongsTo(Slot::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    public function menuItems(): BelongsToMany
    {
        return $this->belongsToMany(MenuItem::class, 'quotation_menu_items')
            ->withPivot(['id', 'custom_note', 'managed_by_host', 'sort_order'])
            ->withTimestamps()
            ->orderBy('quotation_menu_items.sort_order', 'asc')
            ->orderBy('quotation_menu_items.id', 'asc');
    }

    public function extraServices(): HasMany
    {
        return $this->hasMany(QuotationExtraService::class);
    }

    public function convertedBooking(): BelongsTo
    {
        return $this->belongsTo(Booking::class, 'converted_booking_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getStatusBadgeClassAttribute(): string
    {
        if ($this->is_expired && in_array($this->status, [self::STATUS_DRAFT, self::STATUS_SENT], true)) {
            return 'badge-subtle-warning';
        }

        return match ($this->status) {
            self::STATUS_DRAFT => 'badge-subtle-secondary',
            self::STATUS_SENT => 'badge-subtle-info',
            self::STATUS_ACCEPTED => 'badge-subtle-primary',
            self::STATUS_CONVERTED => 'badge-subtle-success',
            self::STATUS_REJECTED => 'badge-subtle-danger',
            self::STATUS_EXPIRED => 'badge-subtle-warning',
            default => 'badge-subtle-light text-dark',
        };
    }

    public function getStatusLabelAttribute(): string
    {
        if ($this->is_expired && in_array($this->status, [self::STATUS_DRAFT, self::STATUS_SENT], true)) {
            return 'Expired';
        }

        return match ($this->status) {
            self::STATUS_DRAFT => 'Draft',
            self::STATUS_SENT => 'Sent to Client',
            self::STATUS_ACCEPTED => 'Accepted',
            self::STATUS_CONVERTED => 'Converted to Booking',
            self::STATUS_REJECTED => 'Rejected',
            self::STATUS_EXPIRED => 'Expired',
            default => ucfirst($this->status),
        };
    }

    public function getIsExpiredAttribute(): bool
    {
        if (! $this->valid_until) {
            return false;
        }

        return $this->valid_until->lt(now()->startOfDay())
            && ! in_array($this->status, [self::STATUS_CONVERTED, self::STATUS_REJECTED], true);
    }

    public function getCanEditAttribute(): bool
    {
        return $this->status !== self::STATUS_CONVERTED;
    }

    public function getCanConvertAttribute(): bool
    {
        return $this->status !== self::STATUS_CONVERTED && empty($this->converted_booking_id);
    }
}
