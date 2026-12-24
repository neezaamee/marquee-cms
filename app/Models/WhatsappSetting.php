<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use App\Traits\HasAuditColumns;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WhatsappSetting extends Model
{
    use HasFactory, BelongsToTenant, HasAuditColumns;

    protected $fillable = [
        'marquee_id',
        'is_enabled',
        'provider',
        'phone_number_id',
        'business_account_id',
        'access_token',
        'api_version',
        'default_country_code',
        'auto_send_payment_receipt',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'is_enabled' => 'boolean',
        'auto_send_payment_receipt' => 'boolean',
        'access_token' => 'encrypted',
    ];

    protected $hidden = [
        'access_token',
    ];

    public function marquee(): BelongsTo
    {
        return $this->belongsTo(Marquee::class);
    }

    /**
     * Whether Meta WhatsApp Cloud API credentials are active and complete.
     */
    public function isCloudApiReady(): bool
    {
        return (bool) $this->is_enabled
            && $this->provider === 'cloud_api'
            && ! empty($this->phone_number_id)
            && ! empty($this->access_token);
    }
}
