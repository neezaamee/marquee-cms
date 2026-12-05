<?php

namespace App\Services;

use App\Models\Account;
use App\Models\InventoryItem;
use App\Models\InventorySetting;
use App\Models\Supplier;
use App\Models\SupplierLedger;
use Illuminate\Support\Facades\DB;

class InventoryService
{
    /**
     * Generate the next unique item code for a tenant.
     */
    public function generateNextItemCode(?int $marqueeId): string
    {
        $existingCodes = InventoryItem::withTrashed()
            ->where('marquee_id', $marqueeId)
            ->pluck('item_code');

        $maxNum = 0;
        foreach ($existingCodes as $c) {
            if (preg_match('/ITEM-(\d+)/', (string) $c, $m)) {
                $num = (int) $m[1];
                if ($num > $maxNum) {
                    $maxNum = $num;
                }
            }
        }

        do {
            $maxNum++;
            $code = 'ITEM-' . str_pad($maxNum, 5, '0', STR_PAD_LEFT);
        } while ($existingCodes->contains($code));

        return $code;
    }

    /**
     * Generate the next unique supplier code for a tenant.
     */
    public function generateNextSupplierCode(?int $marqueeId): string
    {
        $existingCodes = Supplier::withTrashed()
            ->where('marquee_id', $marqueeId)
            ->pluck('supplier_code');

        $maxNum = 0;
        foreach ($existingCodes as $c) {
            if (preg_match('/SUP-(\d+)/', (string) $c, $m)) {
                $num = (int) $m[1];
                if ($num > $maxNum) {
                    $maxNum = $num;
                }
            }
        }

        do {
            $maxNum++;
            $code = 'SUP-' . str_pad($maxNum, 5, '0', STR_PAD_LEFT);
        } while ($existingCodes->contains($code));

        return $code;
    }

    /**
     * Generate the next unique supplier category code for a tenant.
     */
    public function generateNextSupplierCategoryCode(?int $marqueeId): string
    {
        $existingCodes = \App\Models\SupplierCategory::withTrashed()
            ->where('marquee_id', $marqueeId)
            ->pluck('code');

        $maxNum = 0;
        foreach ($existingCodes as $c) {
            if (preg_match('/SC-(\d+)/', (string) $c, $m)) {
                $num = (int) $m[1];
                if ($num > $maxNum) {
                    $maxNum = $num;
                }
            }
        }

        do {
            $maxNum++;
            $code = 'SC-' . str_pad($maxNum, 3, '0', STR_PAD_LEFT);
        } while ($existingCodes->contains($code));

        return $code;
    }

    /**
     * Seed default supplier categories into a tenant if not already existing.
     */
    public function seedDefaultSupplierCategories(int $marqueeId): void
    {
        $defaults = [
            ['name' => 'Meat & Poultry', 'code' => 'SC-MEAT', 'description' => 'Fresh and frozen poultry, beef, mutton, and meats', 'sort_order' => 1],
            ['name' => 'Grocery', 'code' => 'SC-GROC', 'description' => 'Grains, pulses, rice, flour, and dry pantry essentials', 'sort_order' => 2],
            ['name' => 'Dairy', 'code' => 'SC-DAIRY', 'description' => 'Fresh milk, yogurt, butter, cream, cheese, and dairy staples', 'sort_order' => 3],
            ['name' => 'Fruits & Vegetables', 'code' => 'SC-VEG', 'description' => 'Fresh seasonal vegetables, fruits, herbs, and salad produce', 'sort_order' => 4],
            ['name' => 'Beverages', 'code' => 'SC-BEV', 'description' => 'Soft drinks, mineral water, juices, tea, and bottling', 'sort_order' => 5],
            ['name' => 'Bakery', 'code' => 'SC-BAKERY', 'description' => 'Fresh breads, naans, buns, cakes, and confectionery', 'sort_order' => 6],
            ['name' => 'Spices', 'code' => 'SC-SPICE', 'description' => 'Whole and ground spices, seasonings, cooking oils, and condiments', 'sort_order' => 7],
            ['name' => 'Disposable / Packaging', 'code' => 'SC-PKG', 'description' => 'Disposable containers, tableware, and packaging materials', 'sort_order' => 8],
            ['name' => 'Cleaning & Chemicals', 'code' => 'SC-CHEM', 'description' => 'Detergents, dishwashing liquids, sanitizers, and cleaning supplies', 'sort_order' => 9],
            ['name' => 'Equipment', 'code' => 'SC-EQUIP', 'description' => 'Catering equipment, utensils, chafing dishes, and kitchenware', 'sort_order' => 10],
            ['name' => 'Other', 'code' => 'SC-OTHER', 'description' => 'Miscellaneous general suppliers and third-party provisioners', 'sort_order' => 11],
        ];

        foreach ($defaults as $cat) {
            \App\Models\SupplierCategory::firstOrCreate(
                ['marquee_id' => $marqueeId, 'code' => $cat['code']],
                [
                    'name' => $cat['name'],
                    'description' => $cat['description'],
                    'sort_order' => $cat['sort_order'],
                    'status' => 'Active',
                ]
            );
        }
    }

