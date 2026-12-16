@php($guideStorageKey = 'healthsync_guide_open_' . (auth()->id() ?? 'guest'))
<div
    x-data="{
        storageKey: @js($guideStorageKey),
        open: (() => {
            try {
                const saved = localStorage.getItem(@js($guideStorageKey));
                return saved === null ? true : saved === 'true';
            } catch (e) {
                return true;
            }
        })(),
        toggleGuide() {
            this.open = !this.open;
            try {
                localStorage.setItem(this.storageKey, this.open ? 'true' : 'false');
            } catch (e) {}
        }
    }"
    style="margin-top: 1.5rem; margin-bottom: 1.5rem; background: linear-gradient(135deg, #f8fafc 0%, #eff6ff 55%, #dbeafe 100%); border: 1.5px solid #93c5fd; border-left: 5px solid #192f52; border-radius: 1rem; padding: 1rem 1.25rem; box-shadow: 0 8px 22px rgba(25, 47, 82, 0.08), inset 0 1px 0 rgba(255, 255, 255, 0.9); transition: all 0.2s ease;"
>
    <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.75rem;">
        <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.65rem;">
            <span style="display: inline-flex; align-items: center; gap: 0.35rem; background-color: #192f52; color: #ffffff; border: 1.5px solid #3b82f6; padding: 0.24rem 0.72rem; border-radius: 9999px; font-size: 0.68rem; font-weight: 900; letter-spacing: 0.06em; text-transform: uppercase; box-shadow: 0 2px 6px rgba(25, 47, 82, 0.16);">
                <svg viewBox="0 0 24 24" fill="currentColor" style="width: 0.75rem; height: 0.75rem; color: #fde047;" aria-hidden="true">
                    <path d="M12 2L14.4 9.6L22 12L14.4 14.4L12 22L9.6 14.4L2 12L9.6 9.6L12 2Z" />
                </svg>
                <span>HEALTHSYNCAI GUIDE</span>
            </span>
            <h2 style="margin: 0; font-size: 0.96rem; font-weight: 800; color: #192f52; letter-spacing: -0.01em;">
                {{ $title ?? 'Workspace Guide' }}
            </h2>
        </div>

        <button
            type="button"
            @click="toggleGuide()"
            style="background: rgba(255, 255, 255, 0.9); border: 1px solid #93c5fd; color: #1d4ed8; padding: 0.28rem 0.75rem; border-radius: 9999px; font-size: 0.73rem; font-weight: 700; cursor: pointer; white-space: nowrap;"
            onmouseover="this.style.backgroundColor='#ffffff';"
            onmouseout="this.style.backgroundColor='rgba(255, 255, 255, 0.9)';"
        >
            <span x-text="open ? 'Hide overview' : 'Show overview'">Hide overview</span>
        </button>
    </div>

    <div x-show="open" style="margin-top: 0.65rem;">
        @if (! empty($summary))
            <p style="margin: 0; font-size: 0.84rem; line-height: 1.55; color: #1e293b; font-weight: 500;">
                {{ $summary }}
            </p>
        @endif

        @if (! empty($details))
            <div style="margin-top: 0.6rem; display: inline-flex; align-items: center; gap: 0.45rem; background: rgba(255, 255, 255, 0.88); border: 1px solid #bfdbfe; border-radius: 0.6rem; padding: 0.35rem 0.75rem;">
                <span style="width: 7px; height: 7px; border-radius: 9999px; background-color: #2563eb; display: inline-block; flex-shrink: 0;"></span>
                <p style="margin: 0; font-size: 0.76rem; font-weight: 700; color: #1e40af;">
                    {{ $details }}
                </p>
            </div>
        @endif
    </div>
</div>
