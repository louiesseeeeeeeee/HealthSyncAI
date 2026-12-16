<x-app-layout>
    <div
        x-data="{
            toasts: [],
            push(type, title, message) {
                const id = Date.now() + Math.random();
                this.toasts.push({ id, type, title, message });
                setTimeout(() => {
                    this.toasts = this.toasts.filter(t => t.id !== id);
                }, 10000);
            }
        }"
        x-on:profile-toast.window="push($event.detail.type || 'success', $event.detail.title || 'Notification', $event.detail.message || '')"
        style="position: fixed; top: 6.25rem; right: 1.5rem; z-index: 9998; display: flex; flex-direction: column; gap: 0.75rem; width: min(380px, calc(100vw - 2rem)); pointer-events: none;"
    >
        <style>
            @keyframes profileToastDrain {
                from { transform: scaleX(1); }
                to { transform: scaleX(0); }
            }
        </style>
        <template x-for="t in toasts" :key="t.id">
            <div
                x-transition:enter="transition ease-out duration-200"
                x-transition:enter-start="opacity-0 translate-y-2 scale-95"
                x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                x-transition:leave="transition ease-in duration-150"
                x-transition:leave-start="opacity-100 scale-100"
                x-transition:leave-end="opacity-0 scale-95"
                :style="(t.type === 'error'
                    ? 'background: rgba(255, 255, 255, 0.96); border: 1px solid #fecaca; box-shadow: 0 20px 25px -5px rgba(15, 23, 42, 0.12), 0 8px 10px -6px rgba(220, 38, 38, 0.12);'
                    : 'background: rgba(255, 255, 255, 0.96); border: 1px solid #bbf7d0; box-shadow: 0 20px 25px -5px rgba(15, 23, 42, 0.12), 0 8px 10px -6px rgba(22, 163, 74, 0.12);')
                    + ' position: relative; overflow: hidden; backdrop-filter: blur(12px); -webkit-backdrop-filter: blur(12px); pointer-events: auto; border-radius: 1rem; padding: 0.95rem 1rem; display: flex; align-items: flex-start; gap: 0.75rem;'"
            >
                <div
                    :style="t.type === 'error'
                        ? 'width: 2rem; height: 2rem; border-radius: 9999px; background: #fef2f2; color: #dc2626; border: 1px solid #fecaca; display: flex; align-items: center; justify-content: center; flex-shrink: 0;'
                        : 'width: 2rem; height: 2rem; border-radius: 9999px; background: #f0fdf4; color: #16a34a; border: 1px solid #bbf7d0; display: flex; align-items: center; justify-content: center; flex-shrink: 0;'"
                >
                    <template x-if="t.type === 'error'">
                        <svg style="width: 1.05rem; height: 1.05rem;" viewBox="0 0 20 20" fill="currentColor">
                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.28 7.22a.75.75 0 00-1.06 1.06L8.94 10l-1.72 1.72a.75.75 0 101.06 1.06L10 11.06l1.72 1.72a.75.75 0 101.06-1.06L11.06 10l1.72-1.72a.75.75 0 00-1.06-1.06L10 8.94 8.28 7.22z" clip-rule="evenodd" />
                        </svg>
                    </template>
                    <template x-if="t.type !== 'error'">
                        <svg style="width: 1.05rem; height: 1.05rem;" viewBox="0 0 20 20" fill="currentColor">
                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.857-9.809a.75.75 0 00-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 10-1.06 1.061l2.5 2.5a.75.75 0 001.137-.089l4-5.5z" clip-rule="evenodd" />
                        </svg>
                    </template>
                </div>

                <div style="flex: 1; min-width: 0; padding-top: 0.05rem;">
                    <p style="margin: 0; font-size: 0.84rem; font-weight: 700; color: #0f172a; letter-spacing: -0.01em;" x-text="t.title"></p>
                    <p style="margin: 0.2rem 0 0 0; font-size: 0.77rem; line-height: 1.45; color: #475569;" x-text="t.message"></p>
                </div>

                <button
                    type="button"
                    @click="toasts = toasts.filter(x => x.id !== t.id)"
                    aria-label="Dismiss notification"
                    style="width: 1.5rem; height: 1.5rem; border-radius: 9999px; background: #f8fafc; border: 1px solid #e2e8f0; color: #64748b; display: inline-flex; align-items: center; justify-content: center; font-size: 0.72rem; font-weight: 700; cursor: pointer; flex-shrink: 0; transition: all 0.15s ease;"
                    onmouseover="this.style.backgroundColor='#f1f5f9'; this.style.color='#0f172a';"
                    onmouseout="this.style.backgroundColor='#f8fafc'; this.style.color='#64748b';"
                >✕</button>

                <div
                    :style="(t.type === 'error' ? 'background: #ef4444;' : 'background: #22c55e;')
                        + ' position: absolute; left: 0; right: 0; bottom: 0; height: 3px; transform-origin: left; animation: profileToastDrain 10s linear forwards;'"
                ></div>
            </div>
        </template>
    </div>

    <div>
        <div class="max-w-5xl mx-auto py-5 px-4 sm:px-6 lg:px-8 space-y-4">
            <div style="position: sticky; top: 4.35rem; z-index: 35; background: rgba(243, 244, 246, 0.88); backdrop-filter: blur(8px); -webkit-backdrop-filter: blur(8px); padding: 0.55rem 0; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.75rem; margin-bottom: 0.75rem;">
                <div style="display: inline-flex; flex-wrap: wrap; align-items: center; gap: 0.65rem; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 9999px; padding: 0.42rem 0.95rem; box-shadow: 0 2px 6px rgba(15, 23, 42, 0.05);">
                    <span style="font-size: 0.7rem; font-weight: 800; letter-spacing: 0.05em; text-transform: uppercase; color: #64748b;">Workspace access</span>
                    <span class="workspace-role-badge">{{ auth()->user()->roleLabel() }}</span>
                    @if (auth()->user()->isClinicStaff())
                        <span style="font-size: 0.72rem; color: #64748b;">· Managed by Super Admin</span>
                    @endif
                </div>

                <a
                    href="{{ route('dashboard') }}"
                    aria-label="Close profile and return to the home dashboard"
                    class="profile-close-button"
                    style="display: inline-flex; align-items: center; gap: 0.4rem; background-color: #dc2626; color: #ffffff; border: 1.5px solid #b91c1c; border-radius: 9999px; padding: 0.45rem 1.05rem; font-size: 0.8rem; font-weight: 800; text-decoration: none; box-shadow: 0 4px 12px rgba(220, 38, 38, 0.22); cursor: pointer; transition: background-color 0.16s ease;"
                    onmouseover="this.style.backgroundColor='#b91c1c';"
                    onmouseout="this.style.backgroundColor='#dc2626';"
                >
                    <span>✕</span>
                    <span>Close</span>
                </a>
            </div>

            <div class="grid grid-cols-1 gap-5 lg:grid-cols-2 items-start">
                @livewire('account-profile')

                @if (Laravel\Fortify\Features::enabled(Laravel\Fortify\Features::updatePasswords()))
                    <div id="password-section" style="scroll-margin-top: 5rem;">
                        @livewire('profile.update-password-form')
                    </div>
                @endif
            </div>
            

            <div class="mt-4 grid grid-cols-1 gap-4 lg:grid-cols-2 items-start">
                @if (Laravel\Fortify\Features::canManageTwoFactorAuthentication())
                    <div id="two-factor-section" style="scroll-margin-top: 5rem;">
                        @livewire('profile.two-factor-authentication-form')
                    </div>
                @endif

                <div id="browser-sessions-section" style="scroll-margin-top: 5rem;">
                    @livewire('profile.logout-other-browser-sessions-form')
                </div>
            </div>

            <section class="mt-4 rounded-xl border border-slate-200 bg-slate-50 px-4 py-2.5 text-xs font-medium text-slate-600">
                Account deletion is permanently disabled to preserve account history and associated records.
            </section>
        </div>
    </div>

    <script>
    (function () {
        function registerProfileToastHooks() {
            if (window.__profileToastHooksRegistered || !window.Livewire) {
                return;
            }
            window.__profileToastHooksRegistered = true;

            Livewire.hook("commit", function ({ component, commit, succeed }) {
                const name = component.name || "";
                const calls = (commit.calls || [])
                    .filter(function (c) { return c.method !== "__lazyLoad"; })
                    .map(function (c) { return c.method; });

                if (calls.length === 0) return;

                succeed(function ({ effects }) {
                    setTimeout(function () {
                        if (name === "account-profile") {
                            const infoHolder = document.getElementById("personal-info-section");
                            const photoHolder = document.getElementById("profile-photo-section");
                            const statusEl = document.querySelector("[role=\"status\"]");
                            const statusMsg = statusEl ? statusEl.textContent.trim() : "";

                            if (calls.indexOf("saveProfile") !== -1) {
                                const errEls = infoHolder ? Array.from(infoHolder.querySelectorAll(".text-rose-600, .text-red-600")) : [];
                                const firstErr = errEls.map(function (el) { return el.textContent.trim(); }).find(Boolean);

                                if (firstErr) {
                                    window.dispatchEvent(new CustomEvent("profile-toast", {
                                        detail: {
                                            type: "error",
                                            title: "Profile Update Failed",
                                            message: firstErr
                                        }
                                    }));
                                } else if (statusMsg.toLowerCase().indexOf("no profile changes") !== -1) {
                                    window.dispatchEvent(new CustomEvent("profile-toast", {
                                        detail: {
                                            type: "error",
                                            title: "No Changes Detected",
                                            message: statusMsg
                                        }
                                    }));
                                } else {
                                    const isApproval = statusMsg.toLowerCase().indexOf("approval") !== -1;
                                    window.dispatchEvent(new CustomEvent("profile-toast", {
                                        detail: {
                                            type: "success",
                                            title: isApproval ? "Submitted for Approval" : "Profile Updated",
                                            message: statusMsg || "Your profile changes have been saved."
                                        }
                                    }));
                                }
                            } else if (calls.indexOf("saveProfilePhoto") !== -1) {
                                const photoErrEl = photoHolder ? photoHolder.querySelector(".text-rose-600, .text-red-600") : null;
                                const photoErr = photoErrEl ? photoErrEl.textContent.trim() : "";

                                if (photoErr) {
                                    window.dispatchEvent(new CustomEvent("profile-toast", {
                                        detail: { type: "error", title: "Photo Upload Failed", message: photoErr }
                                    }));
                                } else {
                                    window.dispatchEvent(new CustomEvent("profile-toast", {
                                        detail: { type: "success", title: "Profile Photo Updated", message: statusMsg || "Your profile photo was updated." }
                                    }));
                                }
                            } else if (calls.indexOf("removeProfilePhoto") !== -1) {
                                window.dispatchEvent(new CustomEvent("profile-toast", {
                                    detail: { type: "success", title: "Profile Photo Removed", message: statusMsg || "Your profile photo was removed." }
                                }));
                            }
                        }

                        if (name === "profile.update-password-form" && calls.indexOf("updatePassword") !== -1) {
                            const pwHolder = document.getElementById("password-section");
                            const errEls = pwHolder ? Array.from(pwHolder.querySelectorAll(".text-red-600")) : [];
                            const firstErr = errEls.map(function (el) { return el.textContent.trim(); }).find(Boolean);

                            if (firstErr) {
                                window.dispatchEvent(new CustomEvent("profile-toast", {
                                    detail: {
                                        type: "error",
                                        title: "Password Update Failed",
                                        message: firstErr
                                    }
                                }));
                            } else {
                                window.dispatchEvent(new CustomEvent("profile-toast", {
                                    detail: {
                                        type: "success",
                                        title: "Password Updated",
                                        message: "Your account password has been changed successfully."
                                    }
                                }));
                            }
                        }

                        if (name === "profile.two-factor-authentication-form") {
                            const tfaHolder = document.getElementById("two-factor-section");
                            const tfaErrEl = tfaHolder ? tfaHolder.querySelector(".text-red-600") : null;
                            const tfaErr = tfaErrEl ? tfaErrEl.textContent.trim() : "";

                            if (calls.indexOf("enableTwoFactorAuthentication") !== -1) {
                                window.dispatchEvent(new CustomEvent("profile-toast", {
                                    detail: {
                                        type: "success",
                                        title: "Scan 2FA QR Code",
                                        message: "Enter the 6-digit code from your authenticator app and click Confirm to finish."
                                    }
                                }));
                            } else if (calls.indexOf("confirmTwoFactorAuthentication") !== -1) {
                                if (tfaErr) {
                                    window.dispatchEvent(new CustomEvent("profile-toast", {
                                        detail: { type: "error", title: "2FA Confirmation Failed", message: tfaErr }
                                    }));
                                } else {
                                    window.dispatchEvent(new CustomEvent("profile-toast", {
                                        detail: { type: "success", title: "Two-Factor Authentication Enabled", message: "2FA is now active on your account. Save your recovery codes safely." }
                                    }));
                                }
                            } else if (calls.indexOf("disableTwoFactorAuthentication") !== -1) {
                                window.dispatchEvent(new CustomEvent("profile-toast", {
                                    detail: { type: "success", title: "Two-Factor Authentication Disabled", message: "2FA has been turned off for your account." }
                                }));
                            }
                        }
                    }, 120);
                });
            });
        }

        if (window.Livewire) {
            registerProfileToastHooks();
        }
        document.addEventListener("livewire:init", registerProfileToastHooks);
        document.addEventListener("livewire:navigated", registerProfileToastHooks);
    })();
</script>
</x-app-layout>