    /**
     * Get or create default inventory settings for a tenant.
     */
    public function getOrCreateSettings(?int $marqueeId): InventorySetting
    {
        $marqueeId = $marqueeId ?: auth()->user()?->getActiveMarqueeId();

        $settings = InventorySetting::withoutGlobalScope('tenant')
            ->where('marquee_id', $marqueeId)
            ->first();

        if (!$settings) {
            // Find default pre-seeded accounts (or single leaf sub-accounts if 1004/2001 are parents)
            $inventoryAccount = Account::withoutGlobalScope('tenant')
                ->where('marquee_id', $marqueeId)
                ->where('account_code', '1004') // Pre-seeded Inventory Asset
                ->first();

            $payableAccount = Account::withoutGlobalScope('tenant')
                ->where('marquee_id', $marqueeId)
                ->where('account_code', '2001') // Pre-seeded Accounts Payable
                ->first();

            $resolvedAssetId = $this->resolvePostingAccountId($marqueeId, $inventoryAccount?->id, '1004') ?? $inventoryAccount?->id;
            $resolvedPayableId = $this->resolvePostingAccountId($marqueeId, $payableAccount?->id, '2001') ?? $payableAccount?->id;

            $settings = InventorySetting::withoutGlobalScope('tenant')->firstOrCreate(
                ['marquee_id' => $marqueeId],
                [
                    'inventory_asset_account_id' => $resolvedAssetId,
                    'accounts_payable_account_id' => $resolvedPayableId,
                ]
            );
        }

        return $settings;
    }

    /**
     * Resolve a postable leaf GL account ID for a configured account.
     * If the configured account has sub-accounts, resolve an unambiguous active leaf child
     * (preferring a supplier match, or a single active leaf sub-account).
     */
    public function resolvePostingAccountId(
        int $marqueeId,
        ?int $configuredAccountId,
        string $fallbackCode,
        ?string $preferredName = null,
        ?string $preferredCode = null
    ): ?int {
        $account = null;

        if ($configuredAccountId) {
            $account = Account::withoutGlobalScope('tenant')
                ->where('marquee_id', $marqueeId)
                ->find($configuredAccountId);
        }

        if (!$account) {
            $account = Account::withoutGlobalScope('tenant')
                ->where('marquee_id', $marqueeId)
                ->where('account_code', $fallbackCode)
                ->first();
        }

        if (!$account) {
            return null;
        }

        if (!$account->children()->exists()) {
            return (int) $account->id;
        }

        $leafAccounts = $this->collectActiveLeafDescendants($account);

        if ($leafAccounts->isEmpty()) {
            return null;
        }

        // Prefer an exact match by supplier code or name if sub-accounts are per-supplier
        $normCode = $preferredCode ? strtolower(trim($preferredCode)) : null;
        $normName = $preferredName ? strtolower(trim($preferredName)) : null;

        if ($normCode || $normName) {
            $exactMatches = $leafAccounts->filter(function (Account $leaf) use ($normCode, $normName) {
                $leafCode = strtolower(trim((string) $leaf->account_code));
                $leafName = strtolower(trim((string) $leaf->name));

                return ($normCode && $leafCode === $normCode)
                    || ($normName && $leafName === $normName);
            });

            if ($exactMatches->count() === 1) {
                return (int) $exactMatches->first()->id;
            }
        }

        // Safe auto-resolution when only a single active sub-account exists
        if ($leafAccounts->count() === 1) {
            return (int) $leafAccounts->first()->id;
        }

        return null;
    }

