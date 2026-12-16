<style>
.clinical-notice { display: none !important; }
</style>
<div
    x-data="{
        toasts: [],
        addToast(message, type = null, title = null) {
            const msg = String(message || '').trim();
            if (!msg) return;
            const lower = msg.toLowerCase();
            const isDanger = type === 'error' || type === 'danger' || lower.includes('no change') || lower.includes('not found') || lower.includes('failed') || lower.includes('invalid') || lower.includes('error') || lower.includes('rejected') || lower.includes('limit was reached') || lower.includes('cannot');
            const resolvedType = isDanger ? 'error' : 'success';
            const resolvedTitle = title || (isDanger ? (lower.includes('no change') ? 'No Changes Made' : 'Action Notice') : 'Success');
            const id = Date.now() + Math.random();
            if (this.toasts.some(t => t.message === msg)) return;
            this.toasts.push({ id, title: resolvedTitle, message: msg, type: resolvedType });
            setTimeout(() => { this.removeToast(id); }, 4800);
        },
        removeToast(id) {
            this.toasts = this.toasts.filter(t => t.id !== id);
        },
        scanInlineNotices() {
            document.querySelectorAll('.clinical-notice').forEach(el => {
                if (el.dataset.toasted === '1') return;
                const txt = (el.textContent || '').trim();
                if (txt) {
                    el.dataset.toasted = '1';
                    const isErr = el.classList.contains('error') || el.classList.contains('destructive');
                    this.addToast(txt, isErr ? 'error' : 'success');
                }
            });
        }
    }"
    x-init="
        @if (session('status'))
            addToast(@js((string) session('status')), 'success');
        @endif
        @if (session('error'))
            addToast(@js((string) session('error')), 'error');
        @endif
        scanInlineNotices();
        const obs = new MutationObserver(() => scanInlineNotices());
        obs.observe(document.body, { childList: true, subtree: true });
    "
    x-on:toast.window="addToast($event.detail?.message || $event.detail?.[0] || '', $event.detail?.type || null, $event.detail?.title || null)"
    style="position: fixed; top: 5.25rem; right: 1.5rem; z-index: 9999; display: flex; flex-direction: column; gap: 0.75rem; width: calc(100vw - 2rem); max-width: 24rem; pointer-events: none;"
>
    <template x-for="t in toasts" :key="t.id">
        <div
            x-transition:enter="transition ease-out duration-200 transform"
            x-transition:enter-start="opacity-0 translate-y-2"
            x-transition:enter-end="opacity-100 translate-y-0"
            x-transition:leave="transition ease-in duration-150 transform"
            x-transition:leave-start="opacity-100 translate-y-0"
            x-transition:leave-end="opacity-0 translate-y-2"
            :style="'pointer-events: auto; display: flex; align-items: flex-start; justify-content: space-between; gap: 0.75rem; padding: 0.95rem 1.05rem; border-radius: 1rem; background-color: #ffffff; box-shadow: 0 14px 30px rgba(15, 23, 42, 0.14); ' + (t.type === 'error' ? 'border: 1.5px solid #fda4af; border-left: 5px solid #e11d48;' : 'border: 1.5px solid #bbf7d0; border-left: 5px solid #16a34a;')"
            role="status"
        >
            <div style="display: flex; align-items: flex-start; gap: 0.75rem; min-width: 0; flex: 1;">
                <div
                    :style="'width: 1.85rem; height: 1.85rem; border-radius: 9999px; display: flex; align-items: center; justify-content: center; flex-shrink: 0; font-size: 0.85rem; font-weight: 800; ' + (t.type === 'error' ? 'background-color: #ffe4e6; color: #e11d48;' : 'background-color: #dcfce7; color: #16a34a;')"
                    x-text="t.type === 'error' ? '!' : '✓'"
                ></div>
                <div style="min-width: 0; flex: 1;">
                    <p
                        :style="'margin: 0; font-size: 0.82rem; font-weight: 800; line-height: 1.25; ' + (t.type === 'error' ? 'color: #9f1239;' : 'color: #0f172a;')"
                        x-text="t.title"
                    ></p>
                    <p style="margin: 0.22rem 0 0 0; font-size: 0.76rem; font-weight: 500; color: #475569; line-height: 1.4;" x-text="t.message"></p>
                </div>
            </div>
            <button
                type="button"
                x-on:click="removeToast(t.id)"
                aria-label="Dismiss notification"
                style="background: transparent; border: none; color: #94a3b8; font-size: 1rem; font-weight: 700; line-height: 1; cursor: pointer; padding: 0.15rem;"
            >×</button>
        </div>
    </template>
</div>
