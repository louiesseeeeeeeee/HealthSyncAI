<script>
function healthSyncGuidedIntake() {
    return {
        started: false,
        completed: false,
        loading: false,
        answer: '',
        answerError: '',
        summary: '',
        messages: [],
            showFieldPicker: false,
        campusMismatch: null,
        pendingSummaryData: null,
        pendingTransferCampus: null,
        @php
            $formatCampusHours = function (string $code): string {
                try {
                    $row = \App\Models\ClinicHoursSetting::forCampus(strtolower($code));
                    $wd = ($row->weekday_open ?? true)
                        ? 'Mon–Fri: ' . \Carbon\Carbon::parse((string) ($row->weekday_start ?? '08:00'))->format('g:i A') . ' - ' . \Carbon\Carbon::parse((string) ($row->weekday_end ?? '17:00'))->format('g:i A')
                        : 'Mon–Fri: Closed';
                    $sat = ($row->saturday_open ?? true)
                        ? 'Sat: ' . \Carbon\Carbon::parse((string) ($row->saturday_start ?? '08:00'))->format('g:i A') . ' - ' . \Carbon\Carbon::parse((string) ($row->saturday_end ?? '12:00'))->format('g:i A')
                        : 'Sat: Closed';
                    return "{$wd} | {$sat}";
                } catch (\Throwable) {
                    return 'Mon–Fri: 8:00 AM - 5:00 PM';
                }
            };
        @endphp
        campusHours: @js(['qc' => $formatCampusHours('QC'), 'antipolo' => $formatCampusHours('ANTIPOLO')]),
        _presenceSnapshot: {},
        _presenceBootstrapped: false,
        startLivePresenceWatcher() {
            const pollPresence = async () => {
                try {
                    const activeCamp = String(window.__healthsyncActiveCampus || document.querySelector('#patient-check-in-form input[name=campus]')?.value || '').trim().toLowerCase();
                    if (!activeCamp) return;
                    const res = await fetch('{{ route('patient-check-in.live-providers') }}', {
                        headers: { 'Accept': 'application/json' },
                        cache: 'no-store'
                    });
                    if (!res.ok) return;
                    const hrsHdr = res.headers.get('X-Campus-Hours');
                    if (hrsHdr) {
                        try {
                            const parsedHrs = JSON.parse(hrsHdr);
                            if (parsedHrs && parsedHrs.qc) this.campusHours.qc = parsedHrs.qc;
                            if (parsedHrs && parsedHrs.antipolo) this.campusHours.antipolo = parsedHrs.antipolo;
                        } catch (_) {}
                    }
                    const list = await res.json();
                    if (!Array.isArray(list)) return;

                    const currentMap = {};
                    for (const p of list) {
                        const pCamp = String(p.campus || '').trim().toLowerCase();
                        if (pCamp !== activeCamp) continue;
                        const key = `${activeCamp}:${p.id || p.name}`;
                        const isIn = Boolean(p.in_clinic);
                        currentMap[key] = isIn;

                        if (this._presenceBootstrapped && Object.prototype.hasOwnProperty.call(this._presenceSnapshot, key)) {
                            const wasIn = this._presenceSnapshot[key];
                            if (wasIn !== isIn && this.messages.length > 0) {
                                const campusLabel = activeCamp === 'antipolo' ? 'WCC Antipolo Campus' : 'WCC Quezon City (QC) Campus';
                                const roleText = String(p.role || '').toLowerCase().includes('dentist') ? 'Dentist' : 'Physician';
                                this.started = true;
                                if (isIn) {
                                    this.addMessage('assistant', `Live Clinic Update: ${p.name} (${roleText}) just arrived and is now inside the clinic at ${campusLabel}!`);
                                } else {
                                    this.addMessage('assistant', `Live Clinic Update: ${p.name} (${roleText}) just stepped out of the clinic (currently Out / on break) at ${campusLabel}.`);
                                }
                            }
                        }
                        this._presenceSnapshot[key] = isIn;
                    }
                    this._presenceBootstrapped = true;
                } catch (e) {}
            };
            pollPresence();
            setInterval(pollPresence, 2000);
        },
        init() {
            this.startLivePresenceWatcher();
            this.$watch('loading', () => { this.$nextTick(() => { if (this.$refs.chatFeed) this.$refs.chatFeed.scrollTop = this.$refs.chatFeed.scrollHeight; }); });
            this.$watch('messages', () => {
                this.$nextTick(() => {
                    if (this.$refs.chatFeed) {
                        this.$refs.chatFeed.scrollTop = this.$refs.chatFeed.scrollHeight;
                    }
                });
            });
        },
        formatMessage(text) {
            const escaped = String(text || '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;');
            return escaped
                .replace(/^\s*\*+\s+/gm, '• ')
                .replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
                .replace(/\*([^*\n]+)\*/g, '$1')
                .replace(/\*/g, '');
        },
        addMessage(speaker, text) {
            this.messages.push({ speaker, text });
                if (speaker === 'assistant') { this.showFieldPicker = text.includes('Are all of these details correct') || text.includes('Please share the corrected detail'); }
        },
        start() {
            this.started = true;
            this.completed = false;
            this.summary = '';
            this.messages = [];
            this.campusMismatch = null;
            this.pendingSummaryData = null;
            this.pendingTransferCampus = null;
            this.addMessage('assistant', 'Hello! I am HealthSyncAI. Please share your Full Name, Student ID, and your symptoms or preferred appointment date (you can chat in English, Tagalog, Korean, Japanese, Chinese, Arabic, Spanish, or any language you prefer).');
        },
        async send() {
            const response = this.answer.trim();
            if (!response || this.loading) return;
            this.answerError = '';
            this.addMessage('patient', response);
            this.answer = '';
            this.loading = true;
            this.$nextTick(() => this.$refs.chatInput?.focus());
            try {
                const activeCampus = this.pendingTransferCampus?.targetCampus || window.__healthsyncActiveCampus || document.querySelector('#patient-check-in-form input[name="campus"]')?.value || 'QC';
                let csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}';
                const postIntake = async (token) => fetch('{{ route('patient-check-in.ai-intake') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': token,
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ action: 'chat', messages: this.messages, campus: activeCampus, live_providers: window.__healthsyncLiveProviders || [] })
                });
                let res = await postIntake(csrfToken);
                if (res.status === 419) {
                    const freshHtml = await fetch('/patient-check-in', { credentials: 'same-origin' }).then(r => r.text());
                    const m = freshHtml.match(/name="csrf-token"\s+content="([^"]+)"/i);
                    if (m && m[1]) {
                        csrfToken = m[1];
                        const meta = document.querySelector('meta[name="csrf-token"]');
                        if (meta) meta.setAttribute('content', csrfToken);
                        res = await postIntake(csrfToken);
                    }
                }
                const data = await res.json();
                if (data.qc_hours) this.campusHours.qc = data.qc_hours;
                if (data.antipolo_hours) this.campusHours.antipolo = data.antipolo_hours;
                let replyText = data.reply || 'Noted on your schedule! Next, could you share your Date of Birth (e.g., May 11, 2007), Gender (Male/Female), and Civil Status (Single/Married)?';

                if (this.campusMismatch && this.campusMismatch.immediate) {
                    const lowerResp = response.toLowerCase();
                    if (/\b(yes|yeah|yep|confirm|transfer|sure|ok|okay|please|go ahead|oo|opo|sige)\b/.test(lowerResp)) {
                        const m = this.campusMismatch;
                        this.pendingTransferCampus = m;
                        this.campusMismatch = null;
                        const targetHrs = m.targetCampus === 'Antipolo' ? this.campusHours.antipolo : this.campusHours.qc;
                        replyText = `Got it! I will transfer your record to ${m.targetLabel} once you finish and submit your appointment. By the way, the clinic hours at ${m.targetLabel} are ${targetHrs}. ` + replyText;
                    } else if (/\b(no|nah|keep|stay|dont|hindi|huwag|wag)\b/.test(lowerResp)) {
                        const m = this.campusMismatch;
                        this.pendingTransferCampus = null;
                        this.campusMismatch = null;
                        replyText = `Understood, we will keep your record under ${m.currentLabel}. ` + replyText;
                    }
                }

                const idMatch = response.match(/\b\d{2,4}-(AC|QC)[A-Z0-9\-]*\b/i);
                if (idMatch) {
                    const extractedId = idMatch[0].toUpperCase();
                    const idCampus = extractedId.includes('-AC') ? 'Antipolo' : 'QC';
                    const campusInput = document.querySelector('#patient-check-in-form input[name="campus"]');
                    const currentCampusRaw = String(window.__healthsyncActiveCampus || campusInput?.value || '').trim();
                    const currentCampus = currentCampusRaw.toLowerCase().includes('anti') ? 'Antipolo' : (currentCampusRaw !== '' ? 'QC' : null);

                    if (currentCampus && idCampus !== currentCampus) {
                        const idCampusLabel = idCampus === 'Antipolo' ? 'WCC Antipolo Campus' : 'WCC Quezon City (QC) Campus';
                        const curCampusLabel = currentCampus === 'Antipolo' ? 'WCC Antipolo Campus' : 'WCC Quezon City (QC) Campus';
                        this.campusMismatch = {
                            studentId: extractedId,
                            targetCampus: idCampus,
                            targetLabel: idCampusLabel,
                            currentLabel: curCampusLabel,
                            immediate: true,
                        };
                        replyText = `I noticed your Student ID (${extractedId}) is registered under ${idCampusLabel}, while you currently selected ${curCampusLabel}. Would you like me to transfer your appointment/check-in record to ${idCampusLabel} once you submit? Please confirm below or reply yes/no, and let me know your symptoms or preferred appointment date so we can continue.`;
                    } else if (currentCampus && idCampus === currentCampus) {
                        this.campusMismatch = null;
                        this.pendingTransferCampus = null;
                    }
                }

                this.addMessage('assistant', replyText);
            } catch (e) {
                this.answerError = 'Connection error. You can still end the chat or fill out the form directly.';
            } finally {
                this.loading = false;
            }
        },
        async endConversation() {
            if (this.loading || this.messages.length < 2) {
                this.answerError = 'Please share your concern or preferred schedule first before ending.';
                return;
            }
            this.answerError = '';
            this.loading = true;
            try {
                const targetCampus = this.pendingTransferCampus?.targetCampus || window.__healthsyncActiveCampus || document.querySelector('#patient-check-in-form input[name="campus"]')?.value || 'QC';
                const res = await fetch('{{ route('patient-check-in.ai-intake') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ action: 'summarize', messages: this.messages, campus: targetCampus }),
                });
                const data = await res.json();

                if (this.pendingTransferCampus) {
                    const confirmedTarget = this.pendingTransferCampus;
                    this.pendingTransferCampus = null;
                    this.applyCampusTransfer(confirmedTarget);
                    this.addMessage('assistant', `As confirmed earlier, your appointment and check-in form has been transferred to ${confirmedTarget.targetLabel} for submission.`);
                    this.finalizeSummary(data);
                    return;
                }

                const allPatientText = this.messages.filter(m => m.speaker === 'patient').map(m => m.text).join(' ');
                const idMatch = allPatientText.match(/\b\d{2,4}-(AC|QC)[A-Z0-9\-]*\b/i);
                const extractedId = String(data.smart_appointment?.student_id || (idMatch ? idMatch[0] : '')).toUpperCase().trim();
                const idCampus = extractedId.includes('-AC') ? 'Antipolo' : (extractedId.includes('-QC') ? 'QC' : null);

                const campusInput = document.querySelector('#patient-check-in-form input[name="campus"]');
                const currentCampusRaw = String(campusInput?.value || '').trim();
                const currentCampus = currentCampusRaw.toLowerCase().includes('anti') ? 'Antipolo' : (currentCampusRaw !== '' ? 'QC' : null);

                if (idCampus && currentCampus && idCampus !== currentCampus) {
                    const idCampusLabel = idCampus === 'Antipolo' ? 'WCC Antipolo Campus' : 'WCC Quezon City (QC) Campus';
                    const curCampusLabel = currentCampus === 'Antipolo' ? 'WCC Antipolo Campus' : 'WCC Quezon City (QC) Campus';
                    this.pendingSummaryData = data;
                    this.campusMismatch = {
                        studentId: extractedId,
                        targetCampus: idCampus,
                        targetLabel: idCampusLabel,
                        currentLabel: curCampusLabel,
                    };
                    this.addMessage(
                        'assistant',
                        `Notice: Your Student ID (${extractedId}) is for ${idCampusLabel}, while you currently selected ${curCampusLabel}. Please confirm below if you would like me to transfer your check-in and pre-filled record to ${idCampusLabel}.`
                    );
                    return;
                }

                this.finalizeSummary(data);
            } catch (e) {
                this.answerError = 'Could not generate summary. Please try again.';
            } finally {
                this.loading = false;
            }
        },
        confirmCampusTransfer(shouldTransfer) {
            const data = this.pendingSummaryData;
            const mismatch = this.campusMismatch;
            this.campusMismatch = null;
            this.pendingSummaryData = null;

            if (shouldTransfer && mismatch) {
                if (!data) {
                    this.pendingTransferCampus = mismatch;
                    this._skipNextSwitchNotice = true;
                    this.applyCampusTransfer(mismatch);
                    const targetHrs = mismatch.targetCampus === 'Antipolo' ? this.campusHours.antipolo : this.campusHours.qc;
                    const lastPat = [...this.messages].reverse().find(m => m.speaker === 'patient');
                    if (lastPat && lastPat.text) {
                        this.addMessage('assistant', `Confirmed! Switched to ${mismatch.targetLabel} (Clinic Hours: ${targetHrs}).`);
                        this.loading = true;
                        fetch('{{ route('patient-check-in.ai-intake') }}', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
                            body: JSON.stringify({ action: 'chat', messages: this.messages, campus: mismatch.targetCampus }),
                        }).then(r => r.json()).then(d => {
                            if (d && d.reply) this.addMessage('assistant', d.reply);
                        }).finally(() => { this.loading = false; });
                    } else {
                        this.addMessage('assistant', `Confirmed! I have switched your active campus and will transfer your record to ${mismatch.targetLabel} when you submit your appointment. By the way, the clinic hours at ${mismatch.targetLabel} are ${targetHrs}. Please tell me your symptoms or preferred appointment date so we can continue.`);
                    }
                    return;
                }
                this.applyCampusTransfer(mismatch);
                this.addMessage('assistant', `Confirmed! Your appointment and check-in record has been transferred to ${mismatch.targetLabel} for submission.`);
            } else if (!data && mismatch) {
                this.pendingTransferCampus = null;
                this.addMessage('assistant', `No problem! Please type your correct Student ID for ${mismatch.currentLabel} below so we can continue.`);
                this.$nextTick(() => { const inp = this.$refs.chatInputBar?.querySelector('input'); if (inp) inp.focus(); });
                return;
            }

            if (data) {
                this.finalizeSummary(data);
            }
        },
        applyCampusTransfer(mismatch) {
            if (!mismatch) return;
            window.dispatchEvent(new CustomEvent('healthsync-switch-campus', { detail: { campus: mismatch.targetCampus } }));
            const campusInput = document.querySelector('#patient-check-in-form input[name="campus"]');
            if (campusInput) {
                campusInput.value = mismatch.targetCampus;
                campusInput.dispatchEvent(new Event('input', { bubbles: true }));
                campusInput.dispatchEvent(new Event('change', { bubbles: true }));
            }
            const dateInput = document.querySelector('#patient-check-in-form input[name="requested_date"]');
            if (dateInput) {
                dateInput.dispatchEvent(new Event('change', { bubbles: true }));
            }
        },
        finalizeSummary(data) {
            this.summary = data.summary || '';
            this.answerError = '';
            this.completed = true;
            this.addMessage('assistant', this.summary + '\n\n(No medication is prescribed. Review your pre-filled form below and click Submit to notify Clinic Staff.)');

            const hiddenSummary = document.getElementById('ai-symptom-summary-input');
            if (hiddenSummary) {
                hiddenSummary.value = this.summary;
            }
            document.querySelectorAll('textarea[name="reason_for_visit"]').forEach(field => {
                const existing = field.value.replace(/\n*\[HealthSyncAI Intake Summary\][\s\S]*$/, '').trim();
                const aiBlock = '[HealthSyncAI Intake Summary]\n' + this.summary;
                field.value = existing ? (existing + '\n\n' + aiBlock) : aiBlock;
                field.dispatchEvent(new Event('input', { bubbles: true }));
                field.dispatchEvent(new Event('change', { bubbles: true }));
            });
            const form = document.getElementById('patient-check-in-form');

            if (data.smart_appointment) {
                window.dispatchEvent(new CustomEvent('healthsync-autofill-appointment', { detail: data.smart_appointment }));
                const sa = data.smart_appointment;
                if (sa.has_health_card) {
                    this.addMessage('assistant', 'Welcome back! Your WCC School Health Examination Card is already on file, so we skipped the full medical history form. Review your appointment details below and click Submit.');
                } else if (sa.has_existing_record === false) {
                    this.addMessage('assistant', 'Your required details have been pre-filled in the form below. Please complete the remaining optional sections (such as Middle Name, Medical History, or Allergies/Medications) and click Submit to notify Clinic Staff.');
                }
                const fillInput = (selector, val) => {
                if (val === undefined || val === null || String(val).trim() === '') return;
                document.querySelectorAll(selector).forEach(el => {
                    el.value = String(val).trim();
                    el.dispatchEvent(new Event('input', { bubbles: true }));
                    el.dispatchEvent(new Event('change', { bubbles: true }));
                });
            };
                fillInput('input[name="identity_number"]', sa.student_id);
                fillInput('input[name="first_name"]', sa.first_name);
                fillInput('input[name="middle_name"]', sa.middle_name);
                fillInput('input[name="last_name"]', sa.last_name);
                fillInput('input[name="date_of_birth"]', sa.date_of_birth);
                    fillInput('input[name="age"]', sa.age);
                fillInput('select[name="gender"]', sa.gender);
                fillInput('input[name="phone"]', sa.phone);
                fillInput('input[name="address"]', sa.address);
                fillInput('input[name="email"]', sa.email);
                if (sa.is_emergency_qr_completion) {
                    this.addMessage('assistant', 'Clinic staff opened your Emergency School Health Examination Card. Staff-entered fields are pre-filled and editable — please complete the rest and submit.');
                }
                fillInput('select[name="civil_status"]', sa.civil_status);
                fillInput('input[name="strand_course"]', sa.strand_course);
                fillInput('input[name="emergency_contact_name"]', sa.emergency_contact_name);
                fillInput('input[name="emergency_contact_relationship"]', sa.emergency_contact_relationship);
                fillInput('input[name="emergency_contact_number"]', sa.emergency_contact_number);

                const applyAllFields = () => {
                    fillInput('input[name="identity_number"]', sa.student_id);
                    fillInput('input[name="first_name"]', sa.first_name);
                    fillInput('input[name="middle_name"]', sa.middle_name);
                    fillInput('input[name="last_name"]', sa.last_name);
                    fillInput('input[name="date_of_birth"]', sa.date_of_birth);
                    fillInput('input[name="age"]', sa.age);
                    fillInput('select[name="gender"]', sa.gender);
                    fillInput('input[name="phone"]', sa.phone);
                    fillInput('input[name="address"]', sa.address);
                    fillInput('input[name="email"]', sa.email);
                    fillInput('select[name="civil_status"]', sa.civil_status);
                    fillInput('input[name="strand_course"]', sa.strand_course);
                    fillInput('input[name="emergency_contact_name"]', sa.emergency_contact_name);
                    fillInput('input[name="emergency_contact_relationship"]', sa.emergency_contact_relationship);
                    fillInput('input[name="emergency_contact_number"]', sa.emergency_contact_number);
                };
                setTimeout(applyAllFields, 300);
                setTimeout(applyAllFields, 750);
            }

            setTimeout(() => {
                const formEl = document.getElementById('patient-check-in-form');
                const visibleField = Array.from(document.querySelectorAll('#patient-check-in-form input:not([type="hidden"]), #patient-check-in-form textarea')).find(el => el.offsetParent !== null);
                const scrollTarget = visibleField || formEl;
                if (scrollTarget) {
                    scrollTarget.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
                const card = formEl ? formEl.closest('section, article, div') : null;
                if (card) {
                    card.style.transition = 'box-shadow 0.35s ease, border-color 0.35s ease';
                    card.style.boxShadow = '0 0 0 0 4px rgba(37, 99, 235, 0.3)';
                    setTimeout(() => { card.style.boxShadow = ''; }, 1800);
                }
            }, 350);
        },
        restart() {
            this.started = false;
            this.completed = false;
            this.campusMismatch = null;
            this.pendingSummaryData = null;
            this.pendingTransferCampus = null;
            this.answer = '';
            this.summary = '';
            this.messages = [];
            const form = document.getElementById('patient-check-in-form');
            if (form && form.elements.namedItem('reason_for_visit')) {
                const field = form.elements.namedItem('reason_for_visit');
                field.value = field.value.replace(/\n*\[HealthSyncAI Intake Summary\][\s\S]*$/, '').trim();
            }
        },
        handleCampusSwitch(newCampus) {
            const norm = String(newCampus || '').toLowerCase().includes('anti') ? 'Antipolo' : 'QC';
            window.__healthsyncActiveCampus = norm;
            this.pendingTransferCampus = null;
            this.campusMismatch = null;
            const campusInput = document.querySelector('#patient-check-in-form input[name="campus"]');
            if (campusInput && campusInput.value !== norm) {
                campusInput.value = norm;
                campusInput.dispatchEvent(new Event('input', { bubbles: true }));
                campusInput.dispatchEvent(new Event('change', { bubbles: true }));
            }
            const label = norm === 'Antipolo' ? 'WCC Antipolo Campus' : 'WCC Quezon City (QC) Campus';
            const hrs = norm === 'Antipolo' ? (this.campusHours?.antipolo || '8:00 AM – 5:00 PM') : (this.campusHours?.qc || '8:00 AM – 5:00 PM');
            this.started = true;
            if (this._skipNextSwitchNotice) { this._skipNextSwitchNotice = false; return; }
            this.addMessage('assistant', `Campus Switched: You are now viewing and booking under ${label} (Clinic Hours: ${hrs}). Any guided intake or form you submit below will be submitted directly to ${label}.`);
        },
        handlePresenceChange(detail) {
            if (!detail || !detail.name) return;
            const label = String(detail.campus || '').toLowerCase().includes('anti') ? 'WCC Antipolo Campus' : 'WCC Quezon City (QC) Campus';
            const roleText = String(detail.role || '').toLowerCase().includes('dentist') ? 'Dentist' : 'Physician';
            this.started = true;
            if (detail.in_clinic) {
                this.addMessage('assistant', `Live Clinic Update: ${detail.name} (${roleText}) just arrived and is now inside the clinic at ${label}.`);
            } else {
                this.addMessage('assistant', `Live Clinic Update: ${detail.name} (${roleText}) just stepped out of the clinic (currently Out / on break) at ${label}.`);
            }
        }
    };
}