    /**
     * Resolve a required postable leaf GL account ID or throw an actionable configuration error.
     */
    public function requirePostingAccountId(
        int $marqueeId,
        ?int $configuredAccountId,
        string $fallbackCode,
        string $label,
        ?string $preferredName = null,
        ?string $preferredCode = null
    ): int {
        $resolvedId = $this->resolvePostingAccountId(
            $marqueeId,
            $configuredAccountId,
            $fallbackCode,
            $preferredName,
            $preferredCode
        );

        if ($resolvedId) {
            return $resolvedId;
        }

        $parent = $configuredAccountId
            ? Account::withoutGlobalScope('tenant')->where('marquee_id', $marqueeId)->find($configuredAccountId)
            : Account::withoutGlobalScope('tenant')->where('marquee_id', $marqueeId)->where('account_code', $fallbackCode)->first();

        if ($parent && $parent->children()->exists()) {
            $suffix = $preferredName ? " or create a matching sub-account for '{$preferredName}'" : '';
            throw new \InvalidArgumentException(
                "Cannot post directly to header/parent account '{$parent->name}' ({$parent->account_code}). "
                . "Please select a leaf {$label} sub-account in Inventory Settings > Account Mappings{$suffix}."
            );
        }

        throw new \InvalidArgumentException("Account mappings for {$label} are not configured in Inventory Settings.");
    }

    /**
     * Collect all active leaf descendant accounts under a parent account.
     */
    protected function collectActiveLeafDescendants(Account $parent, array &$visited = []): \Illuminate\Support\Collection
    {
        $leaves = collect();
        $children = Account::withoutGlobalScope('tenant')
            ->where('marquee_id', $parent->marquee_id)
            ->where('parent_id', $parent->id)
            ->orderBy('account_code')
            ->get();

        foreach ($children as $child) {
            if (in_array($child->id, $visited, true)) {
                continue;
            }
            $visited[] = $child->id;

            if ($child->children()->exists()) {
                $leaves = $leaves->merge($this->collectActiveLeafDescendants($child, $visited));
            } elseif ($child->is_active) {
                $leaves->push($child);
            }
        }

        return $leaves;
    }

    /**
     * Record a transaction in the supplier's ledger.
     */
    public function recordSupplierTransaction(
        ?int $marqueeId,
        int $supplierId,
        string $date,
        float $debit,
        float $credit,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $voucherNo = null,
        ?string $description = null,
        ?string $supplierInvoiceNo = null
    ): SupplierLedger {
        return DB::transaction(function () use (
            $marqueeId,
            $supplierId,
            $date,
            $debit,
            $credit,
            $referenceType,
            $referenceId,
            $voucherNo,
            $description,
            $supplierInvoiceNo
        ) {
            // 1. Get supplier
            $supplier = Supplier::findOrFail($supplierId);

            // 2. Create entry (initial running balance will be synchronized by rebuildSupplierLedger)
            $ledger = SupplierLedger::create([
                'marquee_id' => $marqueeId,
                'supplier_id' => $supplierId,
                'transaction_date' => $date,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'voucher_no' => $voucherNo,
                'supplier_invoice_no' => $supplierInvoiceNo,
                'debit' => $debit,
                'credit' => $credit,
                'running_balance' => 0.00,
                'description' => $description,
            ]);

            // 3. Rebuild all running balances chronologically for data integrity
            $this->rebuildSupplierLedger($supplierId);

            return $ledger->fresh();
        });
    }

    /**
     * Recalculate supplier's ledger balances from scratch (optional utility for data integrity).
     */
    public function rebuildSupplierLedger(int $supplierId): void
    {
        DB::transaction(function () use ($supplierId) {
            $supplier = Supplier::findOrFail($supplierId);
            $ledgers = SupplierLedger::where('supplier_id', $supplierId)
                ->orderBy('transaction_date', 'asc')
                ->orderByRaw("CASE WHEN reference_type = 'OpeningBalance' THEN 0 ELSE 1 END ASC")
                ->orderBy('id', 'asc')
                ->get();

            // Check if there is an explicit OpeningBalance row in ledgers
            $hasOpeningBalanceRow = $ledgers->contains(fn($l) => $l->reference_type === 'OpeningBalance');

            // If an OpeningBalance row exists, initial running balance starts at 0 before ledger entries,
            // because the OpeningBalance row itself credits the opening balance amount.
            // If no OpeningBalance row exists, base running balance starts at $supplier->opening_balance.
            $runningBalance = $hasOpeningBalanceRow ? 0.00 : (float) $supplier->opening_balance;

            foreach ($ledgers as $ledger) {
                $runningBalance = round($runningBalance + (float) $ledger->credit - (float) $ledger->debit, 2);
                $ledger->update(['running_balance' => $runningBalance]);
            }
        });
    }
}
