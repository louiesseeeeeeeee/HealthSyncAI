<div class="mt-5 space-y-4">
    <p class="text-sm leading-6 text-slate-600">
        For your privacy, verify access using a one-time code sent to the email address on file. The link alone does not reveal appointment or patient details.
    </p>

    @if (! $codeSent)
        <button
            type="button"
            wire:click="sendCode"
            wire:loading.attr="disabled"
            class="min-h-11 rounded-xl bg-[#192f52] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#29456c] disabled:opacity-60"
        >Send verification code</button>
    @else
        <form wire:submit="verifyCode" class="space-y-3">
            <label class="block text-sm font-medium text-slate-700">
                Six-digit verification code
                <input
                    type="text"
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    wire:model="verificationCode"
                    maxlength="6"
                    required
                    class="mt-2 block min-h-11 w-full rounded-xl border-slate-300 text-sm"
                >
            </label>
            <div class="flex flex-wrap gap-3">
                <button
                    type="submit"
                    wire:loading.attr="disabled"
                    class="min-h-11 rounded-xl bg-[#192f52] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#29456c] disabled:opacity-60"
                >Verify identity</button>
                <button
                    type="button"
                    wire:click="sendCode"
                    wire:loading.attr="disabled"
                    class="min-h-11 rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50"
                >Send a new code</button>
            </div>
        </form>
    @endif

    @error('verificationCode')
        <p class="text-sm text-rose-700" role="alert">{{ $message }}</p>
    @enderror
</div>
