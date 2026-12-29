@auth
@if (auth()->user()->hasWorkspaceAccess() && (auth()->user()->isClinicStaff() || auth()->user()->isAdmin() || auth()->user()->isSuperAdmin() || auth()->user()->isPhysician() || auth()->user()->role === 'dentist'))
@php
    $isAdminTheme = auth()->user()->isAdmin() || auth()->user()->isSuperAdmin();
@endphp
<style>
    @keyframes wccDirectoryHighlight {
        0% { box-shadow: 0 0 0 0 rgba(234, 179, 8, 0.7); border-color: #eab308; background-color: #fefce8; }
        50% { box-shadow: 0 0 0 8px rgba(234, 179, 8, 0.25); border-color: #eab308; }
        100% { box-shadow: 0 0 0 0 rgba(234, 179, 8, 0); }
    }
    .wcc-notif-highlight { animation: wccDirectoryHighlight 3.2s ease-out forwards !important; }
    .wcc-notif-item { width: 100%; text-align: left; background: #ffffff; border: 0; border-bottom: 1px solid #f1f5f9; padding: 0.75rem 0.95rem; display: flex; align-items: flex-start; gap: 0.65rem; cursor: pointer; }
    .wcc-notif-item:hover { background: #f8fafc; }
    @keyframes wccDirectoryHighlight {
        0% { box-shadow: 0 0 0 0 rgba(234, 179, 8, 0.7); border-color: #eab308; background-color: #fefce8; }
        50% { box-shadow: 0 0 0 8px rgba(234, 179, 8, 0.25); border-color: #eab308; }
        100% { box-shadow: 0 0 0 0 rgba(234, 179, 8, 0); }
    }
    .wcc-notif-highlight { animation: wccDirectoryHighlight 3.2s ease-out forwards !important; }
    .wcc-notif-item { width: 100%; text-align: left; background: #ffffff; border: 0; border-bottom: 1px solid #f1f5f9; padding: 0.75rem 0.95rem; display: flex; align-items: flex-start; gap: 0.65rem; cursor: pointer; }
    .wcc-notif-item:hover { background: #f8fafc; }
    @keyframes wccBellRing {
        0%, 100% { transform: rotate(0deg); }
        15% { transform: rotate(16deg); }
        30% { transform: rotate(-14deg); }
        45% { transform: rotate(11deg); }
        60% { transform: rotate(-9deg); }
        75% { transform: rotate(5deg); }
    }
    .wcc-bell-ringing {
        animation: wccBellRing 1.1s ease-in-out infinite;
        transform-origin: top center;
    }
    @keyframes wccPulseGold {
        0%, 100% { box-shadow: 0 10px 24px rgba(234, 179, 8, 0.35), 0 0 0 0 rgba(250, 204, 21, 0.55); }
        50% { box-shadow: 0 14px 30px rgba(234, 179, 8, 0.48), 0 0 0 8px rgba(250, 204, 21, 0); }
    }
    @keyframes wccPulseBell {
        0%, 100% { box-shadow: 0 10px 24px rgba(220, 38, 38, 0.28), 0 0 0 0 rgba(234, 179, 8, 0.6); }
        50% { box-shadow: 0 14px 28px rgba(220, 38, 38, 0.38), 0 0 0 8px rgba(234, 179, 8, 0); }
    }
    .wcc-floating-dock, .wcc-floating-dock > div { pointer-events: none !important; }
    .wcc-bell-btn, .wcc-assistant-pill, .wcc-floating-dock [x-show="bellOpen"], .wcc-floating-dock [x-show="open"] { pointer-events: auto !important; }
    .wcc-bell-btn {
        position: relative;
        width: 3.15rem;
        height: 3.15rem;
        border-radius: 9999px;
        background: linear-gradient(145deg, #ffffff 0%, #f8fafc 100%);
        border: 2px solid #94a3b8;
        color: #192f52;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        box-shadow: 0 10px 25px rgba(15, 23, 42, 0.24);
        transition: transform 0.18s ease, box-shadow 0.18s ease;
    }
    .wcc-bell-btn:hover {
        transform: translateY(-2px) scale(1.04);
        box-shadow: 0 14px 30px rgba(15, 23, 42, 0.3);
    }
    .wcc-bell-btn.has-unread {
        background: linear-gradient(145deg, #fefce8 0%, #fef08a 100%);
        border: 2.5px solid #eab308;
        animation: wccPulseBell 2s infinite;
    }
    @keyframes wccAssistantFloat {
        0%, 100% {
            transform: translateY(0);
            box-shadow: 0 12px 28px rgba(15, 23, 42, 0.18), 0 0 0 0 rgba(234, 179, 8, 0.55);
        }
        50% {
            transform: translateY(-3px);
            box-shadow: 0 18px 36px rgba(202, 138, 4, 0.35), 0 0 0 8px rgba(234, 179, 8, 0);
        }
    }
    .wcc-assistant-pill {
        border-radius: 9999px;
        padding: 0.85rem 1.45rem;
        font-size: 0.88rem;
        font-weight: 800;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 0.6rem;
        letter-spacing: 0.015em;
        background: linear-gradient(135deg, #ffffff 0%, #fefce8 60%, #fef9c3 100%);
        backdrop-filter: blur(12px);
        -webkit-backdrop-filter: blur(12px);
        color: #b45309;
        border: 2.5px solid #eab308;
        animation: wccAssistantFloat 2.6s ease-in-out infinite;
        transition: transform 0.18s ease, box-shadow 0.18s ease, background 0.18s ease;
    }
    .wcc-assistant-pill:hover {
        transform: translateY(-3px) scale(1.04);
        background: linear-gradient(135deg, #ffffff 0%, #fef08a 100%);
        box-shadow: 0 18px 38px rgba(202, 138, 4, 0.45), 0 0 0 4px rgba(234, 179, 8, 0.25);
    }
    .wcc-assistant-pill.is-open {
        background: linear-gradient(135deg, #1e3a6e 0%, #192f52 100%); box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.14);
        color: #ffffff;
        border: 2px solid #eab308;
        animation: none;
        box-shadow: 0 12px 28px rgba(15, 23, 42, 0.32);
    }
    .wcc-timelog-dock {
        background: linear-gradient(135deg, #1e3a66 0%, #132645 100%);
        color: #ffffff;
        border: 2px solid #38bdf8;
        border-radius: 1.15rem;
        padding: 0.78rem 1.2rem;
        box-shadow: 0 14px 32px rgba(15, 23, 42, 0.3), 0 0 0 3px rgba(56, 189, 248, 0.16);
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 0.75rem;
        text-align: left;
        transition: transform 0.18s ease, box-shadow 0.18s ease;
    }
    .wcc-timelog-dock:hover {
        transform: translateY(-2px) scale(1.02);
        box-shadow: 0 18px 36px rgba(15, 23, 42, 0.36), 0 0 0 4px rgba(56, 189, 248, 0.25);
    }
    @keyframes wccDotBounce {
        0%, 80%, 100% { transform: scale(0.65); opacity: 0.45; }
        40% { transform: scale(1); opacity: 1; }
    }
    .wcc-typing-dot {
        display: inline-block;
        width: 6px;
        height: 6px;
        border-radius: 9999px;
        background: #eab308;
        animation: wccDotBounce 1.2s infinite ease-in-out both;
    }
    .wcc-typing-dot:nth-child(1) { animation-delay: -0.24s; }
    .wcc-typing-dot:nth-child(2) { animation-delay: -0.12s; }
    @keyframes wccAssistantFloatBlue {
        0%, 100% {
            transform: translateY(0);
            box-shadow: 0 12px 28px rgba(2, 132, 199, 0.2), 0 0 0 0 rgba(56, 189, 248, 0.55);
        }
        50% {
            transform: translateY(-3px);
            box-shadow: 0 18px 36px rgba(2, 132, 199, 0.34), 0 0 0 8px rgba(56, 189, 248, 0);
        }
    }
    .wcc-assistant-pill.theme-blue {
        background: linear-gradient(135deg, #ffffff 0%, #f0f9ff 60%, #e0f2fe 100%);
        color: #0369a1;
        border: 2.5px solid #38bdf8;
        animation: wccAssistantFloatBlue 2.6s ease-in-out infinite;
    }
    .wcc-assistant-pill.theme-blue:hover {
        background: linear-gradient(135deg, #ffffff 0%, #bae6fd 100%);
        box-shadow: 0 18px 38px rgba(2, 132, 199, 0.32), 0 0 0 4px rgba(56, 189, 248, 0.25);
    }
    .wcc-assistant-pill.theme-blue.is-open {
        background: linear-gradient(135deg, #0369a1 0%, #192f52 100%);
        color: #ffffff;
        border: 2px solid #38bdf8;
    }
    .theme-blue-card .wcc-typing-dot {
        background: #0284c7;
    }
  [x-ref="chatFeed"] button[type="button"] {
    margin-bottom: 0.55rem !important;
    padding: 0.6rem 0.95rem !important;
    display: inline-flex !important;
  }
  [x-ref="chatFeed"] button[type="button"]:last-of-type {
    margin-bottom: 0 !important;
  }
</style>

<script>
    window.wccAssistantComponent = function (config) {
        return {
            open: false,
            bellOpen: false,
            logOpen: false,
            input: '',
            loading: false,
            unreadCount: 0,
            notifications: [],
            storageKey: 'wcc_assistant_history_' + (config.userName || 'user'),
            starterPrompts() {
                if (config.isSuperAdmin) {
                    return [
                        "Show active clinic staff today",
                        "Check doctor & dentist schedules",
                        "Where is supply inventory?",
                        "Check pending account approvals"
                    ];
                }
                if (config.isPhysician) {
                    return [
                        "Show my assigned consultations today",
                        "Check my duty schedule",
                        "How do I search a student health record?",
                        "What is my weekly catered summary?"
                    ];
                }
                if (config.isAdmin) {
                    return [
                        "Check doctor & dentist schedules",
                        "Show staff activity & audit logs",
                        "How do I search student identities?",
                        "Show clinic utilization summary"
                    ];
                }
                return [
                    "Emergency patient time-in",
                    "Check doctor & dentist schedules",
                    "Where is patient triage queue?",
                    "How do I search a student record?"
                ];
            },
            initialGreeting() {
                let msg = 'Hello ' + (config.userName || 'there') + ', how can I help with today\'s clinic operations? Check doctor & dentist schedules, ask where any workspace section is located, or search a student by name or Student ID.';
                if (config.isPhysician) {
                    msg = 'Hello ' + (config.userName || 'Doctor') + ', how can I assist with your consultations today? Ask about your assigned student queue, your duty schedule, or look up a student\'s health examination record.';
                } else if (config.isAdmin) {
                    msg = 'Hello ' + (config.userName || 'Admin') + ', how can I assist with campus oversight today? Check provider schedules, review staff activity logs, or search student identities.';
                }
                return {
                    id: 'greeting-' + Date.now(),
                    role: 'assistant',
                    text: msg,
                    patient_links: []
                };
            },
            initHistory() {
                try {
                    const nav = performance.getEntriesByType("navigation")[0];
                    if (nav && nav.type === "reload") {
                        sessionStorage.removeItem(this.storageKey);
                        this.messages = [this.initialGreeting()];
                        return;
                    }
                    const saved = sessionStorage.getItem(this.storageKey);
                    if (saved) {
                        const parsed = JSON.parse(saved);
                        if (Array.isArray(parsed) && parsed.length > 0) {
                            this.messages = parsed;
                        }
                    }
                } catch (e) {}
            },
            saveHistory() {
                try {
                    sessionStorage.setItem(this.storageKey, JSON.stringify(this.messages.slice(-20)));
                } catch (e) {}
            },
            resetConversation() {
                try { sessionStorage.removeItem(this.storageKey); } catch (e) {}
                this.messages = [this.initialGreeting()];
                this.input = '';
                this.loading = false;
            },
            messages: [
                {
                    id: 'greeting-init',
                    role: 'assistant',
                    text: (config.isPhysician ? 'Hello ' + (config.userName || 'Doctor') + ', how can I assist with your consultations today? Ask about your assigned student queue, your duty schedule, or look up a student\'s health examination record.' : 'Hello ' + (config.userName || 'there') + ', how can I help with today\'s clinic operations? Check doctor & dentist schedules, ask where any workspace section is located, or search a student by name or Student ID.'),
                    patient_links: []
                }
            ],
            formatMsg(txt) {
                const div = document.createElement('div');
                div.textContent = txt || '';
                let html = div.innerHTML;
                html = html.replace(/\[([^\]]+)\]\((\/[^)]+)\)/g, '<a href="$2?ai_focus=main-section" style="color:#1d4ed8;font-weight:700;text-decoration:underline;">$1 &rarr;</a>');
                html = html.replace(/\*\*(.+?)\*\*/g, '<strong style="font-weight:700;color:#0f172a;">$1</strong>');
                return html.replace(/\n/g, '<br>');
            },
            scrollBottom() {
                this.$nextTick(() => {
                    const el = this.$refs.chatFeed;
                    if (el) el.scrollTop = el.scrollHeight;
                });
            },
        getLocalReadIds() {
            try {
                return JSON.parse(localStorage.getItem('wcc_read_notifs_' + (config.username || 'staff')) || '[]');
            } catch (e) { return []; }
        },
        saveLocalReadId(id) {
            try {
                const list = this.getLocalReadIds();
                if (!list.includes(String(id))) {
                    list.push(String(id));
                    localStorage.setItem('wcc_read_notifs_' + (config.username || 'staff'), JSON.stringify(list.slice(-100)));
                }
            } catch (e) {}
        },
                showExpiredOrHandledCard(title, message) {
            const existing = document.getElementById('wcc-dynamic-notif-toast');
            if (existing) existing.remove();

            const isAdmin = {{ $isAdminTheme ? 'true' : 'false' }};
            const headerBg = isAdmin ? 'linear-gradient(135deg, #fefce8 0%, #fef3c7 100%)' : 'linear-gradient(135deg, #f8fafc 0%, #eff6ff 100%)';
            const dotColor = isAdmin ? '#d97706' : '#2563eb';
            const borderAccent = isAdmin ? '#eab308' : '#2563eb';
            const badgeBg = isAdmin ? '#fef3c7' : '#dbeafe';
            const badgeColor = isAdmin ? '#92400e' : '#1d4ed8';

            const toast = document.createElement('div');
            toast.id = 'wcc-dynamic-notif-toast';
            toast.style.cssText = 'position: fixed; right: 1.5rem; bottom: 5.75rem; z-index: 2147483647; width: 355px; max-width: calc(100vw - 2rem); background: #ffffff; border: 1.5px solid #e2e8f0; border-radius: 1rem; box-shadow: 0 20px 45px -12px rgba(15, 23, 42, 0.28), 0 4px 12px rgba(15, 23, 42, 0.08); overflow: hidden; font-family: Inter, system-ui, -apple-system, sans-serif;';
            toast.innerHTML = `
                <div style="padding: 0.65rem 0.95rem; background: ${headerBg}; border-bottom: 1px solid #e2e8f0; display: flex; align-items: center; justify-content: space-between; gap: 0.5rem;">
                    <div style="display: flex; align-items: center; gap: 0.45rem;">
                        <span style="width: 8px; height: 8px; border-radius: 9999px; background: ${dotColor};"></span>
                        <span style="font-size: 0.78rem; font-weight: 800; color: #0f172a;">Notifications</span>
                    </div>
                    <button type="button" onclick="this.closest('#wcc-dynamic-notif-toast').remove()" style="background: transparent; border: none; color: #64748b; font-size: 0.95rem; font-weight: 800; cursor: pointer; line-height: 1;">&times;</button>
                </div>
                <div style="padding: 0.65rem; background: #f8fafc;">
                    <div style="padding: 0.75rem 0.85rem; border-radius: 0.75rem; background: #ffffff; border: 1px solid #e2e8f0; border-left: 3.5px solid ${borderAccent}; box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);">
                        <div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 0.5rem;">
                            <p style="margin: 0; font-size: 0.79rem; font-weight: 700; color: #0f172a; line-height: 1.3;" id="wcc-dyn-title"></p>
                            <span style="font-size: 0.64rem; font-weight: 700; padding: 0.1rem 0.45rem; border-radius: 9999px; background: ${badgeBg}; color: ${badgeColor}; flex-shrink: 0;">Unavailable</span>
                        </div>
                        <p style="margin: 0.3rem 0 0; font-size: 0.74rem; color: #475569; line-height: 1.45;" id="wcc-dyn-msg"></p>
                        <div style="margin-top: 0.45rem; display: flex; align-items: center; justify-content: space-between;">
                            <span style="font-size: 0.67rem; font-weight: 600; color: #94a3b8;">Just now</span>
                            <button type="button" onclick="this.closest('#wcc-dynamic-notif-toast').remove()" style="background: transparent; border: none; padding: 0; font-size: 0.68rem; font-weight: 700; color: ${dotColor}; cursor: pointer;">Dismiss</button>
                        </div>
                    </div>
                </div>
            `;
            document.body.appendChild(toast);
            toast.querySelector('#wcc-dyn-title').textContent = title || 'Notification No Longer Available';
            toast.querySelector('#wcc-dyn-msg').textContent = message || 'This notification has expired or was already catered/rejected.';
            clearTimeout(window.__wccNotifToastTimer);
            window.__wccNotifToastTimer = setTimeout(() => { toast.remove(); }, 7000);
        },
        async handleNotificationClick(n) {
            if (!n) return;
            const notifId = String(n.id || '');
            let targetUrl = String(n.url || '');
            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || config.csrf || '';

            this.saveLocalReadId(notifId);
            this.notifications = this.notifications.map(item => String(item.id) === notifId ? { ...item, is_read: true } : item);
            this.unreadCount = this.notifications.filter(i => !i.is_read).length;

            fetch(config.notifSeenUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                body: JSON.stringify({ id: notifId })
            }).catch(() => {});

            try {
                const verifyUrl = '/workspace/notifications/verify-target?id=' + encodeURIComponent(notifId) + '&url=' + encodeURIComponent(targetUrl);
                const res = await fetch(verifyUrl, {
                    method: 'GET',
                    headers: { 'Accept': 'application/json' },
                    credentials: 'same-origin'
                });
                if (res.ok) {
                    const check = await res.json();
                    if (check && check.available === false) {
                        this.bellOpen = false;
                        this.showExpiredOrHandledCard(
                            check.title || 'Notification No Longer Available',
                            check.message || 'This notification has expired or was already catered/rejected.'
                        );
                        return;
                    }
                    if (check && check.redirect_url) {
                        targetUrl = check.redirect_url;
                    }
                }
            } catch (e) {}

            this.bellOpen = false;
            if (targetUrl && targetUrl !== '#') {
                window.location.assign(targetUrl);
            }
        },
        async fetchNotifications() {
            try {
                const res = await fetch(config.notifFeedUrl, { headers: { 'Accept': 'application/json' } });
                if (!res.ok) return;
                const data = await res.json();
                const localRead = this.getLocalReadIds();
                const items = (data.notifications || []).map(item => ({
                    ...item,
                    is_read: Boolean(item.is_read) || localRead.includes(String(item.id))
                }));
                this.notifications = items;
                this.unreadCount = items.filter(i => !i.is_read).length;
            } catch (e) {}
        },
            async markNotificationsSeen() {
                if (this.unreadCount <= 0) return;
                try {
                    await fetch(config.notifSeenUrl, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': config.csrf, 'Accept': 'application/json' }
                    });
                    this.unreadCount = 0;
                } catch (e) {}
            },
            async send(preset) {
                const text = (preset !== undefined ? preset : this.input).trim();
                if (!text || this.loading) return;
                this.messages.push({ id: 'u-' + Date.now(), role: 'user', text: text, patient_links: [] });
                if (preset === undefined) this.input = '';
                this.loading = true;
                this.saveHistory();
                this.scrollBottom();

                try {
                    const res = await fetch(config.aiUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': config.csrf,
                            'Accept': 'application/json'
                        },
                        body: JSON.stringify({
                            message: text,
                            history: this.messages.slice(-8).map(m => ({ role: m.role, text: m.text }))
                        })
                    });
                    const data = await res.json();
                    this.messages.push({
                        id: 'a-' + Date.now(),
                        role: 'assistant',
                        text: data.reply || (config.isSuperAdmin
                            ? 'I am here to help! Feel free to ask about active users, accounts & approvals, security logs, or clinic oversight.'
                            : (config.isPhysician ? 'I am here to help! Ask about your weekly catered summary, assigned consultations, Admin-set duty schedule, or student health records.' : 'I am here to help! Ask about today\'s clinic operations, doctor & dentist schedules, student records, or supply readiness.')),
                        patient_links: Array.isArray(data.patient_links) ? data.patient_links : []
                    });
                } catch (e) {
                    this.messages.push({
                        id: 'err-' + Date.now(),
                        role: 'assistant',
                        text: 'Unable to reach the assistant right now. Please try again in a moment.',
                        patient_links: []
                    });
                } finally {
                    this.loading = false;
                    this.saveHistory();
                    this.scrollBottom();
                }
            }
        };
    };
</script>

<div
    x-data="window.wccAssistantComponent({
        userName: @js(auth()->user()?->name ?? 'User'),
        isSuperAdmin: @js(auth()->user()?->isSuperAdmin() ?? false),
        isAdmin: @js(auth()->user()?->isAdmin() ?? false),
        isPhysician: @js((auth()->user()?->isPhysician() || auth()->user()?->isDentist()) ?? false),
        csrf: @js(csrf_token()),
        aiUrl: @js(route('workspace.ai-assistant')),
        notifFeedUrl: @js(route('workspace.notifications.feed')),
        notifSeenUrl: @js(route('workspace.notifications.mark-seen'))
    })"
    x-init="initHistory(); fetchNotifications();"
    @click.outside="open = false; bellOpen = false;"
    style="position: fixed; right: 1.5rem; bottom: 1.5rem; z-index: 9990; font-family: Inter, system-ui, -apple-system, sans-serif;"
>
    <div x-show="open" x-cloak class="{{ $isAdminTheme ? '' : 'theme-blue-card' }}" style="position: absolute; right: 0; bottom: 4.55rem; width: 405px; max-width: calc(100vw - 2rem); background: #ffffff; border: 1px solid #e2e8f0; border-radius: 1.35rem; {{ $isAdminTheme ? 'box-shadow: 0 22px 50px -12px rgba(25, 47, 82, 0.22), 0 0 0 1px rgba(234, 179, 8, 0.2);' : 'box-shadow: 0 22px 50px -12px rgba(2, 132, 199, 0.2), 0 0 0 1px rgba(56, 189, 248, 0.35);' }} overflow: hidden; z-index: 9999;">
        <div style="{{ $isAdminTheme ? 'background: linear-gradient(135deg, #ffffff 0%, #fefce8 65%, #f8fafc 100%); border-bottom: 1.5px solid #fde047;' : 'background: linear-gradient(135deg, #ffffff 0%, #f0f9ff 65%, #e0f2fe 100%); border-bottom: 1.5px solid #bae6fd;' }} color: #192f52; padding: 0.95rem 1.1rem; display: flex; align-items: center; justify-content: space-between;">
                <div style="display: flex; align-items: center; gap: 0.72rem;">
                    <button type="button" @click="resetConversation()" title="New conversation" style="width: 2.15rem; height: 2.15rem; border-radius: 0.75rem; {{ $isAdminTheme ? 'background: linear-gradient(135deg, #fef9c3 0%, #fef08a 100%); border: 1.5px solid #eab308; color: #9a4212; box-shadow: 0 2px 6px rgba(234, 179, 8, 0.2);' : 'background: linear-gradient(135deg, #e0f2fe 0%, #bae6fd 100%); border: 1.5px solid #38bdf8; color: #0369a1; box-shadow: 0 2px 6px rgba(2, 132, 199, 0.2);' }} font-size: 0.95rem; font-weight: 800; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0;">✦</button>
                    <div>
                        <p style="margin: 0; font-size: 0.88rem; font-weight: 800; color: #192f52; letter-spacing: -0.01em;">WCC Clinic Assistant</p>
                        <p style="margin: 0.15rem 0 0 0; font-size: 0.7rem; font-weight: 600; color: #475569; display: flex; align-items: center; gap: 0.35rem;"><span style="display: inline-block; width: 6px; height: 6px; border-radius: 9999px; background: #16a34a; box-shadow: 0 0 0 2px #dcfce7;"></span> {{ (auth()->user()?->isPhysician() || auth()->user()?->isDentist()) ? 'Clinical Care · Consultations · Records' : ($isAdminTheme ? 'Administration · Schedules · Oversight' : 'Clinic Triage · Schedules · Records') }}</p>
                    </div>
                </div>
                <button type="button" @click="open = false; resetConversation();" title="Close & reset" style="background: #f1f5f9; border: 1px solid #e2e8f0; color: #475569; width: 1.85rem; height: 1.85rem; border-radius: 0.65rem; font-size: 0.8rem; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0;" onmouseover="this.style.background='#fee2e2'; this.style.borderColor='#fca5a5'; this.style.color='#dc2626';" onmouseout="this.style.background='#f1f5f9'; this.style.borderColor='#e2e8f0'; this.style.color='#475569';">✕</button>
            </div>

            <div x-ref="chatFeed" style="height: 325px; overflow-y: auto; padding: 1rem; background: linear-gradient(180deg, #f8fafc 0%, #ffffff 100%); display: flex; flex-direction: column; gap: 0.75rem;">
            <template x-for="m in messages" :key="m.id">
                <div :style="m.role === 'user' ? 'align-self: flex-end; max-width: 82%;' : 'align-self: flex-start; max-width: 90%;'">
                    <div :style="m.role === 'user'
                        ? '{{ $isAdminTheme ? 'background: linear-gradient(135deg, #fef9c3 0%, #fef08a 100%); color: #713f12; border: 1px solid #fde047;' : 'background: linear-gradient(135deg, #e0f2fe 0%, #bae6fd 100%); color: #0c4a6e; border: 1px solid #7dd3fc;' }} padding: 0.85rem 1.1rem; border-radius: 1.15rem 1.15rem 0.3rem 1.15rem; font-size: 0.81rem; font-weight: 500; line-height: 1.5; box-shadow: 0 3px 10px rgba(234, 179, 8, 0.14);'
                        : 'background: linear-gradient(180deg, #ffffff 0%, #fefdf9 100%); color: #1e293b; border: 1px solid #e2e8f0; {{ $isAdminTheme ? 'border-left: 3px solid #eab308;' : 'border-left: 3px solid #0284c7;' }} padding: 0.95rem 1.15rem; border-radius: 1.15rem 1.15rem 1.15rem 0.3rem; font-size: 0.81rem; line-height: 1.58; box-shadow: 0 4px 14px rgba(25, 47, 82, 0.05);'">
                        <div x-show="m.role === 'assistant'" style="margin: 0 0 0.55rem 0; display: flex; align-items: center; gap: 0.4rem;">
                            <span style="display: inline-flex; align-items: center; gap: 0.25rem; {{ $isAdminTheme ? 'background: #fefce8; border: 1px solid #fde047; color: #9a4212;' : 'background: #f0f9ff; border: 1px solid #bae6fd; color: #0369a1;' }} font-size: 0.61rem; font-weight: 800; letter-spacing: 0.06em; padding: 0.12rem 0.48rem; border-radius: 9999px;">
                                <span style="color: {{ $isAdminTheme ? '#eab308' : '#0284c7' }};">✦</span> HEALTHSYNCAI
                            </span>
                        </div>
                        <div x-html="formatMsg(m.text)" style="word-break: break-word;"></div>
                    </div>
                    <template x-if="m.patient_links && m.patient_links.length > 0">
                        <div style="margin-top: 0.45rem; display: flex; flex-direction: column; gap: 0.35rem;">
                            <template x-for="lnk in m.patient_links" :key="lnk.id">
                                <a :href="lnk.url" style="display: flex; align-items: center; justify-content: space-between; background: linear-gradient(135deg, #ffffff 0%, #fefce8 100%); border: 1px solid #fde047; border-radius: 0.75rem; padding: 0.52rem 0.82rem; font-size: 0.77rem; font-weight: 700; color: #192f52; text-decoration: none; box-shadow: 0 2px 6px rgba(234, 179, 8, 0.12); transition: transform 0.15s ease;" onmouseover="this.style.transform='translateX(3px)'" onmouseout="this.style.transform='translateX(0)'">
                                    <span x-text="lnk.name"></span>
                                    <span style="color: #b45309; font-weight: 800;">→</span>
                                </a>
                            </template>
                        </div>
                    </template>
                </div>
            </template>
            <div x-show="loading" style="align-self: flex-start; background: #ffffff; border: 1px solid #e2e8f0; {{ $isAdminTheme ? 'border-left: 3px solid #eab308;' : 'border-left: 3px solid #0284c7;' }} border-radius: 1.15rem 1.15rem 1.15rem 0.3rem; padding: 0.65rem 0.95rem; font-size: 0.77rem; font-weight: 600; color: #64748b; display: inline-flex; align-items: center; gap: 0.45rem; box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);">
                <span class="wcc-typing-dot"></span>
                <span class="wcc-typing-dot"></span>
                <span class="wcc-typing-dot"></span>
                <span style="margin-left: 0.15rem;">Checking clinic records...</span>
            </div>
            <div x-show="messages.length <= 1 && !loading" style="margin-top: 0.75rem; padding-top: 0.85rem; display: flex; flex-direction: column; align-items: flex-start; gap: 0.6rem;">
                <span style="font-size: 0.65rem; font-weight: 700; letter-spacing: 0.06em; text-transform: uppercase; color: #64748b; padding-left: 0.15rem; margin-bottom: 0.5rem; display: block;">Suggested questions</span>
                <template x-for="prompt in starterPrompts()" :key="prompt">
                    <button type="button" @click="send(prompt)"
                        :style="prompt.toLowerCase().includes('emergency')
                            ? 'background: linear-gradient(135deg, #fef2f2 0%, #fee2e2 100%); color: #b91c1c; border: 1.5px solid #fca5a5; border-radius: 0.75rem; padding: 0.65rem 1rem; font-size: 0.76rem; font-weight: 700; cursor: pointer; text-align: left; display: inline-flex; align-items: center; gap: 0.5rem; box-shadow: 0 3px 10px rgba(220, 38, 38, 0.14); transition: all 0.18s cubic-bezier(0.4, 0, 0.2, 1);'
                            : 'background: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%); color: #1e293b; border: 1px solid #e2e8f0; border-radius: 0.75rem; padding: 0.65rem 1rem; font-size: 0.76rem; font-weight: 600; cursor: pointer; text-align: left; display: inline-flex; align-items: center; gap: 0.5rem; box-shadow: 0 2px 6px rgba(15, 23, 42, 0.04); transition: all 0.18s cubic-bezier(0.4, 0, 0.2, 1);'"
                        onmouseover="this.style.transform='translateX(3px)';"
                        onmouseout="this.style.transform='translateX(0)';">
                        <span :style="prompt.toLowerCase().includes('emergency') ? 'color: #dc2626; font-size: 0.75rem; line-height: 1;' : 'color: {{ $isAdminTheme ? "#eab308" : "#0284c7" }}; font-size: 0.75rem; line-height: 1;'">✦</span>
                        <span x-text="prompt"></span>
                    </button>
                </template>
            </div>
        </div>

        <form @submit.prevent="send()" style="padding: 0.75rem 0.9rem; background: #ffffff; border-top: 1px solid #f1f5f9;">
            <div style="display: flex; align-items: center; gap: 0.4rem; background: #f8fafc; border: 1.5px solid #e2e8f0; border-radius: 9999px; padding: 0.25rem 0.3rem 0.25rem 0.95rem; transition: all 0.18s ease;" onfocusin="this.style.borderColor='{{ $isAdminTheme ? '#eab308' : '#38bdf8' }}'; this.style.background='#ffffff'; this.style.boxShadow='0 0 0 3px {{ $isAdminTheme ? 'rgba(234, 179, 8, 0.18)' : 'rgba(56, 189, 248, 0.22)' }}';" onfocusout="this.style.borderColor='#e2e8f0'; this.style.background='#f8fafc'; this.style.boxShadow='none';">
                <input type="text" x-model="input" placeholder="Ask about schedules, triage, or students..." style="flex: 1; min-width: 0; border: none !important; background: transparent !important; font-size: 0.8rem; color: #192f52; outline: none !important; box-shadow: none !important; --tw-ring-shadow: 0 0 #0000 !important; padding: 0.38rem 0;">
                <button type="submit" :disabled="loading" style="flex-shrink: 0; {{ $isAdminTheme ? 'background: linear-gradient(135deg, #fef08a 0%, #facc15 100%); color: #854d0e; border: 1px solid #eab308;' : 'background: linear-gradient(135deg, #bae6fd 0%, #38bdf8 100%); color: #0c4a6e; border: 1px solid #0284c7;' }} border-radius: 9999px; padding: 0.45rem 1rem; font-size: 0.77rem; font-weight: 800; cursor: pointer; display: inline-flex; align-items: center; gap: 0.32rem; box-shadow: 0 2px 6px rgba(234, 179, 8, 0.24);">
                    <span>Send</span>
                    <svg style="width: 12px; height: 12px;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="2" x2="11" y2="13"></line><polygon points="22 2 15 22 11 13 2 9 22 2"></polygon></svg>
                </button>
            </div>
        </form>
    </div>

    <div style="display: flex; flex-direction: column; align-items: flex-end; gap: 0.75rem;">
        <div style="position: relative; margin-bottom: 1.35rem;">
            <button type="button" @click="bellOpen = !bellOpen; if (bellOpen) { open = false; }" style="width: 3.35rem; height: 3.35rem; border-radius: 9999px; background: #ffffff; border: 2px solid #eab308; box-shadow: 0 0 0 4px rgba(254, 240, 138, 0.7), 0 8px 20px rgba(234, 179, 8, 0.28); color: #0f172a; cursor: pointer; display: inline-flex; align-items: center; justify-content: center;">
                <svg :class="unreadCount > 0 ? 'wcc-bell-ringing' : ''" style="width: 1.45rem; height: 1.45rem;" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                </svg>
                <span x-show="unreadCount > 0" x-text="unreadCount" class="wcc-notif-badge-pulse" style="position: absolute; top: -4px; right: -4px; min-width: 1.15rem; height: 1.15rem; border-radius: 9999px; background: #dc2626; color: #ffffff; font-size: 0.65rem; font-weight: 800; display: inline-flex; align-items: center; justify-content: center; padding: 0 4px;"></span>
            </button>
            <div x-show="bellOpen" x-cloak @mousedown.stop @click.stop style="position: absolute; right: 0; bottom: 4.15rem; z-index: 10050; pointer-events: auto; width: 355px; max-width: calc(100vw - 2rem); background: #ffffff; border: 1.5px solid #e2e8f0; border-radius: 1rem; box-shadow: 0 20px 45px -12px rgba(15, 23, 42, 0.22), 0 4px 12px rgba(15, 23, 42, 0.06); overflow: hidden;">
                <div style="padding: 0.75rem 1rem; background: {{ $isAdminTheme ? 'linear-gradient(135deg, #fefce8 0%, #fef3c7 100%)' : 'linear-gradient(135deg, #f8fafc 0%, #eff6ff 100%)' }}; border-bottom: 1px solid #e2e8f0; display: flex; align-items: center; justify-content: space-between; gap: 0.5rem;">
                    <div style="display: flex; align-items: center; gap: 0.45rem;">
                        <span style="width: 8px; height: 8px; border-radius: 9999px; background: {{ $isAdminTheme ? '#d97706' : '#2563eb' }};"></span>
                        <span style="font-size: 0.8rem; font-weight: 800; color: #0f172a; letter-spacing: -0.01em;">Notifications</span>
                    </div>
                    <span x-show="unreadCount > 0" x-text="unreadCount + ' new'" style="font-size: 0.68rem; font-weight: 700; padding: 0.15rem 0.55rem; border-radius: 9999px; background: {{ $isAdminTheme ? '#fef3c7' : '#dbeafe' }}; color: {{ $isAdminTheme ? '#92400e' : '#1d4ed8' }}; border: 1px solid {{ $isAdminTheme ? '#fcd34d' : '#bfdbfe' }};"></span>
                </div>
                <div style="max-height: 310px; overflow-y: auto; padding: 0.5rem; display: flex; flex-direction: column; gap: 0.4rem; background: #f8fafc;">
                    <template x-if="notifications.length === 0">
                        <div style="padding: 1.5rem 1rem; text-align: center; color: #64748b; font-size: 0.78rem;">
                            <p style="margin: 0; font-weight: 600; color: #334155;">All caught up!</p>
                            <p style="margin: 0.2rem 0 0; font-size: 0.72rem;">No unread notifications right now.</p>
                        </div>
                    </template>
                    <template x-for="n in notifications" :key="n.id">
                        <a
                            class="wcc-notif-item-link"
                            :href="n.url || '#'"
                            @click.prevent="handleNotificationClick(n)"
                            :style="n.is_read
                                ? 'display: block; padding: 0.7rem 0.8rem; border-radius: 0.75rem; background: #f8fafc; border: 1px solid #e2e8f0; border-left: 3.5px solid #cbd5e1; text-decoration: none; transition: all 0.15s ease; opacity: 0.78;'
                                : 'display: block; padding: 0.7rem 0.8rem; border-radius: 0.75rem; background: #ffffff; border: 1px solid #cbd5e1; border-left: 3.5px solid {{ $isAdminTheme ? '#eab308' : '#2563eb' }}; text-decoration: none; transition: all 0.15s ease; box-shadow: 0 2px 6px rgba(15, 23, 42, 0.06);'"
                            onmouseover="this.style.transform='translateY(-1px)'; this.style.opacity='1';"
                            onmouseout="this.style.transform='none';">
                            <div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 0.5rem;">
                                <p style="margin: 0; font-size: 0.78rem; font-weight: 700; color: #0f172a; line-height: 1.3;" x-text="n.title"></p>
                                <span x-show="!n.is_read" style="width: 7px; height: 7px; border-radius: 9999px; background: #2563eb; flex-shrink: 0; margin-top: 0.28rem;"></span>
                            </div>
                            <p style="margin: 0.25rem 0 0; font-size: 0.73rem; color: #475569; line-height: 1.4;" x-text="n.message"></p>
                            <div style="margin-top: 0.35rem; display: flex; align-items: center; justify-content: space-between;">
                                <span style="font-size: 0.67rem; font-weight: 600; color: #94a3b8;" x-text="n.created_at"></span>
                                <span :style="n.is_read ? 'font-size: 0.68rem; font-weight: 600; color: #94a3b8;' : 'font-size: 0.68rem; font-weight: 700; color: {{ $isAdminTheme ? "#b45309" : "#2563eb" }};'" x-text="n.is_read ? 'Viewed' : 'View →'"></span>
                            </div>
                        </a>
                    </template>
                </div>
            </div>
        </div>

        <button type="button" @click="if (open) { open = false; resetConversation(); } else { open = true; bellOpen = false; $nextTick(() => scrollBottom()); }" class="wcc-assistant-pill {{ $isAdminTheme ? '' : 'theme-blue' }}" :class="{ 'is-open': open }">
            <span style="display: inline-flex; align-items: center; justify-content: center; width: 20px; height: 20px; border-radius: 4px; {{ $isAdminTheme ? 'background-color: #fef08a; border: 1px solid #eab308; color: #b45309;' : 'background-color: #e0f2fe; border: 1px solid #38bdf8; color: #0369a1;' }} flex-shrink: 0;">
                <svg style="width: 13px; height: 13px;" viewBox="0 0 24 24" fill="currentColor">
                    <path d="M12 2L14.2 9.8L22 12L14.2 14.2L12 22L9.8 14.2L2 12L9.8 9.8L12 2Z" />
                </svg>
            </span>
            <span x-text="open ? 'Close Assistant' : 'Clinic Assistant'"></span>
        </button>
    </div>
</div>

@if (auth()->user()?->isClinicStaff())
<div id="wcc-counter-log-dock" style="position: fixed; left: 17.5rem; bottom: 1.5rem; z-index: 9990; font-family: Inter, system-ui, -apple-system, sans-serif; transition: left 0.25s cubic-bezier(0.4, 0, 0.2, 1);">
    <button
        type="button"
        onclick="window.wccJumpToCounterLog()"
        class="wcc-timelog-dock"
        title="Jump to Student Time In & Time Out Log"
    >
        <span style="display: inline-flex; align-items: center; justify-content: center; width: 24px; height: 24px; border-radius: 0.55rem; background: rgba(56, 189, 248, 0.18); border: 1px solid #38bdf8; color: #7dd3fc; flex-shrink: 0;">
            <svg style="width: 13px; height: 13px;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
        </span>
        <span style="display: flex; flex-direction: column; line-height: 1.15;">
            <span style="font-size: 0.62rem; font-weight: 700; letter-spacing: 0.05em; text-transform: uppercase; color: #7dd3fc;">Counter Log</span>
            <span style="font-size: 0.8rem; font-weight: 800; color: #ffffff;">Student Time-In</span>
        </span>
    </button>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const p = new URLSearchParams(window.location.search);
    if (p.get('wcc_highlight') === '1') {
        p.delete('wcc_highlight');
        history.replaceState({}, '', location.pathname + (p.toString() ? '?' + p.toString() : ''));
        setTimeout(() => {
            const el = document.querySelector('.directory-panel:last-of-type, table.health-table, .directory-panel, main section');
            if (el) { el.scrollIntoView({ behavior: 'smooth', block: 'center' }); el.classList.add('wcc-notif-highlight'); }
        }, 250);
    }
});
</script>
@endif

<script>
    window.wccHighlightCounterLog = function () {
        const sec = document.getElementById("clinic-counter-log-section");
        if (!sec) return false;
        sec.scrollIntoView({ behavior: "smooth", block: "center" });
        sec.style.transition = "box-shadow 0.35s ease, border-color 0.35s ease, background-color 0.35s ease";
        sec.style.borderColor = "#0284c7";
        sec.style.boxShadow = "0 0 0 4px rgba(56, 189, 248, 0.45), 0 18px 38px rgba(2, 132, 199, 0.22)";
        sec.style.backgroundColor = "#f0f9ff";
        setTimeout(() => {
            document.getElementById("visitor_student_query")?.focus();
        }, 380);
        setTimeout(() => {
            sec.style.boxShadow = "";
            sec.style.borderColor = "#cbd5e1";
            sec.style.backgroundColor = "#ffffff";
        }, 2600);
        return true;
    };

    window.wccJumpToCounterLog = function () {
        if (!window.wccHighlightCounterLog()) {
            window.location.href = "{{ route('dashboard') }}#clinic-counter-log-section";
        }
    };

    window.wccSyncCounterLogDock = function () {
        const dock = document.getElementById("wcc-counter-log-dock");
        if (!dock) return;
        const sidebar = document.querySelector("aside");
        if (sidebar && window.innerWidth >= 768) {
            const rect = sidebar.getBoundingClientRect();
            dock.style.left = Math.max(16, Math.round(rect.right + 18)) + "px";
        } else {
            dock.style.left = "1.25rem";
        }
    };

    document.addEventListener("DOMContentLoaded", function () {
        const scheduleDockSync = () => {
            window.wccSyncCounterLogDock();
            setTimeout(window.wccSyncCounterLogDock, 150);
            setTimeout(window.wccSyncCounterLogDock, 300);
        };
        scheduleDockSync();
        const sidebar = document.querySelector("aside");
        const wrapper = document.querySelector(".healthsync-dashboard");
        if (sidebar && typeof ResizeObserver !== "undefined") {
            new ResizeObserver(scheduleDockSync).observe(sidebar);
        }
        if (typeof MutationObserver !== "undefined") {
            const mo = new MutationObserver(scheduleDockSync);
            if (sidebar) mo.observe(sidebar, { attributes: true, attributeFilter: ["class", "style"] });
            if (wrapper) mo.observe(wrapper, { attributes: true, attributeFilter: ["class", "style"] });
        }
        sidebar?.addEventListener("transitionend", window.wccSyncCounterLogDock);
        document.addEventListener("click", (e) => {
            if (e.target.closest("button, [aria-label*='sidebar' i], [title*='sidebar' i]")) {
                scheduleDockSync();
            }
        });
        window.addEventListener("resize", window.wccSyncCounterLogDock);
        if (window.location.hash === "#clinic-counter-log-section") {
            setTimeout(() => window.wccHighlightCounterLog(), 250);
        }
    });
</script>

<script>
    (function () {
        function runAiFocusHighlight() {
            const params = new URLSearchParams(window.location.search);
            const focusId = params.get('ai_focus');
            if (!focusId) return;

            let attempts = 0;
            const tryFindAndHighlight = function () {
                attempts++;
                let target = document.getElementById(focusId);

                if (!target || focusId === 'main-section') {
                    target = document.querySelector(
                        'main section, main .rounded-3xl, main .rounded-2xl, main table, main .healthsync-card, .main-content section, section.rounded-3xl, section.rounded-2xl'
                    );
                }

                if (!target) {
                    if (attempts < 15) setTimeout(tryFindAndHighlight, 150);
                    return;
                }

                const card = (target.tagName === 'TR')
                    ? target
                    : (target.closest('section, article, .rounded-3xl, .rounded-2xl, .healthsync-card') || target);

                if (!card || card.dataset.aiHighlighted === '1') return;
                card.dataset.aiHighlighted = '1';

                card.style.scrollMarginTop = '5rem';
                card.scrollIntoView({ behavior: 'smooth', block: 'start' });

                const prevOutline = card.style.outline;
                const prevOutlineOffset = card.style.outlineOffset;
                const prevBoxShadow = card.style.boxShadow;
                const prevBg = card.style.backgroundColor;
                const prevTransition = card.style.transition;

                card.style.transition = 'background-color 0.35s ease, box-shadow 0.35s ease, outline 0.35s ease';
                card.style.outline = '3px solid #2563eb';
                card.style.outlineOffset = '4px';
                card.style.boxShadow = '0 0 0 10px rgba(37, 99, 235, 0.22), 0 20px 40px rgba(15, 23, 42, 0.16)';
                card.style.backgroundColor = '#eff6ff';

                setTimeout(function () {
                    card.style.backgroundColor = prevBg;
                    card.style.outline = prevOutline;
                    card.style.outlineOffset = prevOutlineOffset;
                    card.style.boxShadow = prevBoxShadow;
                    card.style.transition = prevTransition;
                    delete card.dataset.aiHighlighted;

                    if (window.history && window.history.replaceState) {
                        const cleanUrl = new URL(window.location.href);
                        cleanUrl.searchParams.delete('ai_focus');
                        window.history.replaceState({}, '', cleanUrl.toString());
                    }
                }, 5000);
            };

            setTimeout(tryFindAndHighlight, 120);
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', runAiFocusHighlight);
        } else {
            runAiFocusHighlight();
        }
        document.addEventListener('livewire:navigated', runAiFocusHighlight);
    })();
</script>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const p = new URLSearchParams(window.location.search);
    if (p.get('wcc_highlight') === '1') {
        p.delete('wcc_highlight');
        history.replaceState({}, '', location.pathname + (p.toString() ? '?' + p.toString() : ''));
        setTimeout(() => {
            const el = document.querySelector('.directory-panel:last-of-type, table.health-table, .directory-panel, main section');
            if (el) { el.scrollIntoView({ behavior: 'smooth', block: 'center' }); el.classList.add('wcc-notif-highlight'); }
        }, 250);
    }
});
</script>
@endif
@endauth
