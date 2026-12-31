<?php

namespace App\Models;

use App\Traits\BelongsToBranch;
use App\Traits\BelongsToTenant;
use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class TakeawayOrder extends Model
{
    use HasFactory, SoftDeletes, BelongsToTenant, BelongsToBranch, LogsActivity;

    protected $fillable = [
        'marquee_id',
        'branch_id',
        'order_number',
        'order_date',
        'customer_id',
        'customer_name',
        'customer_phone',
        'order_type',
        'subtotal',
        'packaging_charges',
        'tax_rate',
        'tax_amount',
        'discount_amount',
        'grand_total',
        'paid_amount',
        'payment_method',
        'cash_bank_account_id',
        'payment_reference',
        'payment_status',
        'status',
        'journal_voucher_id',
        'deduct_kitchen_stock',
        'department_id',
        'kitchen_stock_deducted',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'order_date' => 'date',
        'subtotal' => 'float',
        'packaging_charges' => 'float',
        'tax_rate' => 'float',
        'tax_amount' => 'float',
        'discount_amount' => 'float',
        'grand_total' => 'float',
        'paid_amount' => 'float',
        'deduct_kitchen_stock' => 'boolean',
        'kitchen_stock_deducted' => 'boolean',
    ];

    public function marquee(): BelongsTo
    {
        return $this->belongsTo(Marquee::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(TakeawayOrderItem::class);
    }

    public function cashBankAccount(): BelongsTo
    {
        return $this->belongsTo(CashBankAccount::class);
    }

    public function journalVoucher(): BelongsTo
    {
        return $this->belongsTo(JournalVoucher::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Remaining unpaid balance on this takeaway order.
     */
    public function getBalanceDueAttribute(): float
    {
        return round(max(0.00, (float) $this->grand_total - (float) $this->paid_amount), 2);
    }

    /**
     * Determine whether this takeaway bill is still unposted and editable.
     * Once a payment or accounting voucher is posted (or the order is Completed/Cancelled),
     * editing is locked.
     */
    public function isEditable(): bool
    {
        return $this->status !== 'Cancelled'
            && $this->status !== 'Completed'
            && empty($this->journal_voucher_id)
            && (float) $this->paid_amount <= 0;
    }
}
