<x-guest-layout>
    <style>
    [x-cloak] { display: none !important; }
    @media (min-width: 1024px) {
        .wcc-login-grid {
            display: grid !important;
            grid-template-columns: 0.78fr 1.22fr !important;
        }
    }
    .wcc-login-input {
        transition: border-color 0.16s ease, box-shadow 0.16s ease !important;
    }
    .wcc-login-input:focus {
        border-color: #2563eb !important;
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.18) !important;
    }
</style>

    <main id="login-campus-root" class="min-h-screen bg-slate-50 wcc-login-grid">
        {{-- Campus Selection Popup Modal --}}
        <div
            id="login-campus-modal"
            style="{{ old('login_campus') ? 'display: none;' : 'display: flex;' }}"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/75 p-4 backdrop-blur-sm"
            role="dialog"
            aria-modal="true"
            aria-labelledby="login-campus-heading"
        >
            <div class="w-full max-w-md overflow-hidden rounded-3xl border border-blue-100 bg-white shadow-2xl">
                <div class="bg-[#192f52] px-6 py-6 text-center text-white">
                    <p class="text-xs font-semibold uppercase tracking-[0.18em] text-cyan-200">World Citi Colleges · HealthSyncAI</p>
                    <h2 id="login-campus-heading" class="mt-2 text-2xl font-bold tracking-tight">Select Assigned Campus</h2>
                    <p class="mt-1 text-sm text-blue-100">Choose your campus clinic workspace before signing in.</p>
                </div>

                <  <div class="p-6">
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <button
                            type="button"
                            onclick="if(window.clearLoginInputs) window.clearLoginInputs(); window.setLoginCampus('QC');"
                            class="flex flex-col items-center justify-center rounded-2xl border-2 border-blue-100 bg-blue-50/50 p-5 text-center transition hover:border-[#192f52] hover:bg-blue-50 focus:outline-none focus:ring-2 focus:ring-blue-600"
                        >
                            <span class="text-lg font-bold text-[#192f52]">Quezon City</span>
                            <span class="mt-1 text-xs font-medium text-slate-600">QC Staff &amp; Admin</span>
                        </button>

                        <button
                            type="button"
                            onclick="if(window.clearLoginInputs) window.clearLoginInputs(); window.setLoginCampus('Antipolo');"
                            class="flex flex-col items-center justify-center rounded-2xl border-2 border-blue-100 bg-blue-50/50 p-5 text-center transition hover:border-[#192f52] hover:bg-blue-50 focus:outline-none focus:ring-2 focus:ring-blue-600"
                        >
                            <span class="text-lg font-bold text-[#192f52]">Antipolo</span>
                            <span class="mt-1 text-xs font-medium text-slate-600">Antipolo Staff &amp; Admin</span>
                        </button>
                    </div>

                    <div class="mt-4 border-t border-slate-100 pt-4 text-center">
                        <button
                            type="button"
                            onclick="if(window.clearLoginInputs) window.clearLoginInputs(); window.setLoginCampus('ALL');"
                            class="inline-flex w-full items-center justify-center rounded-xl border border-slate-200 bg-slate-50 px-4 py-2.5 text-xs font-semibold text-[#192f52] transition hover:border-[#192f52] hover:bg-blue-50"
                        >
                            Sign in as Super Admin (All Campuses)
                        </button>
                    </div>
                </div>

               
            </div>
        </div>

        {{-- Left Column: Navy Branding Panel --}}
        <section class="relative hidden min-h-screen overflow-hidden bg-[#192f52] p-12 text-white lg:flex lg:flex-col lg:justify-between">
            <div class="absolute -right-28 -top-20 size-96 rounded-full bg-cyan-300/20 blur-3xl"></div>
            <div class="relative flex items-center gap-3">
                <x-wcc-logo image-class="h-9 w-auto" />
                <div>
                    <p class="text-xl font-bold tracking-tight">HealthSyncAI</p>
                    <p class="text-sm text-blue-100">Clinic workflow, in sync</p>
                </div>
            </div>
            <div class="relative max-w-xl">
                <p class="mb-4 text-sm font-semibold uppercase tracking-[.22em] text-cyan-200">A calmer way to care</p>
                <h1 class="text-5xl font-semibold leading-tight tracking-tight">Your care team, connected.</h1>
                <p class="mt-5 max-w-lg text-lg leading-8 text-blue-100">Secure tools for clinic staff and administrators across Quezon City and Antipolo campuses.</p>
            </div>
            <p class="relative text-sm text-blue-200">Secure access for approved HealthSyncAI accounts</p>
        </section>

        {{-- Right Column: Sign In Card --}}
        <section style="min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 2.5rem 1.5rem; background-color: #f8fafc;">
            <div style="width: 100%; max-width: 460px;">
                <div class="mb-6 lg:hidden" style="display: flex; align-items: center; gap: 0.75rem;">
                    <x-wcc-logo image-class="h-9 w-auto" />
                    <div>
                        <p style="margin: 0; font-size: 1.15rem; font-weight: 800; color: #192f52;">HealthSyncAI</p>
                        <p style="margin: 0; font-size: 0.78rem; color: #64748b;">Clinic workflow, in sync</p>
                    </div>
                </div>

                <div style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 1.5rem; padding: 2.25rem 2.25rem 2rem 2.25rem; box-shadow: 0 20px 40px -15px rgba(15, 23, 42, 0.1);">
                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 0.75rem; margin-bottom: 1rem;">
                        <span style="font-size: 0.72rem; font-weight: 800; letter-spacing: 0.08em; text-transform: uppercase; color: #1d4ed8;">WELCOME BACK</span>
                        <button
                            id="login-campus-switch-btn"
                            type="button"
                            onclick="if(window.clearLoginInputs) window.clearLoginInputs(); window.setLoginCampus('');"
                            style="display: inline-flex; align-items: center; gap: 0.45rem; border-radius: 9999px; border: 1px solid #cbd5e1; background: #f8fafc; padding: 0.35rem 0.85rem; font-size: 0.74rem; font-weight: 700; color: #192f52; cursor: pointer; transition: all 0.18s ease; white-space: nowrap;"
                            onmouseover="this.style.background='#eaf0f8'; this.style.borderColor='#93c5fd';"
                            onmouseout="this.style.background='#f8fafc'; this.style.borderColor='#cbd5e1';"
                        >
                            <span id="login-campus-label">{{ old('login_campus') === 'ALL' ? 'Super Admin (All Campuses)' : (old('login_campus') === 'QC' ? 'Quezon City' : (old('login_campus') === 'Antipolo' ? 'Antipolo' : 'Select Campus')) }}</span>
                            <span style="color: #cbd5e1;">|</span>
                            <span style="color: #2563eb; font-weight: 800;">Switch</span>
                        </button>
                    </div>

                    <h2 style="margin: 0; font-size: 1.75rem; font-weight: 800; letter-spacing: -0.02em; color: #0f172a;">Sign in</h2>
                    <p style="margin: 0.35rem 0 1.6rem 0; font-size: 0.86rem; color: #64748b;">Use your registered email and password.</p>

                    @if (session('status'))
                        <div style="margin-bottom: 1.25rem; border-radius: 0.75rem; border: 1px solid #a7f3d0; background: #ecfdf5; padding: 0.75rem 1rem; font-size: 0.82rem; font-weight: 600; color: #065f46;" role="status">
                            {{ session('status') }}
                        </div>
                    @endif

                    @if ($errors->any())
                        <div
                            id="login-validation-alert"
                            role="alert"
                            style="position: fixed; top: 1.4rem; left: 50%; transform: translateX(-50%); z-index: 9999; background: #fef2f2; color: #991b1b; border: 1.5px solid #fca5a5; border-radius: 0.85rem; padding: 0.78rem 1.25rem; font-size: 0.83rem; font-weight: 700; box-shadow: 0 14px 32px rgba(15, 23, 42, 0.22); max-width: calc(100vw - 2rem); transition: opacity 0.4s ease;"
                        >
                            {{ $errors->first() }}
                        </div>
                        <script>
                            setTimeout(function () {
                                var el = document.getElementById('login-validation-alert');
                                if (el) {
                                    el.style.opacity = '0';
                                    setTimeout(function () { el.remove(); }, 400);
                                }
                            }, 10000);
                        </script>
                    @endif

                    <form method="POST" action="{{ route('login') }}" style="display: flex; flex-direction: column; gap: 1.15rem;">
                        @csrf
                        <input id="login-campus-input" type="hidden" name="login_campus" value="{{ old('login_campus', '') }}">

                        <div>
                            <label for="email" style="display: block; font-size: 0.82rem; font-weight: 700; color: #334155; margin-bottom: 0.4rem;">Email address</label>
                            <input
                                id="email" class="wcc-login-input"
                                name="email"
                                type="email"
                                value="{{ old('email') }}"
                                required
                                autocomplete="username"
                                placeholder="you@example.com"
                                style="width: 100%; box-sizing: border-box; height: 2.85rem; border-radius: 0.75rem; border: 1px solid #cbd5e1; background: #ffffff; padding: 0 0.95rem; font-size: 0.88rem; color: #0f172a; outline: none;"
                            >
                        </div>

                        <div>
                            <div style="display: flex; align-items: center; justify-content: space-between; gap: 0.5rem; margin-bottom: 0.4rem;">
                                <label for="password" style="font-size: 0.82rem; font-weight: 700; color: #334155;">Password</label>
                                <a href="{{ route('password.request') }}" style="font-size: 0.8rem; font-weight: 600; color: #1d4ed8; text-decoration: none;">Forgot password?</a>
                            </div>
                            <div style="position: relative;">
                                <input
                                    id="password" class="wcc-login-input"
                                    name="password"
                                    type="password"
                                    required
                                    autocomplete="current-password"
                                    placeholder="Enter your password"
                                    style="width: 100%; box-sizing: border-box; height: 2.85rem; border-radius: 0.75rem; border: 1px solid #cbd5e1; background: #ffffff; padding: 0 3.8rem 0 0.95rem; font-size: 0.88rem; color: #0f172a; outline: none;"
                                >
                                <button
                                    type="button"
                                    onclick="toggleLoginPassword(this)"
                                    style="position: absolute; top: 50%; right: 0.85rem; transform: translateY(-50%); background: transparent; border: 0; font-size: 0.78rem; font-weight: 700; color: #64748b; cursor: pointer;"
                                >Show</button>
                            </div>
                        </div>

                        <label style="display: inline-flex; align-items: center; gap: 0.55rem; font-size: 0.83rem; color: #475569; cursor: pointer; margin-top: 0.1rem;">
                            <input name="remember" type="checkbox" style="width: 1rem; height: 1rem; border-radius: 0.25rem; border: 1px solid #cbd5e1; accent-color: #192f52;">
                            <span>Remember me</span>
                        </label>

                        <button
                            type="submit"
                            style="width: 100%; height: 2.95rem; margin-top: 0.25rem; border-radius: 0.75rem; border: 0; background-color: #192f52; color: #ffffff; font-size: 0.9rem; font-weight: 700; cursor: pointer; box-shadow: 0 6px 16px rgba(25, 47, 82, 0.22); transition: background-color 0.18s ease;"
                            onmouseover="this.style.backgroundColor='#24416e'"
                            onmouseout="this.style.backgroundColor='#192f52'"
                        >
                            Sign in
                        </button>
                    </form>

                    <p style="margin: 1.5rem 0 0 0; text-align: center; font-size: 0.8rem; color: #64748b;">
                        Need an account? <strong style="color: #334155; font-weight: 700;">Contact your Super Admin.</strong>
                    </p>
                </div>
            </div>
        </section>
    </main>

    <script>
        window.clearLoginInputs = function () {
            var emailEl = document.getElementById('email');
            var passEl = document.getElementById('password');
            var alertEl = document.getElementById('login-validation-alert');
            if (emailEl) emailEl.value = '';
            if (passEl) passEl.value = '';
            if (alertEl) alertEl.style.display = 'none';
        };

        window.setLoginCampus = function (campus) {
            var modal = document.getElementById('login-campus-modal');
            var input = document.getElementById('login-campus-input');
            var label = document.getElementById('login-campus-label');
            var emailEl = document.getElementById('email');
            var passEl = document.getElementById('password');

            if (input) input.value = campus;

            if (!campus) {
                if (emailEl) {
                    emailEl.blur();
                    emailEl.disabled = true;
                }
                if (passEl) {
                    passEl.blur();
                    passEl.disabled = true;
                }
                if (modal) modal.style.display = 'flex';
                if (label) label.textContent = 'Select Campus';
            } else {
                if (modal) modal.style.display = 'none';
                if (label) {
                    label.textContent = campus === 'ALL'
                        ? 'Super Admin (All Campuses)'
                        : (campus === 'QC' ? 'Quezon City' : 'Antipolo');
                }
                if (emailEl) {
                    emailEl.disabled = false;
                    setTimeout(function () { emailEl.focus(); }, 60);
                }
                if (passEl) {
                    passEl.disabled = false;
                }
            }
        };

        window.toggleLoginPassword = function (btn) {
            var pwd = document.getElementById('password');
            if (!pwd) return;
            var isHidden = pwd.type === 'password';
            pwd.type = isHidden ? 'text' : 'password';
            btn.textContent = isHidden ? 'Hide' : 'Show';
        };

        document.querySelectorAll('#login-campus-modal button').forEach(function (btn) {
            btn.addEventListener('click', function () {
                window.clearLoginInputs();
            });
        });

        (function initLoginCampus() {
            var input = document.getElementById('login-campus-input');
            if (input) {
                window.setLoginCampus(input.value);
            }
            var alertEl = document.getElementById('login-validation-alert');
            if (alertEl) {
                setTimeout(function () {
                    alertEl.style.opacity = '0';
                    setTimeout(function () { alertEl.remove(); }, 400);
                }, 10000);
            }
        })();
    </script>
</x-guest-layout>