</script>
<section x-data="healthSyncGuidedIntake()" x-on:healthsync-campus-switched.window="handleCampusSwitch($event.detail.campus)" x-on:healthsync-provider-presence-changed.window="handlePresenceChange($event.detail)" style="width: 100% !important; max-width: 68rem !important; margin: 0 auto !important; border-radius: 1.25rem !important; overflow: hidden !important; border: 2px solid #cbd5e1 !important; background: #ffffff !important; box-shadow: 0 14px 32px -8px rgba(15, 23, 42, 0.12) !important;">
    <header style="background: #f1f5f9 !important; border-bottom: 1.5px solid #e2e8f0 !important; padding: 0.75rem 1.4rem !important; display: flex !important; flex-wrap: wrap !important; align-items: center !important; justify-content: space-between !important; gap: 0.75rem !important;">
        <div style="display: flex !important; align-items: center !important; gap: 0.8rem !important;">
            <span aria-hidden="true" style="width: 2.4rem !important; height: 2.4rem !important; border-radius: 0.75rem !important; background: #102a56 !important; color: #ffffff !important; display: inline-flex !important; align-items: center !important; justify-content: center !important; font-size: 1.05rem !important; flex-shrink: 0 !important;">✦</span>
            <div>
                <p style="margin: 0 !important; font-size: 0.7rem !important; font-weight: 800 !important; text-transform: uppercase !important; letter-spacing: 0.08em !important; color: #1d4ed8 !important;">HealthSyncAI · Guided Clinic Intake</p>
                <h2 style="margin: 0.12rem 0 0 !important; font-size: 1.12rem !important; font-weight: 800 !important; color: #0f172a !important; letter-spacing: -0.01em !important;">Tell us what brings you in</h2>
            </div>
        </div>
        <div style="display: flex !important; align-items: center !important; gap: 0.5rem !important;">
            <span style="display: inline-flex !important; align-items: center !important; gap: 0.35rem !important; background: #dcfce7 !important; border: 1px solid #86efac !important; color: #166534 !important; font-size: 0.73rem !important; font-weight: 700 !important; padding: 0.25rem 0.7rem !important; border-radius: 9999px !important;">
                <span style="width: 7px !important; height: 7px !important; border-radius: 9999px !important; background: #16a34a !important;"></span> AI Online
            </span>
            <button x-cloak x-show="messages.length > 0" type="button" x-on:click="restart()" title="New conversation" style="height: 2rem !important; padding: 0 0.7rem !important; border-radius: 0.55rem !important; border: 1px solid #cbd5e1 !important; background: #ffffff !important; color: #334155 !important; font-size: 0.76rem !important; font-weight: 700 !important; cursor: pointer !important; display: inline-flex !important; align-items: center !important; gap: 0.3rem !important;">↻ Clear</button>
        </div>
    </header>
    <div style="padding: 0.65rem 1.4rem 0 1.4rem;">
        <div role="alert" style="border: 1.5px solid #e11d48; background-color: #fff1f2; color: #881337; padding: 0.85rem 1.05rem; border-radius: 0.85rem;">
            <div style="display: flex; align-items: center; gap: 0.5rem;">
                <span style="background-color: #e11d48; color: #ffffff; width: 1.25rem; height: 1.25rem; display: inline-flex; align-items: center; justify-content: center; line-height: 1; border-radius: 9999px; font-weight: 800; font-size: 0.7rem; flex-shrink: 0;">!</span>
                <span style="color: #9f1239; letter-spacing: 0.06em; line-height: 1; font-size: 0.72rem; font-weight: 800; text-transform: uppercase;">Urgent Medical Notice</span>
            </div>
            <p style="color: #881337; margin: 0.35rem 0 0 0; font-size: 0.78rem; font-weight: 600; line-height: 1.4;">For urgent medical concerns, please speak to clinic staff directly at the clinic counter immediately instead of waiting online.</p>
        </div>
    </div>

    <div style="padding: 0.85rem 1.4rem !important; background: #ffffff !important;">
        {{-- Chat Messages Area (Always Visible with Initial Greeting) --}}
        <div x-ref="chatFeed" class="guided-chat-scroll overflow-y-auto" @wheel.stop @touchmove.stop style="max-height: 17.5rem !important; overflow-y: auto !important; overscroll-behavior: contain !important; scroll-behavior: smooth !important; display: flex !important; flex-direction: column !important; gap: 0.85rem !important; padding-bottom: 1rem !important;">
            {{-- Default Welcome Bubble --}}
            <div style="display: flex !important; justify-content: flex-start !important; width: 100% !important;">
                <div style="max-width: 82% !important; background-color: #f1f5f9 !important; color: #0f172a !important; border: 1px solid #cbd5e1 !important; border-radius: 1.1rem !important; border-bottom-left-radius: 0.25rem !important; padding: 0.85rem 1.05rem !important; box-shadow: 0 1px 2px rgba(15,23,42,0.04) !important;">
                    <p style="margin: 0 0 0.25rem 0 !important; font-size: 0.7rem !important; font-weight: 800 !important; letter-spacing: 0.05em !important; text-transform: uppercase !important; color: #1d4ed8 !important;">✦ HealthSyncAI</p>
                    <p style="margin: 0 !important; font-size: 0.88rem !important; line-height: 1.5 !important; color: #1e293b !important;">Hello! Share your <strong>Full Name</strong>, <strong>Student ID</strong>, and symptoms or preferred schedule (in English or Tagalog), or choose a quick topic below.</p>
                </div>
            </div>

            {{-- Dynamic Conversation Bubbles --}}
            <template x-for="(message, index) in messages" :key="index">
                <div :style="message.speaker === 'patient' ? 'display: flex !important; width: 100% !important; justify-content: flex-end !important;' : 'display: flex !important; width: 100% !important; justify-content: flex-start !important;'">
                    <div
                        :style="message.speaker === 'patient' ? 'max-width: 78% !important; width: fit-content !important; background-color: #102a56 !important; color: #ffffff !important; border-radius: 1.15rem !important; border-bottom-right-radius: 0.25rem !important; padding: 0.85rem 1.1rem !important; box-shadow: 0 4px 12px rgba(16,42,86,0.18) !important;' : 'max-width: 82% !important; width: fit-content !important; background-color: #f1f5f9 !important; color: #0f172a !important; border: 1px solid #cbd5e1 !important; border-radius: 1.15rem !important; border-bottom-left-radius: 0.25rem !important; padding: 0.85rem 1.1rem !important;'"
                    >
                        <p
                            style="margin: 0 0 0.25rem 0 !important; font-size: 0.68rem !important; font-weight: 800 !important; letter-spacing: 0.05em !important; text-transform: uppercase !important;"
                            :style="message.speaker === 'patient' ? 'color: #93c5fd !important;' : 'color: #1d4ed8 !important;'"
                            x-text="message.speaker === 'patient' ? 'You' : '✦ HealthSyncAI'"
                        ></p>
                        <p style="margin: 0 !important; font-size: 0.88rem !important; line-height: 1.5 !important; white-space: pre-line !important;" x-html="formatMessage(message.text)"></p>
                    </div>
                </div>
            </template>

            <div x-show="loading" style="display: flex !important; justify-content: flex-start !important;">
                <div style="display: inline-block !important; width: fit-content !important; background: #f1f5f9 !important; border: 1px solid #cbd5e1 !important; border-radius: 9999px !important; padding: 0.45rem 0.95rem !important; font-size: 0.8rem !important; color: #475569 !important; font-weight: 600 !important;">✦ HealthSyncAI is typing...</div>
            </div>
        </div>
        {{-- Quick Start Cards (Visible Before First Message) --}}
        <div x-show="messages.length === 0" style="margin-bottom: 1rem !important;">
            <p style="margin: 0 0 0.5rem 0 !important; font-size: 0.7rem !important; font-weight: 800 !important; text-transform: uppercase !important; letter-spacing: 0.06em !important; color: #64748b !important;">Quick start options</p>
            <div style="display: grid !important; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)) !important; gap: 0.6rem !important;">
                <button type="button" x-on:click="started = true; answer = 'I want to check in for symptoms I am feeling today.'; send();" style="display: flex !important; align-items: center !important; justify-content: space-between !important; gap: 0.75rem !important; text-align: left !important; background: #f8fafc !important; border: 1.5px solid #cbd5e1 !important; border-radius: 0.85rem !important; padding: 0.75rem 0.95rem !important; cursor: pointer !important;">
                    <span>
                        <strong style="display: block !important; font-size: 0.84rem !important; color: #0f172a !important;">Symptom Intake</strong>
                        <small style="display: block !important; font-size: 0.74rem !important; color: #64748b !important; margin-top: 0.1rem !important;">Describe how you feel</small>
                    </span>
                    <span aria-hidden="true" style="color: #1d4ed8 !important; font-weight: 800 !important;">→</span>
                </button>
                <button type="button" x-on:click="started = true; answer = 'I want to book an appointment with a physician or dentist.'; send();" style="display: flex !important; align-items: center !important; justify-content: space-between !important; gap: 0.75rem !important; text-align: left !important; background: #f8fafc !important; border: 1.5px solid #cbd5e1 !important; border-radius: 0.85rem !important; padding: 0.75rem 0.95rem !important; cursor: pointer !important;">
                    <span>
                        <strong style="display: block !important; font-size: 0.84rem !important; color: #0f172a !important;">Book Appointment</strong>
                        <small style="display: block !important; font-size: 0.74rem !important; color: #64748b !important; margin-top: 0.1rem !important;">Check doctor/dentist dates</small>
                    </span>
                    <span aria-hidden="true" style="color: #1d4ed8 !important; font-weight: 800 !important;">→</span>
                </button>
                <button type="button" x-on:click="started = true; answer = 'What are your clinic hours today?'; send();" style="display: flex !important; align-items: center !important; justify-content: space-between !important; gap: 0.75rem !important; text-align: left !important; background: #f8fafc !important; border: 1.5px solid #cbd5e1 !important; border-radius: 0.85rem !important; padding: 0.75rem 0.95rem !important; cursor: pointer !important;">
                    <span>
                        <strong style="display: block !important; font-size: 0.84rem !important; color: #0f172a !important;">Clinic Hours</strong>
                        <small style="display: block !important; font-size: 0.74rem !important; color: #64748b !important; margin-top: 0.1rem !important;">Check campus schedule</small>
                    </span>
                    <span aria-hidden="true" style="color: #1d4ed8 !important; font-weight: 800 !important;">→</span>
                </button>
            </div>
        </div>

        {{-- Campus Mismatch Confirmation Card --}}
        <template x-if="campusMismatch">
            <div style="background-color: #fffbeb !important; border: 1.5px solid #fcd34d !important; border-left: 5px solid #f59e0b !important; border-radius: 0.9rem !important; padding: 0.95rem 1.1rem !important; margin-bottom: 0.9rem !important;">
                <p style="margin: 0 !important; font-size: 0.72rem !important; font-weight: 800 !important; text-transform: uppercase !important; letter-spacing: 0.05em !important; color: #b45309 !important;">Campus Mismatch Detected</p>
                <p style="margin: 0.3rem 0 0 !important; font-size: 0.85rem !important; color: #1e293b !important;">Student ID <strong x-text="campusMismatch.studentId"></strong> belongs to <strong x-text="campusMismatch.targetLabel"></strong> (not <span x-text="campusMismatch.currentLabel"></span>). Transfer your record to <strong x-text="campusMismatch.targetLabel"></strong> upon submission?</p>
                <div style="margin-top: 0.75rem !important; display: flex !important; flex-wrap: wrap !important; gap: 0.5rem !important;">
                    <button type="button" x-on:click="confirmCampusTransfer(true)" style="background-color: #102a56 !important; color: #ffffff !important; border: none !important; border-radius: 0.65rem !important; padding: 0.5rem 0.95rem !important; font-size: 0.8rem !important; font-weight: 700 !important; cursor: pointer !important;">Yes, Transfer to <span x-text="campusMismatch.targetLabel"></span></button>
                    <button type="button" x-on:click="confirmCampusTransfer(false)" style="background-color: #ffffff !important; color: #475569 !important; border: 1px solid #cbd5e1 !important; border-radius: 0.65rem !important; padding: 0.5rem 0.85rem !important; font-size: 0.8rem !important; font-weight: 600 !important; cursor: pointer !important;">Edit / Send New Student ID</button>
                </div>
            </div>
        </template>

        {{-- Always-Visible Input Bar --}}
        <div x-ref="chatInputBar" style="border-top: 1px solid #e2e8f0 !important; padding-top: 0.9rem !important;">
            <p x-show="answerError" x-text="answerError" style="margin: 0 0 0.5rem 0 !important; font-size: 0.78rem !important; font-weight: 600 !important; color: #dc2626 !important;"></p>
            <template x-if="!completed">
                <div>
                    <form x-on:submit.prevent="started = true; send();" style="display: flex !important; gap: 0.55rem !important; align-items: center !important;">
                        <input x-ref="chatInput" type="text" x-model="answer" maxlength="1000" autocomplete="off" placeholder="Type your name, Student ID, or symptoms..." style="flex: 1 !important; height: 2.85rem !important; border: 1.5px solid #94a3b8 !important; border-radius: 9999px !important; padding: 0 1.15rem !important; font-size: 0.88rem !important; color: #0f172a !important; background: #ffffff !important; outline: none !important; box-shadow: 0 1px 2px rgba(15,23,42,0.05) !important;">
                        <button type="submit" :disabled="loading || !answer.trim()" aria-label="Send message" style="width: 2.85rem !important; height: 2.85rem !important; background-color: #102a56 !important; color: #ffffff !important; border: none !important; border-radius: 9999px !important; font-size: 1.05rem !important; font-weight: 800 !important; cursor: pointer !important; display: inline-flex !important; align-items: center !important; justify-content: center !important; flex-shrink: 0 !important;">↑</button>
                    </form>
