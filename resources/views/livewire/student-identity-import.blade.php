<div class="healthsync-dashboard student-identity-import-workspace">
<style>
    .wcc-import-preview-table tbody tr {
        transition: background-color 0.15s ease, box-shadow 0.15s ease;
    }
    table.wcc-import-preview-table tbody tr:hover,
    table.wcc-import-preview-table tbody tr:focus-within {
        background-color: #bfdbfe !important;
        box-shadow: inset 4px 0 0 #1d4ed8;
    }
    table.wcc-import-preview-table tbody tr:hover td,
    table.wcc-import-preview-table tbody tr:focus-within td {
        background-color: #bfdbfe !important;
    }
    table.wcc-import-preview-table tbody tr:hover input,
    table.wcc-import-preview-table tbody tr:focus-within input {
        border-color: #3b82f6 !important;
        background-color: #eff6ff !important;
    }
</style>

    @include('livewire.partials.clinical-navigation', ['active' => 'identity-tracker'])

    <main class="main-content">
        @include('livewire.partials.workspace-topbar', ['section' => 'Clinic / Student identity import'])

        <div class="page-heading">
            <div>
                <h2>Import student identities</h2>
                <p>Review and correct a local CSV or Excel worksheet before importing records.</p>
            </div>
            <a href="/patient-identities" wire:navigate style="display:inline-flex;align-items:center;border-radius:0.65rem;background-color:#fef2f2;border:1px solid #fecaca;color:#b91c1c;padding:0.5rem 1rem;font-size:0.82rem;font-weight:600;text-decoration:none;">Back to identity directory</a>
        </div>

        @if (session()->has('status'))
            <div
                wire:key="status-toast-{{ md5((string) session('status')) }}"
                x-data="{ key: $el.getAttribute('wire:key'), show: !(window.__wccDismissed && window.__wccDismissed[$el.getAttribute('wire:key')]), close() { this.show = false; window.__wccDismissed = window.__wccDismissed || {}; window.__wccDismissed[this.key] = true; }, init() { if (this.show) setTimeout(() => this.close(), 5000); } }"
                x-show="show"
                x-transition:enter="transition ease-out duration-200"
                x-transition:enter-start="opacity-0 translate-y-2 scale-95"
                x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                x-transition:leave="transition ease-in duration-150"
                x-transition:leave-start="opacity-100 scale-100"
                x-transition:leave-end="opacity-0 scale-95"
                class="wcc-floating-toast"
                style="border: 1px solid #bbf7d0 !important; box-shadow: 0 20px 25px -5px rgba(15, 23, 42, 0.12), 0 8px 10px -6px rgba(22, 163, 74, 0.12) !important;"
                role="status"
            >
                <div class="wcc-floating-toast-icon" style="background: #f0fdf4 !important; color: #16a34a !important; border: 1px solid #bbf7d0 !important;">
                    <svg style="width: 1.05rem; height: 1.05rem;" viewBox="0 0 20 20" fill="currentColor">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.857-9.809a.75.75 0 00-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 10-1.06 1.061l2.5 2.5a.75.75 0 001.137-.089l4-5.5z" clip-rule="evenodd" />
                    </svg>
                </div>
                <div class="wcc-floating-toast-body">
                    <p style="margin: 0 !important; font-size: 0.84rem !important; font-weight: 700 !important; color: #0f172a !important; letter-spacing: -0.01em;">Student Identities Updated</p>
                    <p style="margin: 0.2rem 0 0 !important; font-size: 0.77rem !important; line-height: 1.45 !important; color: #475569 !important;">{{ session('status') }}</p>
                </div>
                <button type="button" @click="close()" aria-label="Dismiss notification" class="wcc-floating-toast-close">&times;</button>
                <div class="wcc-floating-toast-bar" style="background: #22c55e !important;"></div>
            </div>
        @endif

        <section class="directory-panel clinical-form-panel">
            <div class="panel-heading">
                <div>
                    <strong>Choose a CSV, TXT, or XLSX file</strong>
                    <small>Maximum 5 MB and 500 student rows. Processing stays in this application.</small>
                </div>
            </div>

            <form class="clinical-form" wire:submit="preview" style="display: flex; flex-direction: column; gap: 1.25rem; margin-top: 0.75rem;">
                <div style="border: 1.5px dashed #cbd5e1; border-radius: 0.85rem; background: #f8fafc; padding: 1.35rem 1.25rem; display: flex; flex-direction: column; gap: 0.65rem;">
                    <label style="display: flex; flex-direction: column; gap: 0.65rem; font-weight: 700; color: #0f172a; font-size: 0.88rem; margin: 0;">
                        <span>Student file</span>
                        <input
                            type="file"
                            wire:model="upload"
                            accept=".csv,.txt,.xlsx"
                            required
                            class="wcc-import-file-input"
                            style="display: block; width: 100%; font-size: 0.85rem; color: #334155; background: #ffffff; border: 1.5px solid #cbd5e1; border-radius: 0.65rem; padding: 0.55rem 0.75rem; cursor: pointer;"
                        >
                    </label>
                    <div wire:loading wire:target="upload" style="font-size: 0.8rem; font-weight: 600; color: #0284c7;">
                        Uploading file...
                    </div>
                    @error('upload')
                        <small class="clinical-error" style="display: block; margin-top: 0.25rem;">{{ $message }}</small>
                    @enderror
                </div>

                <div style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 0.75rem; padding: 0.95rem 1.1rem; display: flex; flex-direction: column; gap: 0.35rem;">
                    <p class="text-sm text-slate-600" style="margin: 0; line-height: 1.55;">
                        Required columns: <strong>Student ID, First Name, Last Name</strong>.
                    </p>
                    <p class="text-sm text-slate-600" style="margin: 0; line-height: 1.55;">
                        Optional columns: <strong>Middle Name, Date of Birth, Program, and Year Level</strong>. Format Student ID as text in Excel to preserve leading zeroes.
                    </p>
                </div>

                <div role="note" style="display: flex; align-items: flex-start; gap: 0.75rem; margin: 0; padding: 0.9rem 1.15rem; border-radius: 0.75rem; background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%); border: 1px solid #cbd5e1; border-left: 4px solid #0284c7; color: #334155;">
                    <svg style="width: 1.15rem; height: 1.15rem; flex-shrink: 0; margin-top: 0.12rem; color: #0284c7;" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a.75.75 0 000 1.5h.253a.25.25 0 01.244.304l-.459 2.066A1.75 1.75 0 0010.747 15H11a.75.75 0 000-1.5h-.253a.25.25 0 01-.244-.304l.459-2.066A1.75 1.75 0 009.253 9H9z" clip-rule="evenodd" />
                    </svg>
                    <p style="margin: 0; font-size: 0.84rem; line-height: 1.55;">
                        <strong style="color: #0f172a; font-weight: 700;">Direct Directory Sync:</strong> Confirmed rows are added straight to the official student identity directory, while existing records and duplicate student IDs are skipped automatically.
                    </p>
                </div>

                <div class="clinical-form-actions" style="margin-top: 0.25rem; padding-top: 0.5rem; display: flex; align-items: center; gap: 0.75rem;">
                    <button class="primary-button" type="submit" wire:loading.attr="disabled" wire:target="upload,preview" style="padding: 0.7rem 1.35rem; font-weight: 700;" wire:loading.attr=\"disabled\" wire:target=\"upload,preview\">
                        <span wire:loading.remove wire:target="preview">Preview import</span>
                        <span wire:loading wire:target="preview">Reading file...</span>
                    </button>
                </div>
            </form>
        </section>
        @if ($previewRows !== [])
            <section
                id="import-preview-section"
                class="directory-panel"
                x-data="{
                    tableWidth: 1740,
                    isAnimating: false,
                    syncFromTop() {
                        if (this.isAnimating) return;
                        if (this.$refs.bottomScroll && this.$refs.topScroll) {
                            this.$refs.bottomScroll.scrollLeft = this.$refs.topScroll.scrollLeft;
                        }
                    },
                    syncFromBottom() {
                        if (this.isAnimating) return;
                        if (this.$refs.topScroll && this.$refs.bottomScroll) {
                            this.$refs.topScroll.scrollLeft = this.$refs.bottomScroll.scrollLeft;
                        }
                    },
                    scrollTable(delta) {
                        const bottom = this.$refs.bottomScroll;
                        const top = this.$refs.topScroll;
                        if (!bottom) return;

                        const start = bottom.scrollLeft;
                        const maxScroll = Math.max(0, bottom.scrollWidth - bottom.clientWidth);
                        const target = Math.min(maxScroll, Math.max(0, start + delta));
                        const distance = target - start;
                        if (Math.abs(distance) < 1) return;

                        this.isAnimating = true;
                        const duration = 360;
                        const startTime = performance.now();

                        const step = (now) => {
                            const elapsed = Math.min((now - startTime) / duration, 1);
                            const ease = 1 - Math.pow(1 - elapsed, 3);
                            const nextPos = start + distance * ease;
                            bottom.scrollLeft = nextPos;
                            if (top) top.scrollLeft = nextPos;

                            if (elapsed < 1) {
                                requestAnimationFrame(step);
                            } else {
                                this.isAnimating = false;
                            }
                        };

                        requestAnimationFrame(step);
                    },
                    init() {
                        this.$nextTick(() => {
                            this.$el.scrollIntoView({ behavior: 'smooth', block: 'start' });
                            if (this.$refs.tableEl) {
                                this.tableWidth = this.$refs.tableEl.scrollWidth || 1380;
                            }
                        });
                    }
                }"
            >
                @php
                    $readyCount = collect($previewRows)->where('import_status', 'ready')->count();
                    $skippedCount = collect($previewRows)->where('import_status', 'skipped')->count();
                    $mismatchCount = collect($previewRows)->where('import_status', 'campus_mismatch')->count();
                @endphp
                <div class="panel-heading flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <strong>Import preview</strong>
                        <small>Correct rows below before confirmation. Year level is optional. Existing IDs and repeated rows are never overwritten.</small>
                        <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.65rem; margin-top: 0.65rem;">
                            <span style="font-size: 0.72rem; font-weight: 700; color: #64748b; text-transform: uppercase; letter-spacing: 0.03em;">Legend:</span>
                            <span style="display: inline-flex; align-items: center; gap: 0.35rem; border-radius: 9999px; background-color: #d1fae5; color: #065f46; border: 1px solid #a7f3d0; padding: 0.15rem 0.65rem; font-size: 0.74rem; font-weight: 700;">
                                <span style="width: 0.45rem; height: 0.45rem; border-radius: 9999px; background-color: #10b981;"></span>
                                Ready ({{ $readyCount }})
                            </span>
                            <span style="display: inline-flex; align-items: center; gap: 0.35rem; border-radius: 9999px; background-color: #fef3c7; color: #92400e; border: 1px solid #fde68a; padding: 0.15rem 0.65rem; font-size: 0.74rem; font-weight: 700;">
                                <span style="width: 0.45rem; height: 0.45rem; border-radius: 9999px; background-color: #f59e0b;"></span>
                                Skipped — Duplicate / Invalid ({{ $skippedCount }})
                            </span>
                            <span style="display: inline-flex; align-items: center; gap: 0.35rem; border-radius: 9999px; background-color: #fee2e2; color: #b91c1c; border: 1px solid #fecaca; padding: 0.15rem 0.65rem; font-size: 0.74rem; font-weight: 700;">
                                <span style="width: 0.45rem; height: 0.45rem; border-radius: 9999px; background-color: #ef4444;"></span>
                                Different campus ({{ $mismatchCount }})
                            </span>
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        <button type="button" x-on:click="scrollTable(-650)" class="small-outline-button" title="Scroll table left">
                            &larr; Scroll Left
                        </button>
                        <button type="button" x-on:click="scrollTable(650)" class="small-outline-button" title="Scroll table right">
                            Scroll Right &rarr;
                        </button>
                        <span class="record-count">{{ count($previewRows) }} rows</span>
                    </div>
                </div>

                @error('previewRows')
                    <div
                        wire:key="error-toast-{{ md5((string) $message) }}"
                        x-data="{ key: $el.getAttribute('wire:key'), show: !(window.__wccDismissed && window.__wccDismissed[$el.getAttribute('wire:key')]), close() { this.show = false; window.__wccDismissed = window.__wccDismissed || {}; window.__wccDismissed[this.key] = true; }, init() { if (this.show) setTimeout(() => this.close(), 5000); } }"
                        x-show="show"
                        x-transition:enter="transition ease-out duration-200"
                        x-transition:enter-start="opacity-0 translate-y-2 scale-95"
                        x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                        x-transition:leave="transition ease-in duration-150"
                        x-transition:leave-start="opacity-100 scale-100"
                        x-transition:leave-end="opacity-0 scale-95"
                        class="wcc-floating-toast"
                        style="border: 1px solid #fecaca !important; box-shadow: 0 20px 25px -5px rgba(15, 23, 42, 0.12), 0 8px 10px -6px rgba(220, 38, 38, 0.12) !important;"
                        role="alert"
                    >
                        <div class="wcc-floating-toast-icon" style="background: #fef2f2 !important; color: #dc2626 !important; border: 1px solid #fecaca !important;">
                            <svg style="width: 1.05rem; height: 1.05rem;" viewBox="0 0 20 20" fill="currentColor">
                                <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-8-5a.75.75 0 01.75.75v4.5a.75.75 0 01-1.5 0v-4.5A.75.75 0 0110 5zm0 10a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd" />
                            </svg>
                        </div>
                        <div class="wcc-floating-toast-body">
                            <p style="margin: 0 !important; font-size: 0.84rem !important; font-weight: 700 !important; color: #0f172a !important; letter-spacing: -0.01em;">Import Notice</p>
                            <p style="margin: 0.2rem 0 0 !important; font-size: 0.77rem !important; line-height: 1.45 !important; color: #475569 !important;">{{ $message }}</p>
                        </div>
                        <button type="button" @click="close()" aria-label="Dismiss notification" class="wcc-floating-toast-close">&times;</button>
                        <div class="wcc-floating-toast-bar" style="background: #ef4444 !important;"></div>
                    </div>
                @enderror

                {{-- Synchronized Top Horizontal Scrollbar --}}
                <div
                    x-ref="topScroll"
                    x-on:scroll="syncFromTop()"
                    class="mx-4 mt-3 overflow-x-auto rounded-lg border border-slate-200 bg-slate-100"
                    style="height: 16px;"
                    aria-label="Top horizontal scrollbar for import preview table"
                >
                    <div :style="`width: ${tableWidth}px; height: 1px;`"></div>
                </div>
                
                    <div x-ref="bottomScroll" x-on:scroll="syncFromBottom()" class="table-scroll" role="region" aria-label="Scrollable student identity import preview table" tabindex="0">
                    <table x-ref="tableEl" class="health-table wcc-import-preview-table" style="min-width: 1830px;">
                        <thead>
                            <tr>
                                <th style="width: 60px;">Row</th>
                                <th style="width: 150px;">Student ID *</th>
                                <th style="width: 155px;">First Name *</th>
                                <th style="width: 135px;">Middle Name</th>
                                <th style="width: 155px;">Last Name *</th>
                                <th style="width: 155px;">Birth Date</th>
                                <th style="width: 500px; min-width: 500px;">Program</th>
                                <th style="width: 170px;">Year Level (Optional)</th>
                                <th style="width: 220px;">Status / Review</th>
                                <th style="width: 90px; text-align: center;">Remove</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($previewRows as $index => $row)
                                <tr wire:key="student-import-row-{{ $index }}" style="{{ ($row['import_status'] ?? '') === 'campus_mismatch' ? 'background-color: #fef2f2;' : (($row['errors'] ?? []) !== [] ? 'background-color: rgba(255, 251, 235, 0.6);' : 'background-color: #f0fdf4;') }}">
                                    <td data-label="Row" class="font-semibold text-slate-600">
                                        #{{ $row['row_number'] ?? $index + 2 }}
                                    </td>
                                    <td data-label="Student ID">
                                        <input
                                            aria-label="Student ID, row {{ $index + 2 }}"
                                            type="text"
                                            maxlength="50"
                                            wire:model.live.debounce.300ms="previewRows.{{ $index }}.school_id"
                                            class="w-full rounded-lg border-slate-300 text-sm"
                                        >
                                    </td>
                                    <td data-label="First name">
                                        <input
                                            aria-label="First name, row {{ $index + 2 }}"
                                            type="text"
                                            maxlength="100"
                                            wire:model="previewRows.{{ $index }}.first_name"
                                            class="w-full rounded-lg border-slate-300 text-sm"
                                        >
                                    </td>
                                    <td data-label="Middle name">
                                        <input
                                            aria-label="Middle name, row {{ $index + 2 }}"
                                            type="text"
                                            maxlength="100"
                                            wire:model="previewRows.{{ $index }}.middle_name"
                                            class="w-full rounded-lg border-slate-300 text-sm"
                                        >
                                    </td>
                                    <td data-label="Last name">
                                        <input
                                            aria-label="Last name, row {{ $index + 2 }}"
                                            type="text"
                                            maxlength="100"
                                            wire:model="previewRows.{{ $index }}.last_name"
                                            class="w-full rounded-lg border-slate-300 text-sm"
                                        >
                                    </td>
                                    <td data-label="Birth date">
                                        <input
                                            aria-label="Birth date, row {{ $index + 2 }}"
                                            type="date"
                                            wire:model="previewRows.{{ $index }}.date_of_birth"
                                            class="w-full rounded-lg border-slate-300 text-sm"
                                        >
                                    </td>
                                    <td data-label="Program">
                                        <input
                                            aria-label="Program, row {{ $index + 2 }}"
                                            type="text"
                                            maxlength="150"
                                            wire:model.live.debounce.300ms="previewRows.{{ $index }}.program"
                                            class="w-full rounded-lg border-slate-300 text-sm"
                                        >
                                    </td>
                                    <td data-label="Year level">
                                        <select
                                            aria-label="Year level, row {{ $index + 2 }}"
                                            wire:model="previewRows.{{ $index }}.year_level"
                                            class="w-full rounded-lg border-slate-300 text-sm"
                                        >
                                            <option value="">None / Optional</option>
                                            @foreach ($yearLevels as $yearLevel)
                                                <option value="{{ $yearLevel }}">{{ $yearLevel }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td data-label="Review">
                                        @if (($row['import_status'] ?? '') === 'campus_mismatch')
                                            <span style="display: inline-flex; align-items: center; border-radius: 9999px; background-color: #fee2e2; color: #b91c1c; border: 1px solid #fecaca; padding: 0.15rem 0.65rem; font-size: 0.75rem; font-weight: 700;">Different campus</span>
                                            @foreach ($row['errors'] as $error)
                                                <small style="display: block; margin-top: 0.25rem; color: #dc2626; font-size: 0.74rem; font-weight: 600; line-height: 1.35;">{{ $error }}</small>
                                            @endforeach
                                        @elseif (($row['errors'] ?? []) !== [])
                                            <span class="inline-flex items-center rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-semibold text-amber-800">Skipped</span>
                                            @foreach ($row['errors'] as $error)
                                                <small class="clinical-error mt-1 block">{{ $error }}</small>
                                            @endforeach
                                        @else
                                            <span class="inline-flex items-center rounded-full rounded-full" style="display:inline-flex;align-items:center;border-radius:9999px;background-color:#bbf7d0;color:#14532d;border:1px solid #86efac;padding:0.18rem 0.7rem;font-size:0.75rem;font-weight:700;">Ready</span>
                                        @endif
                                    </td>
                                    <td data-label="Remove" style="text-align: center; vertical-align: middle;">
                                        <button
                                            type="button"
                                            wire:click="removeRow({{ $index }})"
                                            title="Remove row #{{ $row['row_number'] ?? $index + 2 }}"
                                            aria-label="Remove row {{ $index + 2 }}"
                                            style="display: inline-flex; align-items: center; justify-content: center; width: 2rem; height: 2rem; border-radius: 9999px; border: 1.5px solid #fecaca; background: #fef2f2; color: #dc2626; font-size: 0.95rem; font-weight: 700; cursor: pointer; transition: all 0.15s ease;"
                                            onmouseover="this.style.background='#fee2e2'; this.style.borderColor='#f87171';"
                                            onmouseout="this.style.background='#fef2f2'; this.style.borderColor='#fecaca';"
                                        >&times;</button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="clinical-form-actions" style="padding: 1rem 1.25rem; margin-top: 0.5rem; background: #f8fafc; border-top: 1px solid #e2e8f0; border-radius: 0 0 0.85rem 0.85rem; display: flex; align-items: center; justify-content: space-between; gap: 0.75rem;">
                    <button
                        class="primary-button"
                        type="button"
                        wire:click="saveImport"
                        
                        wire:loading.attr="disabled"
                    >Confirm import</button>
                    <button class="small-outline-button destructive-action" type="button" wire:click="discardPreview">Discard preview</button>
                </div>
            </section>
        @endif
    </main>

<style>
  .student-identity-import-workspace .wcc-import-file-input::file-selector-button {
    margin-right: 0.85rem;
    padding: 0.48rem 0.95rem;
    border-radius: 0.5rem;
    border: 1.5px solid #cbd5e1;
    background: #f1f5f9;
    color: #0f172a;
    font-weight: 700;
    font-size: 0.8rem;
    cursor: pointer;
    transition: background 0.15s ease, border-color 0.15s ease;
  }
  .student-identity-import-workspace .wcc-import-file-input::file-selector-button:hover {
    background: #e2e8f0;
    border-color: #94a3b8;
  }
  .student-identity-import-workspace .main-content {
    padding-bottom: 6rem !important;
  }

  .wcc-import-preview-table thead th {
    position: sticky !important;
    top: 0 !important;
    z-index: 10 !important;
    background: #f8fafc !important;
    font-size: 0.75rem !important;
    text-transform: uppercase !important;
    letter-spacing: 0.03em !important;
    color: #475569 !important;
    padding: 0.7rem 0.65rem !important;
    border-bottom: 1.5px solid #e2e8f0 !important;
  }
  .wcc-import-preview-table tbody td {
    padding: 0.5rem 0.65rem !important;
    vertical-align: middle !important;
  }
  .wcc-import-preview-table tbody tr:hover {
    background: #f8fafc !important;
  }
  .wcc-import-preview-table input,
  .wcc-import-preview-table select {
    height: 2.3rem !important;
    padding: 0.35rem 0.65rem !important;
    font-size: 0.8rem !important;
    border: 1.5px solid #cbd5e1 !important;
    border-radius: 0.55rem !important;
    background: #ffffff !important;
    color: #0f172a !important;
  }
  .wcc-import-preview-table input:focus,
  .wcc-import-preview-table select:focus {
    outline: none !important;
    border-color: #0284c7 !important;
    box-shadow: 0 0 0 2px rgba(2, 132, 199, 0.15) !important;
  }
</style>

<style>
  @keyframes wccToastDrain {
    from { transform: scaleX(1); }
    to { transform: scaleX(0); }
  }
  .wcc-floating-toast[style*="display: none"] { display: none !important; }
  .wcc-floating-toast {
    position: fixed !important;
    top: 5.5rem !important;
    right: 1.5rem !important;
    z-index: 9999 !important;
    width: min(380px, calc(100vw - 2rem)) !important;
    background: rgba(255, 255, 255, 0.97) !important;
    backdrop-filter: blur(12px) !important;
    -webkit-backdrop-filter: blur(12px) !important;
    border-radius: 1rem !important;
    padding: 0.95rem 1rem !important;
    display: flex;
    flex-direction: row !important;
    flex-wrap: nowrap !important;
    align-items: flex-start !important;
    justify-content: space-between !important;
    gap: 0.75rem !important;
    overflow: hidden !important;
    box-sizing: border-box !important;
  }
  .wcc-floating-toast-icon {
    width: 2rem !important;
    height: 2rem !important;
    min-width: 2rem !important;
    border-radius: 9999px !important;
    display: flex;
    align-items: center !important;
    justify-content: center !important;
    flex-shrink: 0 !important;
  }
  .wcc-floating-toast-body {
    flex: 1 1 auto !important;
    min-width: 0 !important;
    display: block !important;
    text-align: left !important;
    padding-top: 0.05rem !important;
  }
  .wcc-floating-toast-close {
    width: 1.55rem !important;
    height: 1.55rem !important;
    min-width: 1.55rem !important;
    padding: 0 !important;
    margin: 0 !important;
    border-radius: 9999px !important;
    background: #f8fafc !important;
    border: 1px solid #e2e8f0 !important;
    color: #64748b !important;
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
    font-size: 0.85rem !important;
    font-weight: 700 !important;
    line-height: 1 !important;
    cursor: pointer !important;
    flex-shrink: 0 !important;
  }
  .wcc-floating-toast-close:hover {
    background: #f1f5f9 !important;
    color: #0f172a !important;
  }
  .wcc-floating-toast-bar {
    position: absolute !important;
    left: 0 !important;
    right: 0 !important;
    bottom: 0 !important;
    height: 3.5px !important;
    transform-origin: left center !important;
    animation: wccToastDrain 5s linear forwards !important;
  }
</style>
</div>
