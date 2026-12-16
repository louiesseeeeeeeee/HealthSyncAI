@auth
    @if (auth()->user()->hasWorkspaceAccess() && (auth()->user()->isClinicStaff() || auth()->user()->isAdmin()))
        <script>
            (function () {
                if (window.__healthsyncClickTrackerLoaded) return;
                window.__healthsyncClickTrackerLoaded = true;

                let lastEventKey = '';
                let lastEventTime = 0;

                function sendTrackEvent(actionType, label) {
                    if (!label) return;
                    label = label.replace(/\s+/g, ' ').trim();
                    if (label.length > 80) {
                        label = label.substring(0, 77) + '...';
                    }

                    const now = Date.now();
                    const eventKey = actionType + ':' + label + ':' + window.location.pathname;
                    if (eventKey === lastEventKey && (now - lastEventTime) < 300) return;
                    lastEventKey = eventKey;
                    lastEventTime = now;

                    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}';

                    const params = new URLSearchParams();
                    params.append('_token', csrfToken);
                    params.append('action_type', actionType);
                    params.append('element_label', label);
                    params.append('page_url', window.location.pathname);

                    if (navigator.sendBeacon) {
                        const sent = navigator.sendBeacon("{{ route('workspace.track-click') }}", params);
                        if (sent) return;
                    }

                    fetch("{{ route('workspace.track-click') }}", {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken
                        },
                        body: params.toString()
                    }).catch(() => {});
                }

                // Capture EVERY click anywhere on the page for Staff & Admin
                document.addEventListener('click', function (e) {
                    if (e.target.closest('[data-no-track]')) return;

                    // Find the nearest meaningful clickable element, or fall back to the exact clicked element
                    const interactive = e.target.closest('button, a, summary, select, input, label, [role="button"], [role="tab"], [wire\\:click], tr, article');
                    const target = interactive || e.target;

                    const isSidebar = target.closest('aside, nav, .sidebar, [class*="sidebar"], [class*="navigation"]') !== null;
                    const actionType = isSidebar ? 'sidebar' : 'button';

                    let label = target.getAttribute?.('data-track-label')
                        || target.getAttribute?.('aria-label')
                        || target.getAttribute?.('title')
                        || (target.tagName === 'SELECT' ? target.options[target.selectedIndex]?.text : null)
                        || target.value
                        || target.innerText;

                    if (!label || !label.trim()) {
                        if (target.tagName === 'A') {
                            label = 'Link: ' + (target.getAttribute('href') || window.location.pathname);
                        } else if (target.tagName === 'INPUT') {
                            label = 'Input (' + (target.getAttribute('placeholder') || target.name || target.type || 'field') + ')';
                        } else {
                            label = 'Clicked ' + target.tagName.toLowerCase();
                        }
                    }

                    sendTrackEvent(actionType, label);
                }, true);
            })();
        </script>
    @endif
@endauth



<script>
    (function () {
        if (window.__healthsyncAutoScrollInit) return;
        window.__healthsyncAutoScrollInit = true;

        let pendingAutoScrollSelector = null;
        let pendingAutoScrollExpiry = 0;

        function scrollToTargetContainer(el) {
            if (!el) return;
            el.scrollIntoView({ behavior: "smooth", block: "center" });
            el.classList.add("ring-2", "ring-blue-500", "ring-offset-2", "transition-all");
            setTimeout(() => el.classList.remove("ring-2", "ring-blue-500", "ring-offset-2"), 1600);

            const firstInput = el.querySelector("input:not([type=\"hidden\"]):not([disabled]), select:not([disabled]), textarea:not([disabled])");
            if (firstInput) {
                setTimeout(() => firstInput.focus({ preventScroll: true }), 350);
            }
        }

        function findAndScroll(selector) {
            const candidate = document.querySelector(selector);
            if (!candidate) return false;
            const container = candidate.closest("section, .directory-panel, .rounded-2xl") || candidate;
            scrollToTargetContainer(container);
            return true;
        }

        document.addEventListener("click", function (e) {
            const btn = e.target.closest("button, a");
            if (!btn || btn.closest("form")) return;

            const explicitSelector = btn.getAttribute("data-scroll-target");
            const wireClick = btn.getAttribute("wire:click") || "";
            const label = (btn.innerText || "").trim();

            if (explicitSelector || wireClick.includes("openForm") || /^(\+\s*)?add\b/i.test(label)) {
                const selector = explicitSelector || "#add-provider-container, #add-stock-container, #add-form-container, [data-add-container], .clinical-form, section.bg-blue-50\\/50, main section form";
                pendingAutoScrollSelector = selector;
                pendingAutoScrollExpiry = Date.now() + 2500;

                // Try immediately (if already in DOM) and again after Livewire renders
                setTimeout(() => {
                    if (findAndScroll(selector)) {
                        pendingAutoScrollSelector = null;
                    }
                }, 150);
            }
        }, true);

        document.addEventListener("livewire:init", () => {
            if (window.Livewire && typeof Livewire.hook === "function") {
                Livewire.hook("morph.updated", () => {
                    if (pendingAutoScrollSelector && Date.now() < pendingAutoScrollExpiry) {
                        if (findAndScroll(pendingAutoScrollSelector)) {
                            pendingAutoScrollSelector = null;
                        }
                    }
                });
            }
        });
    })();
</script>