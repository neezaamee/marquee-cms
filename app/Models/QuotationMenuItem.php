<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuotationMenuItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'quotation_id',
        'menu_item_id',
        'custom_note',
        'managed_by_host',
        'sort_order',
    ];

    protected $casts = [
        'managed_by_host' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    public function menuItem(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class);
    }
}
