<div>
    <div class="card mb-3">
        <div class="card-header bg-body-tertiary d-flex flex-wrap justify-content-between align-items-center gap-2 py-2 px-3">
            <div>
                <h5 class="mb-0 fw-bold text-success">
                    <span class="fab fa-whatsapp me-2"></span>WhatsApp Integration Settings & Activity Log
                </h5>
                <small class="text-muted">Configure Meta WhatsApp Cloud API for direct PDF delivery, or use one-click WhatsApp Web links with signed PDF URLs.</small>
            </div>
        </div>
    </div>

    @if(session()->has('success'))
        <div class="alert alert-success alert-dismissible fade show py-2 fs-11" role="alert">
            <span class="fas fa-check-circle me-1"></span> {{ session('success') }}
            <button type="button" class="btn-close py-2" data-bs-dismiss="alert"></button>
        </div>
    @endif
    @if(session()->has('error'))
        <div class="alert alert-danger alert-dismissible fade show py-2 fs-11" role="alert">
            <span class="fas fa-exclamation-triangle me-1"></span> {{ session('error') }}
            <button type="button" class="btn-close py-2" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <div class="row g-3 mb-3">
        <!-- Settings Form -->
        <div class="col-lg-7">
            <div class="card h-100">
                <div class="card-header bg-light py-2">
                    <h6 class="mb-0 fw-bold text-700"><span class="fas fa-cogs me-2 text-primary"></span>Delivery Mode & Cloud API Credentials</h6>
                </div>
                <div class="card-body fs-11">
                    <form wire:submit.prevent="saveSettings">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label fw-bold">Delivery Mode</label>
                                <select wire:model.live="provider" class="form-select form-select-sm">
                                    <option value="wa_link">One-Click WhatsApp Links (Free / No API Keys)</option>
                                    <option value="cloud_api">Meta WhatsApp Cloud API (Direct Send + PDF Attachment)</option>
                                </select>
                            </div>
                            <div class="col-md-6 d-flex align-items-end">
                                <div class="form-check form-switch mb-1">
                                    <input wire:model.live="isEnabled" class="form-check-input" type="checkbox" id="waEnabledSwitch">
                                    <label class="form-check-label fw-bold text-dark" for="waEnabledSwitch">Enable Direct API Dispatch</label>
                                </div>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label fw-bold">Default Country Code</label>
                                <input wire:model="defaultCountryCode" type="text" class="form-control form-control-sm font-monospace" placeholder="92" />
                                <small class="text-muted">e.g. 92 for Pakistan (0300... becomes 92300...)</small>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-bold">Graph API Version</label>
                                <input wire:model="apiVersion" type="text" class="form-control form-control-sm font-monospace" placeholder="v21.0" />
                            </div>

                            @if($provider === 'cloud_api')
                                <div class="col-md-6">
                                    <label class="form-label fw-bold">Meta Phone Number ID</label>
                                    <input wire:model="phoneNumberId" type="text" class="form-control form-control-sm font-monospace @error('phoneNumberId') is-invalid @enderror" placeholder="e.g. 109876543210123" />
                                    @error('phoneNumberId') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-bold">WhatsApp Business Account ID (WABA)</label>
                                    <input wire:model="businessAccountId" type="text" class="form-control form-control-sm font-monospace" placeholder="Optional" />
                                </div>
                                <div class="col-12">
                                    <label class="form-label fw-bold">
                                        Meta Permanent Access Token
                                        @if($hasExistingToken)
                                            <span class="badge badge-subtle-success ms-1">Saved (Encrypted)</span>
                                        @endif
                                    </label>
                                    <input wire:model="accessToken" type="password" class="form-control form-control-sm font-monospace @error('accessToken') is-invalid @enderror"
                                           placeholder="{{ $hasExistingToken ? 'Leave blank to keep existing encrypted token...' : 'Paste EAAG... token from Meta Developer Portal' }}" />
                                    @error('accessToken') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                            @endif

                            <div class="col-12 pt-2 border-top d-flex justify-content-end">
                                <button type="submit" class="btn btn-primary btn-sm fw-bold">
                                    <span class="fas fa-save me-1"></span> Save WhatsApp Settings
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Test Dispatch Card -->
        <div class="col-lg-5">
            <div class="card h-100">
                <div class="card-header bg-light py-2">
                    <h6 class="mb-0 fw-bold text-700"><span class="fas fa-paper-plane me-2 text-success"></span>Test WhatsApp Dispatch</h6>
                </div>
                <div class="card-body fs-11">
                    <div class="mb-2">
                        <label class="form-label fw-bold">Recipient Phone Number</label>
                        <input wire:model="testPhone" type="text" class="form-control form-control-sm @error('testPhone') is-invalid @enderror" placeholder="0300-1234567 or 923001234567" />
                        @error('testPhone') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Test Message</label>
                        <textarea wire:model="testMessage" rows="3" class="form-control form-control-sm @error('testMessage') is-invalid @enderror"></textarea>
                        @error('testMessage') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <button wire:click="sendTestMessage" type="button" class="btn btn-success btn-sm w-100 fw-bold">
                        <span class="fab fa-whatsapp me-1"></span> Send Test Message
                    </button>
                    <div class="alert alert-info py-2 px-2 mt-3 mb-0 fs-10">
                        <strong>Tip:</strong> Even without Cloud API credentials, staff can click <strong>WhatsApp</strong> on any Quotation, Booking Invoice, Payment Receipt, or Customer Balance to open a pre-filled WhatsApp message containing a secure 7-day signed PDF link.
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Dispatch Audit Logs -->
    <div class="card">
        <div class="card-header bg-light py-2">
            <h6 class="mb-0 fw-bold text-700"><span class="fas fa-history me-2 text-primary"></span>Recent WhatsApp Dispatch History ({{ $logs->count() }})</h6>
        </div>
        <div class="table-responsive fs-11">
            <table class="table table-sm table-striped mb-0 align-middle">
                <thead class="bg-200">
                    <tr>
                        <th class="ps-3">Date / Time</th>
                        <th>Recipient</th>
                        <th>Document Type</th>
                        <th>Mode</th>
                        <th>Status</th>
                        <th>Attachment</th>
                        <th>Sent By</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($logs as $log)
                        <tr>
                            <td class="ps-3 text-nowrap">{{ $log->created_at->format('d-M-Y h:i A') }}</td>
                            <td>
                                <div class="fw-bold">{{ $log->recipient_name ?? '—' }}</div>
                                <div class="text-muted font-monospace fs-10">{{ $log->recipient_phone }}</div>
                            </td>
                            <td><span class="badge badge-subtle-primary text-uppercase">{{ str_replace('_', ' ', $log->document_type) }}</span></td>
                            <td><span class="badge badge-subtle-secondary">{{ $log->delivery_mode }}</span></td>
                            <td>
                                <span class="badge {{ $log->status === 'sent' ? 'badge-subtle-success' : ($log->status === 'failed' ? 'badge-subtle-danger' : 'badge-subtle-info') }}">
                                    {{ ucfirst(str_replace('_', ' ', $log->status)) }}
                                </span>
                                @if($log->error_message)
                                    <div class="text-danger fs-10">{{ $log->error_message }}</div>
                                @endif
                            </td>
                            <td class="font-monospace fs-10">{{ $log->attachment_name ?? 'Text Link' }}</td>
                            <td>{{ $log->user->name ?? 'System' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center py-4 text-muted">No WhatsApp messages dispatched yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
