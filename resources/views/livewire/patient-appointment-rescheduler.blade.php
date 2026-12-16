@if (! $verified)
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-8">
        <p class="text-xs font-semibold uppercase tracking-wide text-blue-700">Private appointment</p>
        <h2 class="mt-2 text-xl font-semibold text-slate-900">Verify to view appointment details</h2>
        <livewire:patient-identity-verification-challenge
            subject-type="{{ $checkInId === null ? 'appointment' : 'check_in' }}"
            :subject-id="$checkInId ?? $appointmentId"
        />
    </section>
@else
<section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-8">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <p class="text-xs font-semibold uppercase tracking-wide text-blue-700">Confirmed appointment</p>
            <h2 class="mt-2 break-words text-xl font-semibold text-slate-900">{{ $appointment->patient->full_name }}</h2>
            <p class="mt-2 text-sm text-slate-600">
                {{ \App\Support\ClinicTime::formatAppointment($appointment->scheduled_at, 'l, F j, Y · g:i A') }}
            </p>
            <p class="mt-1 text-xs text-slate-500">Appointment times are shown in Manila local time.</p>
        </div>
        @if ($appointment->status === 'scheduled' && ! $showForm)
            <button type="button" wire:click="openReschedule" class="min-h-11 rounded-xl bg-[#192f52] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#29456c]">
                Reschedule Appointment
            </button>
        @endif
    </div>

    @if (session()->has('status'))
        <div wire:key="status-{{ md5((string) session('status') . microtime(true)) }}" x-data="{ show: true }" x-init="setTimeout(() => show = false, 4000)" x-show="show" x-transition.opacity.duration.300ms><p class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900" role="status">{{ session('status') }}</p></div>
    @endif
    @error('appointment')
        <p class="mt-4 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-900" role="alert">{{ $message }}</p>
    @enderror
    @error('rescheduleTime')
        <p class="mt-4 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-900" role="alert">{{ $message }}</p>
    @enderror

    @if ($appointment->status !== 'scheduled')
        <p class="mt-4 text-sm text-slate-600">This appointment is {{ str($appointment->status)->replace('_', ' ') }} and cannot be rescheduled here.</p>
    @elseif ($showForm)
        <form wire:submit="reschedule" class="mt-6 space-y-4 rounded-xl border border-blue-100 bg-blue-50/50 p-4 sm:p-5">
            <div>
                <h3 class="font-semibold text-slate-900">Choose a replacement time</h3>
                <p class="mt-1 text-sm text-slate-600">Your current appointment stays confirmed unless the new slot is secured.</p>
            </div>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <label class="text-sm font-medium text-slate-700">
                    Date
                    <input
                        type="date"
                        wire:model.live="selectedDate"
                        min="{{ $minimumDate }}"
                        max="{{ $maximumDate }}"
                        required
                        class="mt-2 block min-h-11 w-full rounded-xl border-slate-300 text-sm"
                    >
                    @error('selectedDate') <span class="mt-1 block text-sm text-rose-600">{{ $message }}</span> @enderror
                </label>
                <label class="text-sm font-medium text-slate-700">
                    Available time
                    <select wire:model="selectedTime" required class="mt-2 block min-h-11 w-full rounded-xl border-slate-300 text-sm">
                        <option value="">Select an open time</option>
                        @foreach ($availableSlots as $slot)
                            <option value="{{ $slot['time'] }}">{{ $slot['label'] }} — {{ $slot['remaining'] }} available</option>
                        @endforeach
                    </select>
                    @error('selectedTime') <span class="mt-1 block text-sm text-rose-600">{{ $message }}</span> @enderror
                </label>
            </div>
            @if ($availableSlots === [])
                <p class="text-sm text-slate-600">No times are available on this date. Choose another weekday.</p>
            @endif
            <p class="text-xs leading-5 text-slate-500">Available times are weekdays, 8:00 AM–4:30 PM, with up to {{ $hourlyCapacity }} appointments per hour.</p>
            <div class="flex flex-wrap gap-3">
                <button type="submit" wire:loading.attr="disabled" class="min-h-11 rounded-xl bg-[#192f52] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#29456c] disabled:opacity-60">
                    Confirm reschedule
                </button>
                <button type="button" wire:click="closeReschedule" class="min-h-11 rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-white">
                    Keep current appointment
                </button>
            </div>
        </form>
    @endif
</section>
@endif
