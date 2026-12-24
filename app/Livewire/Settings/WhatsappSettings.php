<?php

namespace App\Livewire\Settings;

use App\Models\WhatsappLog;
use App\Models\WhatsappSetting;
use App\Services\WhatsappService;
use Livewire\Component;

class WhatsappSettings extends Component
{
    public $marqueeId = null;

    public $isEnabled = false;
    public $provider = 'wa_link'; // wa_link | cloud_api
    public $phoneNumberId = '';
    public $businessAccountId = '';
    public $accessToken = '';
    public $hasExistingToken = false;
    public $apiVersion = 'v21.0';
    public $defaultCountryCode = '92';
    public $autoSendPaymentReceipt = false;

    // Test message fields
    public $testPhone = '';
    public $testMessage = 'Assalam-o-Alaikum! This is a test notification from MarqueeCMS WhatsApp integration.';

    public function mount()
    {
        $user = auth()->user();
        abort_unless(
            $user && ($user->isSuperAdmin() || $user->isBusinessOwner() || $user->hasPermission('manage_settings')),
            403,
            'Unauthorized access to WhatsApp Integration Settings.'
        );

        $this->marqueeId = $user->getActiveMarqueeId();
        $setting = WhatsappSetting::withoutGlobalScope('tenant')
            ->where('marquee_id', $this->marqueeId)
            ->first();

        if ($setting) {
            $this->isEnabled = (bool) $setting->is_enabled;
            $this->provider = $setting->provider ?: 'wa_link';
            $this->phoneNumberId = $setting->phone_number_id ?? '';
            $this->businessAccountId = $setting->business_account_id ?? '';
            $this->hasExistingToken = ! empty($setting->access_token);
            $this->apiVersion = $setting->api_version ?: 'v21.0';
            $this->defaultCountryCode = $setting->default_country_code ?: '92';
            $this->autoSendPaymentReceipt = (bool) $setting->auto_send_payment_receipt;
        }
    }

    public function saveSettings()
    {
        $rules = [
            'provider' => 'required|in:wa_link,cloud_api',
            'apiVersion' => 'required|string|max:20',
            'defaultCountryCode' => 'required|string|max:10',
        ];

        if ($this->provider === 'cloud_api' && $this->isEnabled) {
            $rules['phoneNumberId'] = 'required|string|max:100';
            if (! $this->hasExistingToken) {
                $rules['accessToken'] = 'required|string|min:10';
            }
        }

        $this->validate($rules, [
            'phoneNumberId.required' => 'Meta Phone Number ID is required when Cloud API mode is enabled.',
            'accessToken.required' => 'Meta Permanent Access Token is required when Cloud API mode is enabled.',
        ]);

        $setting = WhatsappSetting::withoutGlobalScope('tenant')
            ->where('marquee_id', $this->marqueeId)
            ->first();

        $payload = [
            'marquee_id' => $this->marqueeId,
            'is_enabled' => (bool) $this->isEnabled,
            'provider' => $this->provider,
            'phone_number_id' => trim((string) $this->phoneNumberId) ?: null,
            'business_account_id' => trim((string) $this->businessAccountId) ?: null,
            'api_version' => trim((string) $this->apiVersion) ?: 'v21.0',
            'default_country_code' => preg_replace('/[^0-9]/', '', (string) $this->defaultCountryCode) ?: '92',
            'auto_send_payment_receipt' => (bool) $this->autoSendPaymentReceipt,
        ];

        if (! empty(trim((string) $this->accessToken))) {
            $payload['access_token'] = trim((string) $this->accessToken);
        }

        if ($setting) {
            $setting->update($payload);
        } else {
            $setting = WhatsappSetting::create($payload);
        }

        $this->accessToken = '';
        $this->hasExistingToken = ! empty($setting->fresh()->access_token);

        session()->flash('success', 'WhatsApp integration settings saved successfully.');
    }

    public function sendTestMessage()
    {
        $this->validate([
            'testPhone' => 'required|string|min:7',
            'testMessage' => 'required|string|min:3',
        ]);

        /** @var WhatsappService $service */
        $service = app(WhatsappService::class);
        $result = $service->dispatch(
            marqueeId: (int) $this->marqueeId,
            branchId: null,
            recipientPhone: $this->testPhone,
            recipientName: 'Test Recipient',
            documentType: 'test_message',
            referenceType: WhatsappSetting::class,
            referenceId: (int) ($service->getSetting((int) $this->marqueeId)?->id ?? 0),
            message: $this->testMessage,
            userId: auth()->id()
        );

        if ($result['mode'] === 'cloud_api') {
            if ($result['success']) {
                session()->flash('success', 'Test WhatsApp message sent directly via Meta Cloud API (ID: ' . ($result['message_id'] ?? 'OK') . ').');
            } else {
                session()->flash('error', 'Cloud API failed: ' . ($result['error'] ?? 'Unknown error') . '.');
            }
            return;
        }

        $this->dispatch('open-whatsapp-window', url: $result['wa_url']);
        session()->flash('success', 'WhatsApp share link generated and opened.');
    }

    public function render()
    {
        $logs = WhatsappLog::withoutGlobalScope('tenant')
            ->where('marquee_id', $this->marqueeId)
            ->with('user')
            ->orderByDesc('id')
            ->limit(25)
            ->get();

        return view('livewire.settings.whatsapp-settings', [
            'logs' => $logs,
        ])->layout('layouts.admin');
    }
}
