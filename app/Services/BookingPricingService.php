<?php

namespace App\Services;

class BookingPricingService
{
    /**
     * Calculate financial summary based on input values.
     *
     * @param array $data
     * @return array
     */
    public static function calculate(array $data): array
    {
        $guestCount = intval($data['guest_count'] ?? 0);
        $perPlatePrice = floatval($data['per_plate_price'] ?? 0);
        $hallCharges = floatval($data['hall_charges'] ?? 0);
        $extraCharges = floatval($data['extra_charges'] ?? 0);
        $hostDeductionAmount = floatval($data['host_deduction_amount'] ?? 0);
        $discountAmount = floatval($data['discount_amount'] ?? 0);
        $securityDeposit = floatval($data['security_deposit'] ?? 0);
        
        // Tax rate defaults to 13% (standard service sales tax)
        $taxRate = floatval($data['tax_rate'] ?? 13.00);

        // Subtotals calculation (host-managed item deductions apply before tax)
        $packageAmount = $guestCount * $perPlatePrice;
        $subtotal = max(0.0, $packageAmount + $hallCharges + $extraCharges - $hostDeductionAmount - $discountAmount);
        
        // Calculate tax based on subtotal (before security deposit, as security deposit is refundable/non-revenue)
        $taxAmount = ($subtotal * $taxRate) / 100;
        
        // Grand total includes security deposit and tax
        $grandTotal = $subtotal + $taxAmount + $securityDeposit;

        return [
            'package_amount' => round($packageAmount, 2),
            'host_deduction_amount' => round($hostDeductionAmount, 2),
            'subtotal' => round($subtotal, 2),
            'tax_amount' => round($taxAmount, 2),
            'grand_total' => round($grandTotal, 2),
        ];
    }

    /**
     * Calculate deduction for a single host-managed menu item (flat lump-sum or per-plate * guests).
     */
    public static function calculateHostItemDeduction(bool $managedByHost, ?string $type, float $value, int $guestCount): float
    {
        if (! $managedByHost || $value <= 0) {
            return 0.00;
        }

        $deduction = ($type === 'per_plate')
            ? ($value * max(0, $guestCount))
            : $value;

        return round(max(0.0, $deduction), 2);
    }

    /**
     * Sum host-managed item deductions across a list of menu item arrays/models.
     */
    public static function sumHostDeductions(iterable $items, int $guestCount): float
    {
        $total = 0.0;
        foreach ($items as $item) {
            $managed = is_array($item)
                ? ! empty($item['managed_by_host'])
                : ! empty($item->pivot->managed_by_host ?? $item->managed_by_host ?? false);
            $type = is_array($item)
                ? ($item['host_deduction_type'] ?? 'flat')
                : ($item->pivot->host_deduction_type ?? $item->host_deduction_type ?? 'flat');
            $val = (float) (is_array($item)
                ? ($item['host_deduction_value'] ?? 0)
                : ($item->pivot->host_deduction_value ?? $item->host_deduction_value ?? 0));

            $total += self::calculateHostItemDeduction($managed, $type, $val, $guestCount);
        }

        return round($total, 2);
    }
}
