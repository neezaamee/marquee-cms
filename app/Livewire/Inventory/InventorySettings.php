<?php

namespace App\Livewire\Inventory;

use App\Models\Account;
use App\Models\InventorySetting;
use App\Services\InventoryService;
use Livewire\Component;

class InventorySettings extends Component
{
    public $inventory_asset_account_id = '';
    public $accounts_payable_account_id = '';

    public $accounts = [];
    public $parentAccountWarnings = [];

    protected $rules = [
        'inventory_asset_account_id' => 'required|exists:accounts,id',
        'accounts_payable_account_id' => 'required|exists:accounts,id',
    ];

    public function mount(InventoryService $inventoryService)
    {
        $marqueeId = auth()->user()->marquee_id;

        $settings = $inventoryService->getOrCreateSettings($marqueeId);
        $this->inventory_asset_account_id = $settings->inventory_asset_account_id ?? '';
        $this->accounts_payable_account_id = $settings->accounts_payable_account_id ?? '';

        $this->refreshParentAccountWarnings($marqueeId);

        // Fetch leaf level accounts (assets & liabilities)
        $this->accounts = Account::where('marquee_id', $marqueeId)
            ->whereDoesntHave('children')
            ->where('is_active', true)
            ->orderBy('account_code')
            ->get();
    }

    protected function refreshParentAccountWarnings(?int $marqueeId): void
    {
        $this->parentAccountWarnings = [];

        foreach ([
            'Inventory Asset Account' => $this->inventory_asset_account_id,
            'Accounts Payable Account' => $this->accounts_payable_account_id,
        ] as $label => $accountId) {
            if (!$accountId) {
                continue;
            }
            $acc = Account::withoutGlobalScope('tenant')
                ->where('marquee_id', $marqueeId)
                ->withCount('children')
                ->find($accountId);

            if ($acc && $acc->children_count > 0) {
                $this->parentAccountWarnings[] = "{$label} is currently mapped to parent/header account '{$acc->name}' ({$acc->account_code}), which has sub-accounts. Please select a leaf sub-account and save.";
            }
        }
    }

    public function save(InventoryService $inventoryService)
    {
        $this->validate();
        $marqueeId = auth()->user()->marquee_id;

        foreach ([
            'inventory_asset_account_id' => $this->inventory_asset_account_id,
            'accounts_payable_account_id' => $this->accounts_payable_account_id,
        ] as $field => $accountId) {
            $acc = Account::where('marquee_id', $marqueeId)->withCount('children')->find($accountId);
            if (!$acc) {
                $this->addError($field, 'Selected account does not belong to this workspace.');
                return;
            }
            if ($acc->children_count > 0) {
                $this->addError($field, "Cannot map parent/header account '{$acc->name}' ({$acc->account_code}). Please select a sub-account.");
                return;
            }
        }

        $settings = $inventoryService->getOrCreateSettings($marqueeId);
        $settings->update([
            'inventory_asset_account_id' => $this->inventory_asset_account_id,
            'accounts_payable_account_id' => $this->accounts_payable_account_id,
        ]);

        $this->parentAccountWarnings = [];
        session()->flash('success', 'Account mappings configured successfully.');
    }

    public function render()
    {
        return view('livewire.inventory.inventory-settings')
            ->layout('layouts.admin');
    }
}