<div class="mt-2 rounded-xl border border-amber-200 bg-amber-50/90 px-3 py-2 text-xs text-amber-900"><span class="font-semibold">Clinic Scheduling Cutoff Rule:</span> Booking within <strong>1 hour before clinic closing</strong> or <strong>off-shift</strong> reserves the first opening hour (e.g., <strong>8:00 AM</strong>) on the next clinic day for staff review. Booking during clinic hours at least 1 hour before closing allows the 8:00 AM opening slot if available.</div>
                    <div style="margin-top: 0.75rem !important; display: flex !important; flex-wrap: wrap !important; align-items: center !important; justify-content: space-between !important; gap: 0.5rem !important;">
                        <span style="font-size: 0.74rem !important; color: #64748b !important;">Guided intake only; this assistant does not provide medical prescriptions.</span>
                        <button x-show="messages.length >= 2" type="button" x-on:click="endConversation()" :disabled="loading" style="background-color: #dcfce7 !important; border: 1.5px solid #4ade80 !important; color: #166534 !important; border-radius: 9999px !important; padding: 0.45rem 1.05rem !important; font-size: 0.8rem !important; font-weight: 700 !important; cursor: pointer !important;">Finish &amp; Fill Form →</button>
                    </div>
                </div>
            </template>
            <template x-if="completed">
                <div style="display: flex !important; flex-wrap: wrap !important; align-items: center !important; justify-content: space-between !important; gap: 0.5rem !important; background: #f0fdf4 !important; border: 1.5px solid #86efac !important; border-radius: 0.85rem !important; padding: 0.75rem 1rem !important;">
                    <span style="font-size: 0.82rem !important; font-weight: 700 !important; color: #166534 !important;">Summary added to your form below. Review and click Submit.</span>
                    <button type="button" x-on:click="restart()" style="background: #ffffff !important; border: 1px solid #cbd5e1 !important; color: #334155 !important; border-radius: 9999px !important; padding: 0.4rem 0.9rem !important; font-size: 0.78rem !important; font-weight: 700 !important; cursor: pointer !important;">Start New Chat</button>
                </div>
            </template>
        </div>
    </div>
</section>
