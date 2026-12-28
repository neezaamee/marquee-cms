<td class="text-center align-middle" style="min-width: 190px;">
    <div class="d-flex flex-column align-items-center gap-1">
        <div class="form-check form-switch mb-0">
            <input class="form-check-input" type="checkbox" wire:model.live="bookingMenuItems.{{ $idx }}.managed_by_host" id="{{ $idPrefix }}_managed_by_host_{{ $idx }}" {{ $noFood ? 'disabled checked' : '' }} />
            <label class="form-check-label fs-11 {{ !empty($item['managed_by_host']) ? 'text-danger fw-bold' : 'text-muted' }}" for="{{ $idPrefix }}_managed_by_host_{{ $idx }}">
                {{ !empty($item['managed_by_host']) ? 'By Host' : 'By Marquee' }}
            </label>
        </div>
        @if(!$noFood && !empty($item['managed_by_host']))
            <div class="input-group input-group-sm" style="max-width: 210px;">
                <select wire:model.live="bookingMenuItems.{{ $idx }}.host_deduction_type" class="form-select form-select-sm px-1 fs-11" style="max-width: 82px;" title="Deduction type">
                    <option value="flat">Flat</option>
                    <option value="per_plate">/Plate</option>
                </select>
                <span class="input-group-text px-1 fs-11">Rs.</span>
                <input wire:model.live="bookingMenuItems.{{ $idx }}.host_deduction_value" type="number" step="0.01" min="0" class="form-control form-control-sm text-end font-monospace px-1 fs-11" placeholder="0" title="Host item deduction amount (applied before tax)" />
            </div>
        @endif
    </div>
</td>
