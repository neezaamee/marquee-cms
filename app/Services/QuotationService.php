<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingExtraService;
use App\Models\BookingHistory;
use App\Models\BookingMenuItem;
use App\Models\Customer;
use App\Models\Hall;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\Quotation;
use App\Models\QuotationExtraService;
use App\Models\QuotationMenuItem;
use App\Models\Slot;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class QuotationService
{
    /**
     * Generate sequential quotation number (QT-YYYY-0001) scoped per marquee.
     */
    public function generateQuotationNumber(int $marqueeId, ?string $date = null): string
    {
        $year = $date ? Carbon::parse($date)->format('Y') : now()->format('Y');
        $prefix = "QT-{$year}-";

        $existingNumbers = Quotation::withoutGlobalScopes()
            ->withTrashed()
            ->where('marquee_id', $marqueeId)
            ->where('quotation_number', 'like', "{$prefix}%")
            ->pluck('quotation_number');

        $maxSeq = 0;
        foreach ($existingNumbers as $num) {
            if (preg_match('/^QT-\d{4}-(\d+)$/', $num, $matches)) {
                $maxSeq = max($maxSeq, (int) $matches[1]);
            }
        }

        $nextSeq = $maxSeq + 1;
        do {
            $candidate = $prefix . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
            $exists = Quotation::withoutGlobalScopes()
                ->withTrashed()
                ->where('marquee_id', $marqueeId)
                ->where('quotation_number', $candidate)
                ->exists();
            $nextSeq++;
        } while ($exists);

        return $candidate;
    }

    /**
     * Create a new booking quotation with halls, menu items, and extra services.
     */
    public function createQuotation(array $data, array $hallIds = [], array $menuItems = [], array $extraServices = []): Quotation
    {
        return DB::transaction(function () use ($data, $hallIds, $menuItems, $extraServices) {
            $marqueeId = (int) $data['marquee_id'];
            $noFood = ! empty($data['no_food']);
            $guestCount = (int) ($data['guest_count'] ?? 0);
            $perPlate = $noFood ? 0.00 : (float) ($data['per_plate_price'] ?? 0.00);

            $addonsTotal = $this->calculateAddonsTotal($extraServices);
            $baseExtraCharges = (float) ($data['extra_charges'] ?? 0.00);
            $effectiveExtraCharges = $baseExtraCharges > 0 ? $baseExtraCharges : $addonsTotal;

            $pricing = BookingPricingService::calculate([
                'guest_count' => $guestCount,
                'per_plate_price' => $perPlate,
                'hall_charges' => (float) ($data['hall_charges'] ?? 0.00),
                'extra_charges' => $effectiveExtraCharges,
                'discount_amount' => (float) ($data['discount_amount'] ?? 0.00),
                'security_deposit' => (float) ($data['security_deposit'] ?? 0.00),
                'tax_rate' => (float) ($data['tax_rate'] ?? 0.00),
            ]);

            $cleanHallIds = array_values(array_unique(array_filter(array_map('intval', $hallIds))));
            $primaryHallId = $cleanHallIds[0] ?? (! empty($data['hall_id']) ? (int) $data['hall_id'] : null);
            if ($primaryHallId && empty($cleanHallIds)) {
                $cleanHallIds = [$primaryHallId];
            }

            $quotationNumber = ! empty($data['quotation_number'])
                ? $data['quotation_number']
                : $this->generateQuotationNumber($marqueeId, $data['quotation_date'] ?? null);

            $quotation = Quotation::create([
                'marquee_id' => $marqueeId,
                'branch_id' => (int) $data['branch_id'],
                'quotation_number' => $quotationNumber,
                'lead_id' => ! empty($data['lead_id']) ? (int) $data['lead_id'] : null,
                'customer_id' => ! empty($data['customer_id']) ? (int) $data['customer_id'] : null,
                'client_name' => trim($data['client_name']),
                'client_phone' => trim($data['client_phone']),
                'client_email' => ! empty($data['client_email']) ? trim($data['client_email']) : null,
                'client_city' => ! empty($data['client_city']) ? trim($data['client_city']) : 'Lahore',
                'event_type_id' => ! empty($data['event_type_id']) ? (int) $data['event_type_id'] : null,
                'hall_id' => $primaryHallId,
                'slot_id' => ! empty($data['slot_id']) ? (int) $data['slot_id'] : null,
                'package_id' => $noFood ? null : (! empty($data['package_id']) ? (int) $data['package_id'] : null),
                'event_date' => Carbon::parse($data['event_date'])->format('Y-m-d'),
                'start_time' => ! empty($data['start_time']) ? $data['start_time'] : null,
                'end_time' => ! empty($data['end_time']) ? $data['end_time'] : null,
                'guest_count' => $guestCount,
                'no_food' => $noFood,
                'per_plate_price' => $perPlate,
                'package_amount' => $pricing['package_amount'],
                'hall_charges' => (float) ($data['hall_charges'] ?? 0.00),
                'extra_charges' => $effectiveExtraCharges,
                'discount_amount' => (float) ($data['discount_amount'] ?? 0.00),
                'security_deposit' => (float) ($data['security_deposit'] ?? 0.00),
                'tax_rate' => (float) ($data['tax_rate'] ?? 0.00),
                'tax_amount' => $pricing['tax_amount'],
                'subtotal' => $pricing['subtotal'],
                'grand_total' => $pricing['grand_total'],
                'quotation_date' => Carbon::parse($data['quotation_date'] ?? now())->format('Y-m-d'),
                'valid_until' => Carbon::parse($data['valid_until'] ?? now()->addDays(7))->format('Y-m-d'),
                'status' => $data['status'] ?? Quotation::STATUS_DRAFT,
                'notes' => ! empty($data['notes']) ? trim($data['notes']) : null,
                'terms_and_conditions' => ! empty($data['terms_and_conditions']) ? trim($data['terms_and_conditions']) : null,
                'created_by' => $data['created_by'] ?? auth()->id(),
            ]);

            $this->syncRelations($quotation, $cleanHallIds, $menuItems, $extraServices);

            // Sync CRM Lead status & activity when creating a quotation for a lead
            if ($quotation->lead_id) {
                $this->recordLeadQuotationActivity(
                    $quotation,
                    'Quotation #' . $quotation->quotation_number . ' generated (Rs. ' . number_format($quotation->grand_total, 2) . ', Valid until ' . $quotation->valid_until->format('d-M-Y') . ').',
                    $data['created_by'] ?? auth()->id()
                );
            }

            return $quotation->fresh(['halls', 'menuItems', 'extraServices', 'lead', 'customer', 'branch']);
        });
    }

    /**
     * Update an existing un-converted quotation.
     */
    public function updateQuotation(Quotation $quotation, array $data, array $hallIds = [], array $menuItems = [], array $extraServices = []): Quotation
    {
        if (! $quotation->can_edit) {
            throw new \RuntimeException('Converted quotations cannot be modified.');
        }

        return DB::transaction(function () use ($quotation, $data, $hallIds, $menuItems, $extraServices) {
            $locked = Quotation::withoutGlobalScope('tenant')->lockForUpdate()->findOrFail($quotation->id);

            $noFood = ! empty($data['no_food']);
            $guestCount = (int) ($data['guest_count'] ?? $locked->guest_count);
            $perPlate = $noFood ? 0.00 : (float) ($data['per_plate_price'] ?? 0.00);

            $addonsTotal = $this->calculateAddonsTotal($extraServices);
            $baseExtraCharges = (float) ($data['extra_charges'] ?? 0.00);
            $effectiveExtraCharges = $baseExtraCharges > 0 ? $baseExtraCharges : $addonsTotal;

            $pricing = BookingPricingService::calculate([
                'guest_count' => $guestCount,
                'per_plate_price' => $perPlate,
                'hall_charges' => (float) ($data['hall_charges'] ?? 0.00),
                'extra_charges' => $effectiveExtraCharges,
                'discount_amount' => (float) ($data['discount_amount'] ?? 0.00),
                'security_deposit' => (float) ($data['security_deposit'] ?? 0.00),
                'tax_rate' => (float) ($data['tax_rate'] ?? 0.00),
            ]);

            $cleanHallIds = array_values(array_unique(array_filter(array_map('intval', $hallIds))));
            $primaryHallId = $cleanHallIds[0] ?? (! empty($data['hall_id']) ? (int) $data['hall_id'] : null);
            if ($primaryHallId && empty($cleanHallIds)) {
                $cleanHallIds = [$primaryHallId];
            }

            $locked->update([
                'branch_id' => (int) ($data['branch_id'] ?? $locked->branch_id),
                'lead_id' => array_key_exists('lead_id', $data) ? (! empty($data['lead_id']) ? (int) $data['lead_id'] : null) : $locked->lead_id,
                'customer_id' => array_key_exists('customer_id', $data) ? (! empty($data['customer_id']) ? (int) $data['customer_id'] : null) : $locked->customer_id,
                'client_name' => trim($data['client_name'] ?? $locked->client_name),
                'client_phone' => trim($data['client_phone'] ?? $locked->client_phone),
                'client_email' => ! empty($data['client_email']) ? trim($data['client_email']) : null,
                'client_city' => ! empty($data['client_city']) ? trim($data['client_city']) : $locked->client_city,
                'event_type_id' => ! empty($data['event_type_id']) ? (int) $data['event_type_id'] : null,
                'hall_id' => $primaryHallId,
                'slot_id' => ! empty($data['slot_id']) ? (int) $data['slot_id'] : null,
                'package_id' => $noFood ? null : (! empty($data['package_id']) ? (int) $data['package_id'] : null),
                'event_date' => Carbon::parse($data['event_date'])->format('Y-m-d'),
                'start_time' => ! empty($data['start_time']) ? $data['start_time'] : null,
                'end_time' => ! empty($data['end_time']) ? $data['end_time'] : null,
                'guest_count' => $guestCount,
                'no_food' => $noFood,
                'per_plate_price' => $perPlate,
                'package_amount' => $pricing['package_amount'],
                'hall_charges' => (float) ($data['hall_charges'] ?? 0.00),
                'extra_charges' => $effectiveExtraCharges,
                'discount_amount' => (float) ($data['discount_amount'] ?? 0.00),
                'security_deposit' => (float) ($data['security_deposit'] ?? 0.00),
                'tax_rate' => (float) ($data['tax_rate'] ?? 0.00),
                'tax_amount' => $pricing['tax_amount'],
                'subtotal' => $pricing['subtotal'],
                'grand_total' => $pricing['grand_total'],
                'quotation_date' => Carbon::parse($data['quotation_date'] ?? $locked->quotation_date)->format('Y-m-d'),
                'valid_until' => Carbon::parse($data['valid_until'] ?? $locked->valid_until)->format('Y-m-d'),
                'status' => $data['status'] ?? $locked->status,
                'notes' => ! empty($data['notes']) ? trim($data['notes']) : null,
                'terms_and_conditions' => ! empty($data['terms_and_conditions']) ? trim($data['terms_and_conditions']) : null,
                'updated_by' => $data['updated_by'] ?? auth()->id(),
            ]);

            $this->syncRelations($locked, $cleanHallIds, $menuItems, $extraServices);

            return $locked->fresh(['halls', 'menuItems', 'extraServices', 'lead', 'customer', 'branch']);
        });
    }

    /**
     * Transition quotation lifecycle status (sent, accepted, rejected).
     */
    public function updateStatus(Quotation $quotation, string $newStatus, ?int $userId = null): Quotation
    {
        $allowed = [
            Quotation::STATUS_DRAFT,
            Quotation::STATUS_SENT,
            Quotation::STATUS_ACCEPTED,
            Quotation::STATUS_REJECTED,
            Quotation::STATUS_EXPIRED,
        ];

        if (! in_array($newStatus, $allowed, true)) {
            throw new \InvalidArgumentException("Invalid quotation status: {$newStatus}");
        }

        if ($quotation->status === Quotation::STATUS_CONVERTED) {
            throw new \RuntimeException('Converted quotations cannot change status.');
        }

        $quotation->update([
            'status' => $newStatus,
            'updated_by' => $userId ?? auth()->id(),
        ]);

        if ($newStatus === Quotation::STATUS_SENT && $quotation->lead_id) {
            $this->recordLeadQuotationActivity(
                $quotation,
                'Quotation #' . $quotation->quotation_number . ' marked as Sent to client.',
                $userId ?? auth()->id()
            );
        }

        return $quotation->fresh();
    }

    /**
     * Convert an accepted/active quotation into a Reserved Booking.
     */
    public function convertToBooking(Quotation $quotation, ?int $userId = null): Booking
    {
        $actorId = $userId ?? auth()->id();

        return DB::transaction(function () use ($quotation, $actorId) {
            /** @var Quotation $lockedQuote */
            $lockedQuote = Quotation::withoutGlobalScope('tenant')
                ->with(['halls', 'menuItems', 'extraServices', 'slot', 'lead'])
                ->lockForUpdate()
                ->findOrFail($quotation->id);

            if ($lockedQuote->status === Quotation::STATUS_CONVERTED || ! empty($lockedQuote->converted_booking_id)) {
                throw new \RuntimeException('This quotation has already been converted to a booking.');
            }

            if ($lockedQuote->status === Quotation::STATUS_REJECTED) {
                throw new \RuntimeException('Rejected quotations cannot be converted to a booking.');
            }

            $hallIds = $lockedQuote->halls->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
            if (empty($hallIds) && $lockedQuote->hall_id) {
                $hallIds = [(int) $lockedQuote->hall_id];
            }

            if (empty($hallIds)) {
                throw new \RuntimeException('Please assign at least one hall on the quotation before converting to a booking.');
            }

            $eventDate = $lockedQuote->event_date->format('Y-m-d');
            [$startTimeStr, $endTimeStr, $startDateTime, $endDateTime] = $this->resolveBookingTimes($lockedQuote, $eventDate);

            // Lock date rows and check slot availability across every selected hall
            $availabilityService = new AvailabilityService();
            foreach ($hallIds as $hId) {
                DB::table('bookings')
                    ->where('marquee_id', $lockedQuote->marquee_id)
                    ->where('hall_id', $hId)
                    ->where('booking_date', $eventDate)
                    ->lockForUpdate()
                    ->get();

                if (! $availabilityService->checkAvailability($hId, $eventDate, $startTimeStr, $endTimeStr)) {
                    $hallName = Hall::find($hId)?->hall_name ?? 'Hall #' . $hId;
                    throw new \RuntimeException("Availability conflict: {$hallName} is already booked on {$eventDate} for the selected time slot.");
                }
            }

            $customer = $this->resolveOrCreateCustomer($lockedQuote);
            $primaryHallId = $hallIds[0];

            $booking = Booking::create([
                'marquee_id' => $lockedQuote->marquee_id,
                'branch_id' => $lockedQuote->branch_id,
                'customer_id' => $customer->id,
                'event_type_id' => $lockedQuote->event_type_id,
                'hall_id' => $primaryHallId,
                'slot_id' => $lockedQuote->slot_id,
                'package_id' => $lockedQuote->no_food ? null : $lockedQuote->package_id,
                'booking_date' => $eventDate,
                'start_time' => $startDateTime,
                'end_time' => $endDateTime,
                'guest_count' => $lockedQuote->guest_count,
                'tentative_guests' => $lockedQuote->guest_count,
                'confirmed_guests' => $lockedQuote->guest_count,
                'guest_status' => 'Confirmed',
                'per_plate_price' => $lockedQuote->per_plate_price,
                'package_amount' => $lockedQuote->package_amount,
                'hall_charges' => $lockedQuote->hall_charges,
                'extra_charges' => $lockedQuote->extra_charges,
                'discount_amount' => $lockedQuote->discount_amount,
                'security_deposit' => $lockedQuote->security_deposit,
                'tax_rate' => $lockedQuote->tax_rate,
                'tax_amount' => $lockedQuote->tax_amount,
                'subtotal' => $lockedQuote->subtotal,
                'grand_total' => $lockedQuote->grand_total,
                'special_instructions' => $lockedQuote->notes,
                'booking_status' => 'Reserved',
                'payment_status' => 'Pending',
                'no_food' => $lockedQuote->no_food,
                'created_by' => $actorId,
            ]);

            $booking->halls()->sync($hallIds);

            foreach ($lockedQuote->menuItems->values() as $idx => $menuItem) {
                BookingMenuItem::create([
                    'booking_id' => $booking->id,
                    'menu_item_id' => $menuItem->id,
                    'custom_note' => $menuItem->pivot->custom_note ?? null,
                    'managed_by_host' => (bool) ($menuItem->pivot->managed_by_host ?? false),
                    'sort_order' => $idx,
                ]);
            }

            foreach ($lockedQuote->extraServices as $extra) {
                BookingExtraService::create([
                    'booking_id' => $booking->id,
                    'extra_service_id' => $extra->extra_service_id,
                    'service_name' => $extra->service_name,
                    'unit_price' => $extra->unit_price,
                    'quantity' => $extra->quantity,
                    'total_price' => $extra->total_price,
                ]);
            }

            BookingHistory::create([
                'booking_id' => $booking->id,
                'user_id' => $actorId,
                'status_from' => null,
                'status_to' => 'Reserved',
                'payment_status_from' => null,
                'payment_status_to' => 'Pending',
                'notes' => 'Converted from Quotation #' . $lockedQuote->quotation_number . '.',
            ]);

            app(BookingFinancialService::class)->recalculateBookingFinancials($booking);

            $lockedQuote->update([
                'customer_id' => $customer->id,
                'status' => Quotation::STATUS_CONVERTED,
                'converted_booking_id' => $booking->id,
                'converted_at' => now(),
                'updated_by' => $actorId,
            ]);

            if ($lockedQuote->lead_id && $lockedQuote->lead) {
                $lockedQuote->lead->update([
                    'customer_id' => $customer->id,
                    'status' => 'converted',
                    'converted_booking_id' => $booking->id,
                    'updated_by' => $actorId,
                ]);

                LeadActivity::create([
                    'lead_id' => $lockedQuote->lead_id,
                    'user_id' => $actorId,
                    'activity_type' => 'status_change',
                    'notes' => 'Quotation #' . $lockedQuote->quotation_number . ' converted to Booking #' . $booking->booking_number . '.',
                ]);
            }

            return $booking->fresh(['customer', 'halls', 'menuItems', 'extraServices']);
        });
    }

    private function syncRelations(Quotation $quotation, array $hallIds, array $menuItems, array $extraServices): void
    {
        $quotation->halls()->sync($hallIds);

        QuotationMenuItem::where('quotation_id', $quotation->id)->delete();
        foreach (array_values($menuItems) as $idx => $item) {
            $menuItemId = (int) ($item['id'] ?? $item['menu_item_id'] ?? 0);
            if ($menuItemId <= 0) {
                continue;
            }
            QuotationMenuItem::create([
                'quotation_id' => $quotation->id,
                'menu_item_id' => $menuItemId,
                'custom_note' => ! empty($item['custom_note']) ? $item['custom_note'] : null,
                'managed_by_host' => ! empty($item['managed_by_host']),
                'sort_order' => $idx,
            ]);
        }

        QuotationExtraService::where('quotation_id', $quotation->id)->delete();
        foreach ($extraServices as $extra) {
            $qty = max(1, (int) ($extra['quantity'] ?? 1));
            $unitPrice = (float) ($extra['unit_price'] ?? $extra['price'] ?? 0);
            $name = trim((string) ($extra['service_name'] ?? $extra['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            QuotationExtraService::create([
                'quotation_id' => $quotation->id,
                'extra_service_id' => ! empty($extra['extra_service_id']) && is_numeric($extra['extra_service_id']) ? (int) $extra['extra_service_id'] : null,
                'service_name' => $name,
                'unit_price' => $unitPrice,
                'quantity' => $qty,
                'total_price' => round($unitPrice * $qty, 2),
            ]);
        }
    }

    private function calculateAddonsTotal(array $extraServices): float
    {
        $sum = 0.0;
        foreach ($extraServices as $extra) {
            $qty = max(1, (int) ($extra['quantity'] ?? 1));
            $unitPrice = (float) ($extra['unit_price'] ?? $extra['price'] ?? 0);
            $sum += $unitPrice * $qty;
        }

        return round($sum, 2);
    }

    private function resolveBookingTimes(Quotation $quotation, string $eventDate): array
    {
        $startRaw = $quotation->start_time;
        $endRaw = $quotation->end_time;

        if ((empty($startRaw) || empty($endRaw)) && $quotation->slot) {
            $startRaw = $quotation->slot->start_time;
            $endRaw = $quotation->slot->end_time;
        }

        if (empty($startRaw) || empty($endRaw)) {
            $startRaw = '19:00:00';
            $endRaw = '23:00:00';
        }

        $startTimeOnly = Carbon::parse($startRaw)->format('H:i:s');
        $endTimeOnly = Carbon::parse($endRaw)->format('H:i:s');

        $startDt = Carbon::parse("{$eventDate} {$startTimeOnly}");
        $endDt = Carbon::parse("{$eventDate} {$endTimeOnly}");
        if ($endDt->lt($startDt)) {
            $endDt->addDay();
        }

        return [
            $startTimeOnly,
            $endTimeOnly,
            $startDt->format('Y-m-d H:i:s'),
            $endDt->format('Y-m-d H:i:s'),
        ];
    }

    private function resolveOrCreateCustomer(Quotation $quotation): Customer
    {
        if ($quotation->customer_id) {
            $existing = Customer::withoutGlobalScope('tenant')->find($quotation->customer_id);
            if ($existing) {
                return $existing;
            }
        }

        $cleanPhone = str_replace(['-', ' '], '', $quotation->client_phone);
        $matched = Customer::withoutGlobalScope('tenant')
            ->where('marquee_id', $quotation->marquee_id)
            ->where(function ($q) use ($quotation, $cleanPhone) {
                $q->where('phone_number', $quotation->client_phone)
                    ->orWhere('phone_number', $cleanPhone);
            })
            ->first();

        if ($matched) {
            return $matched;
        }

        $nameParts = explode(' ', trim($quotation->client_name), 2);

        return Customer::create([
            'marquee_id' => $quotation->marquee_id,
            'customer_type' => 'Individual',
            'first_name' => $nameParts[0],
            'last_name' => $nameParts[1] ?? '',
            'phone_number' => $quotation->client_phone,
            'email' => $quotation->client_email,
            'city' => $quotation->client_city ?: 'Lahore',
            'notes' => 'Auto-created from Quotation #' . $quotation->quotation_number,
            'status' => 'Active',
        ]);
    }

    private function recordLeadQuotationActivity(Quotation $quotation, string $notes, ?int $userId): void
    {
        $lead = Lead::withoutGlobalScope('tenant')->find($quotation->lead_id);
        if (! $lead) {
            return;
        }

        if (in_array($lead->status, ['new', 'contacted', 'site_visit'], true)) {
            $lead->update([
                'status' => 'negotiation',
                'updated_by' => $userId,
            ]);
        }

        LeadActivity::create([
            'lead_id' => $lead->id,
            'user_id' => $userId,
            'activity_type' => 'quotation_sent',
            'notes' => $notes,
        ]);
    }
}
