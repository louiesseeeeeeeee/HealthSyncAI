<div class="healthsync-dashboard patient-identities-workspace">
    @include('livewire.partials.clinical-navigation', ['active' => 'identity-tracker'])

    <main class="main-content">
        @include('livewire.partials.workspace-topbar', ['section' => 'Clinic / Student identities'])

        <div class="page-heading">
            <div>
                <h2>College student identities</h2>
                <p>Maintain a searchable official college student directory for clinic registration and follow-up.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                @if (auth()->user()?->isAdmin())
                    <a href="{{ route('patient-identities.import') }}" class="small-outline-button">Import student CSV / XLSX</a>
                @endif
                <button type="button" wire:click="openForm" class="primary-button">+ Add student</button>
            </div>
        </div>


    @include('livewire.partials.ai-category-overview', [
            'title' => 'Official College Student Directory & Auto-Linking',
            'summary' => 'Here is where Clinic Staff register, search, and maintain the official college student directory. Whenever a student checks in or books an appointment using their Student ID or name, their visit automatically links to their official record here.',
            'details' => 'Directory count: ' . $identities->total()
    . ' official student records registered.',
        ])

        @if (session()->has('status'))<div x-data="{ show: true }" x-init="setTimeout(() => show = false, 4000)" x-show="show" x-transition.opacity.duration.300ms><div wire:key="status-{{ md5((string) session('status') . microtime(true)) }}" x-data="{ show: true }" x-init="setTimeout(() => show = false, 4000)" x-show="show" x-transition.opacity.duration.300ms><p class="clinical-notice" role="status">{{ session('status') }}</p></div></div>
        @endif

        @if ($showForm)
            <section id="add-form-container" x-init="$nextTick(() => { $el.scrollIntoView({ behavior: 'smooth', block: 'center' }); $el.style.transition = 'box-shadow 0.35s ease, border-color 0.35s ease'; $el.style.boxShadow = '0 0 0 0 4px rgba(37, 99, 235, 0.35)'; $el.style.borderColor = '#2563eb'; setTimeout(() => { $el.style.boxShadow = ''; $el.style.borderColor = '#dbeafe'; }, 1800); })" @scroll-to-identity-editor.window="$nextTick(() => { $el.scrollIntoView({ behavior: 'smooth', block: 'center' }); $el.style.transition = 'box-shadow 0.35s ease, border-color 0.35s ease'; $el.style.boxShadow = '0 0 0 0 4px rgba(37, 99, 235, 0.35)'; $el.style.borderColor = '#2563eb'; setTimeout(() => { $el.style.boxShadow = ''; $el.style.borderColor = '#dbeafe'; }, 1800); })" class="directory-panel clinical-form-panel" style="overflow: visible !important; position: relative; z-index: 40; background: linear-gradient(180deg, #ffffff 0%, #fbfdff 100%); border: 1.5px solid #dbeafe; border-radius: 1.15rem; box-shadow: 0 12px 32px -8px rgba(25, 47, 82, 0.08); padding: 1.45rem 1.55rem;">
                <div class="panel-heading">
                    <div>
                        <strong>{{ $editingIdentityId ? 'Edit student identity' : 'Register college student identity' }}</strong>
                        <small>Official student records automatically match incoming clinic check-ins by Student ID or Name.</small>
                    
                </div>

                <form class="clinical-form" wire:submit="saveIdentity">
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 1rem; margin-top: 0.75rem;">
                <div style="display: flex; flex-direction: column; gap: 0.35rem;">
                    <label style="font-size: 0.78rem; font-weight: 700; color: #192f52;">Student ID <span style="color: #dc2626;">*</span></label>
                    <input type="text" wire:model="schoolId" placeholder="e.g., {{ strtolower((string) auth()->user()?->campus) === 'antipolo' ? '20-AC00000' : '20-QC00000' }}" required style="width: 100%; height: 2.7rem; border: 1.5px solid #cbd5e1; border-radius: 0.7rem; padding: 0 0.9rem; font-size: 0.84rem; color: #0f172a; background: #ffffff; box-shadow: inset 0 1px 2px rgba(15, 23, 42, 0.03); transition: border-color 0.15s ease, box-shadow 0.15s ease;">
                    @error('schoolId') <small class="clinical-error" style="color: #dc2626; font-size: 0.73rem;">{{ $message }}</small> @enderror
                </div>

                <div style="display: flex; flex-direction: column; gap: 0.35rem;">
                    <label style="font-size: 0.78rem; font-weight: 700; color: #192f52;">First Name <span style="color: #dc2626;">*</span></label>
                    <input type="text" wire:model="firstName" placeholder="e.g., Juan" required style="width: 100%; height: 2.7rem; border: 1.5px solid #cbd5e1; border-radius: 0.7rem; padding: 0 0.9rem; font-size: 0.84rem; color: #0f172a; background: #ffffff; box-shadow: inset 0 1px 2px rgba(15, 23, 42, 0.03); transition: border-color 0.15s ease, box-shadow 0.15s ease;">
                    @error('firstName') <small class="clinical-error" style="color: #dc2626; font-size: 0.73rem;">{{ $message }}</small> @enderror
                </div>

                <div style="display: flex; flex-direction: column; gap: 0.35rem;">
                    <label style="font-size: 0.78rem; font-weight: 700; color: #192f52;">Middle Name</label>
                    <input type="text" wire:model="middleName" placeholder="Optional" style="width: 100%; height: 2.7rem; border: 1.5px solid #cbd5e1; border-radius: 0.7rem; padding: 0 0.9rem; font-size: 0.84rem; color: #0f172a; background: #ffffff; box-shadow: inset 0 1px 2px rgba(15, 23, 42, 0.03); transition: border-color 0.15s ease, box-shadow 0.15s ease;">
                    @error('middleName') <small class="clinical-error" style="color: #dc2626; font-size: 0.73rem;">{{ $message }}</small> @enderror
                </div>

                <div style="display: flex; flex-direction: column; gap: 0.35rem;">
                    <label style="font-size: 0.78rem; font-weight: 700; color: #192f52;">Last Name <span style="color: #dc2626;">*</span></label>
                    <input type="text" wire:model="lastName" placeholder="e.g., Dela Cruz" required style="width: 100%; height: 2.7rem; border: 1.5px solid #cbd5e1; border-radius: 0.7rem; padding: 0 0.9rem; font-size: 0.84rem; color: #0f172a; background: #ffffff; box-shadow: inset 0 1px 2px rgba(15, 23, 42, 0.03); transition: border-color 0.15s ease, box-shadow 0.15s ease;">
                    @error('lastName') <small class="clinical-error" style="color: #dc2626; font-size: 0.73rem;">{{ $message }}</small> @enderror
                </div>

                <div style="display: flex; flex-direction: column; gap: 0.35rem;">
                    <label style="font-size: 0.78rem; font-weight: 700; color: #192f52;">Date of Birth</label>
                    <input type="date" wire:model="dateOfBirth" style="width: 100%; height: 2.7rem; border: 1.5px solid #cbd5e1; border-radius: 0.7rem; padding: 0 0.9rem; font-size: 0.84rem; color: #0f172a; background: #ffffff; box-shadow: inset 0 1px 2px rgba(15, 23, 42, 0.03); transition: border-color 0.15s ease, box-shadow 0.15s ease;">
                    @error('dateOfBirth') <small class="clinical-error" style="color: #dc2626; font-size: 0.73rem;">{{ $message }}</small> @enderror
                </div>

                <div style="display: flex; flex-direction: column; gap: 0.35rem;">
                    <label style="font-size: 0.78rem; font-weight: 700; color: #192f52;">College Program / Course</label>
                    <div
                    x-data="{
                        open: false,
                        selected: @entangle('program'),
                        groups: @js(strtolower(trim((string) (auth()->user()?->campus ?? 'qc'))) === 'antipolo' ? [
                        ['label' => 'Business & Accountancy', 'items' => ['Bachelor of Science in Accountancy (BSA)', 'Bachelor of Science in Business Administration (BSBA)', 'Bachelor of Science in Real Estate Management (BSREM)']],
                        ['label' => 'Computing & Technology', 'items' => ['Bachelor of Science in Information Technology (BSIT)', 'Bachelor of Science in Entertainment and Multimedia Computing (BSEMC)']],
                        ['label' => 'Hospitality & Tourism', 'items' => ['Bachelor of Science in Hospitality Management (BSHM)', 'Bachelor of Science in Tourism Management (BSTM)']],
                        ['label' => 'Health, Criminology & Communication', 'items' => ['Bachelor of Science in Nursing (BSN)', 'Bachelor of Science in Criminology (BSCrim)', 'Bachelor of Arts in Communication (BA Comm)']],
                    ] : [
                        ['label' => 'Allied Health & Sciences', 'items' => ['Bachelor of Science in Nursing (BSN)', 'Bachelor of Science in Medical Technology / Medical Laboratory Science (BSMT / BSMLS)', 'Bachelor of Science in Radiologic Technology (BSRT)', 'Bachelor of Science in Physical Therapy (BSPT)', 'Bachelor of Science in Pharmacy (BSP)', 'Bachelor of Science in Nutrition and Dietetics (BSND)', 'Bachelor of Science in Psychology (BS Psych)', 'Bachelor of Science in Biology (BS Bio)']],
                        ['label' => 'Tourism & Hospitality', 'items' => ['Bachelor of Science in Tourism Management (BSTM)', 'Bachelor of Science in Hospitality Management (BSHM)']],
                        ['label' => 'Business, Technology & Public Administration', 'items' => ['Bachelor of Science in Information Technology (BSIT)', 'Bachelor of Science in Business Administration (BSBA)', 'Bachelor of Science in Real Estate Management (BSREM)', 'Bachelor of Public Administration (BPA)']],
                    ]),
                    get filteredGroups() {
                            const q = (this.selected || '').trim().toLowerCase();
                            const allItems = this.groups.flatMap(g => g.items);
                            if (!q || allItems.some(i => i.toLowerCase() === q)) return this.groups;
                            return this.groups
                                .map(g => ({ label: g.label, items: g.items.filter(i => i.toLowerCase().includes(q)) }))
                                .filter(g => g.items.length > 0);
                        }
                    }"
                    @click.outside="open = false"
                    style="position: relative; width: 100%;"
                >
                    <div style="position: relative; display: flex; align-items: center;">
                        <input
                            type="text"
                            x-model="selected"
                            @focus="open = true"
                            @input="open = true"
                            placeholder="Type or select program (e.g., BSN, BSIT)..."
                            autocomplete="off"
                            style="width: 100%; height: 2.65rem; border: 1.5px solid #cbd5e1; border-radius: 0.65rem; padding: 0 2.1rem 0 0.85rem; font-size: 0.84rem; color: #0f172a; background: #f8fafc;"
                        >
                        <button type="button" class="hs-clean-filter-btn" :class="sel ? 'is-active' : ''" @click="open = !open">▾</button>
                    </div>

                    <div
                        x-show="open"
                        x-cloak
                        style="position: absolute; left: 0; width: 720px; max-width: 94vw; top: calc(100% + 6px); background: #ffffff; border: 1.5px solid #cbd5e1; border-radius: 0.85rem; box-shadow: 0 18px 40px rgba(15, 23, 42, 0.18); z-index: 9995; overflow: hidden;"
                    >
                        <div style="max-height: 240px; overflow-y: auto; overscroll-behavior: contain; padding: 0.45rem;">
                            <template x-for="group in filteredGroups" :key="group.label">
                                <div style="margin-bottom: 0.4rem;">
                                    <div style="padding: 0.3rem 0.65rem; font-size: 0.66rem; font-weight: 800; letter-spacing: 0.05em; text-transform: uppercase; text-align: left; color: #0369a1; background: #f0f9ff; border-radius: 0.4rem; margin-bottom: 0.2rem;" x-text="group.label"></div>
                                    <template x-for="item in group.items" :key="item">
                                        <button
                                            type="button"
                                            @click="selected = item; open = false;"
                                            style="width: 100% !important; box-sizing: border-box; text-align: left !important; padding: 0.52rem 0.75rem !important; border: 0 !important; border-radius: 0.5rem !important; font-size: 0.81rem !important; cursor: pointer; display: flex !important; align-items: center !important; justify-content: space-between !important; gap: 0.75rem !important; transition: background 0.12s ease;"
                                            :style="selected === item ? 'background: transparent; color: #0c4a6e; font-weight: 700;' : 'background: transparent; color: #1e293b; font-weight: 500;'"
                                            onmouseover="if(this.style.fontWeight !== '700') this.style.background='#f8fafc';"
                                            onmouseout="if(this.style.fontWeight !== '700') this.style.background='transparent';"
                                        >
                                            <span class="hs-filter-label" x-text="item"></span>
                                            <span x-show="selected === item" style="color: #0284c7; font-weight: 800; flex-shrink: 0;">✓</span>
                                        </button>
                                    </template>
                                </div>
                            </template>
                            <div x-show="filteredGroups.length === 0" style="padding: 0.7rem; text-align: left; font-size: 0.78rem; color: #64748b;">
                                No preset match — press Save to use your typed course.
                            </div>
                        </div>
                    </div>
                </div>
                </div>

<div style="display: flex; flex-direction: column; gap: 0.35rem;">
    <label style="font-size: 0.78rem; font-weight: 700; color: #192f52;">Year Level (Optional)</label>
    <div x-data="{ open: false, selected: @entangle('yearLevel'), levels: @js($yearLevels ?? ['1st Year', '2nd Year', '3rd Year', '4th Year', '5th Year']) }" @click.outside="open = false" style="position: relative; width: 100%;">
        <div style="position: relative; display: flex; align-items: center;">
            <input type="text" x-model="selected" @focus="open = true" readonly placeholder="Select Year Level" style="width: 100%; height: 2.65rem; border: 1.5px solid #cbd5e1; border-radius: 0.65rem; padding: 0 2.1rem 0 0.85rem; font-size: 0.84rem; color: #0f172a; background: #f8fafc; cursor: pointer;">
            <button type="button" class="hs-clean-filter-btn" :class="sel ? 'is-active' : ''" @click="open = !open">▾</button>
        </div>
        <div x-show="open" x-cloak style="position: absolute; left: 0; right: 0; top: calc(100% + 6px); background: #ffffff; border: 1.5px solid #cbd5e1; border-radius: 0.85rem; box-shadow: 0 18px 40px rgba(15, 23, 42, 0.18); z-index: 9995; overflow: hidden; padding: 0.45rem;">
            <div style="margin-bottom: 0.15rem;"><button type="button" @click="selected = ''; open = false;" style="width: 100%; text-align: left !important; padding: 0.48rem 0.65rem; border: 0; border-radius: 0.45rem; font-size: 0.8rem; cursor: pointer; display: block; color: #64748b; background: transparent;">None / Optional</button></div>
            <template x-for="lvl in levels" :key="lvl">
                <div style="margin-bottom: 0.15rem;"><button type="button" @click="selected = lvl; open = false;" style="width: 100% !important; box-sizing: border-box !important; text-align: left !important; padding: 0.5rem 0.75rem !important; border: 0 !important; border-radius: 0.45rem !important; font-size: 0.8rem !important; cursor: pointer; display: flex !important; align-items: center !important; justify-content: space-between !important;" :style="selected === lvl ? 'background: transparent; color: #0c4a6e; font-weight: 700;' : 'background: transparent; color: #1e293b; font-weight: 500;'"><span class="hs-filter-label" x-text="lvl"></span><span x-show="selected === lvl" style="color: #0284c7; font-weight: 800; flex-shrink: 0 !important; margin-left: auto !important;">✓</span></button></div>
            </template>
        </div>
    </div>
    @error("yearLevel") <small class="clinical-error" style="color: #dc2626; font-size: 0.73rem;">{{ $message }}</small> @enderror
</div>

                
            </div>

            <div class="clinical-form-actions" style="display: flex; align-items: center; gap: 0.65rem; margin-top: 1.25rem; padding-top: 1rem; border-top: 1px solid #e2e8f0;">
                        <button type="submit" class="primary-button">
                            {{ $editingIdentityId ? 'Save changes' : 'Save student identity' }}
                        </button>
                        <button type="button" wire:click="cancelForm" class="small-outline-button" style="background-color: #fee2e2; border-color: #fca5a5; color: #b91c1c; font-weight: 700;">Cancel</button>
                    </div>
                </form>
            </section>
        @endif

        
        
        <section class="directory-panel" style="overflow: visible !important;">
            <div class="panel-heading">
                <div>
                    <strong>College student directory</strong>
                    <small>Incoming student check-ins automatically link to matching records here on every visit.</small>
                </div>
                <span class="record-count">{{ $identities->total() }} {{ \Illuminate\Support\Str::plural('student', $identities->total()) }}</span>
            </div>
<style>
.patient-search-row .hs-clean-filter-btn {
    all: unset !important;
    box-sizing: border-box !important;
    display: flex !important;
    flex-direction: row !important;
    flex-wrap: nowrap !important;
    align-items: center !important;
    justify-content: space-between !important;
    gap: 0.5rem !important;
    width: 100% !important;
    height: 2.65rem !important;
    min-height: 2.65rem !important;
    max-height: 2.65rem !important;
    padding: 0 0.85rem !important;
    border: 1.5px solid #cbd5e1 !important;
    border-radius: 0.65rem !important;
    background-color: #ffffff !important;
    color: #1e293b !important;
    font-size: 0.82rem !important;
    font-weight: 600 !important;
    line-height: 1 !important;
    cursor: pointer !important;
    transition: border-color 0.15s ease, background-color 0.15s ease !important;
}
.patient-search-row .hs-clean-filter-btn:hover {
    border-color: #94a3b8 !important;
}
.patient-search-row .hs-clean-filter-btn.is-active {
    border-color: #0284c7 !important;
    background-color: #f0f9ff !important;
    color: #0284c7 !important;
    font-weight: 700 !important;
}
.patient-search-row .hs-clean-filter-btn .hs-filter-label {
    display: block !important;
    flex: 1 1 auto !important;
    min-width: 0 !important;
    overflow: hidden !important;
    text-overflow: ellipsis !important;
    white-space: nowrap !important;
    text-align: left !important;
}
.patient-search-row .hs-clean-filter-btn .hs-filter-caret {
    display: inline-block !important;
    flex: 0 0 auto !important;
    font-size: 0.75rem !important;
    color: #64748b !important;
    line-height: 1 !important;
}
</style>
<div class="patient-search-row" style="background: #ffffff; border-bottom: 1px solid #e2e8f0; padding: 0.9rem 1.35rem; background: #f8fafc; display: grid; grid-template-columns: minmax(220px, 1.4fr) minmax(210px, 1fr) minmax(165px, 0.8fr) minmax(220px, 1fr); align-items: center; gap: 0.75rem;  ">
        <div style="position: relative; width: 100%; min-width: 0;">
            <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search student name or ID..." aria-label="Search student name or ID" style="width: 100%; height: 2.65rem; padding: 0 0.85rem; border: 1.5px solid #cbd5e1; border-radius: 0.65rem; font-size: 0.82rem; color: #0f172a; background: #ffffff;" />
        </div>
    
    <div x-data="{ open: false, sel: @entangle('programFilter').live, items: @js(strtolower(trim((string) (auth()->user()?->campus ?? 'qc'))) === 'antipolo' ? ['Bachelor of Science in Accountancy (BSA)','Bachelor of Science in Business Administration (BSBA)','Bachelor of Science in Real Estate Management (BSREM)','Bachelor of Science in Information Technology (BSIT)','Bachelor of Science in Entertainment and Multimedia Computing (BSEMC)','Bachelor of Science in Hospitality Management (BSHM)','Bachelor of Science in Tourism Management (BSTM)','Bachelor of Science in Nursing (BSN)','Bachelor of Science in Criminology (BSCrim)','Bachelor of Arts in Communication (BA Comm)'] : ['Bachelor of Science in Nursing (BSN)','Bachelor of Science in Medical Technology / Medical Laboratory Science (BSMT / BSMLS)','Bachelor of Science in Radiologic Technology (BSRT)','Bachelor of Science in Physical Therapy (BSPT)','Bachelor of Science in Pharmacy (BSP)','Bachelor of Science in Nutrition and Dietetics (BSND)','Bachelor of Science in Psychology (BS Psych)','Bachelor of Science in Biology (BS Bio)','Bachelor of Science in Tourism Management (BSTM)','Bachelor of Science in Hospitality Management (BSHM)','Bachelor of Science in Information Technology (BSIT)','Bachelor of Science in Business Administration (BSBA)','Bachelor of Science in Real Estate Management (BSREM)','Bachelor of Public Administration (BPA)']) }" @click.outside="open = false" style="position: relative; width: 100%; min-width: 0;">
        <button type="button" class="hs-clean-filter-btn" :class="sel ? 'is-active' : ''" @click="open = !open">
            <span class="hs-filter-label" x-text="sel ? (sel.includes('(') ? sel.split('(')[1].replace(')', '') : sel) : 'All Programs / Courses'"></span>
            <span class="hs-filter-caret">▾</span>
        </button>
        <div x-show="open" x-cloak style="position: absolute; left: 0; width: 720px; max-width: 94vw; top: calc(100% + 6px); background: #fff; border: 1.5px solid #cbd5e1; border-radius: 0.85rem;  z-index: 9995; padding: 0.4rem; max-height: 240px; overflow-y: auto;">
            <div style="display: block; width: 100%; "><button type="button" @click="sel = ''; open = false;" style="width: 100% !important; text-align: left !important; padding: 0.48rem 0.75rem !important; border: 0 !important; border-radius: 0.45rem !important; font-size: 0.8rem !important; cursor: pointer; display: flex !important; justify-content: flex-start !important; color: #0369a1 !important; font-weight: 700 !important; background: #f0f9ff !important;">All Programs / Courses</button></div>
            <template x-for="p in items" :key="p"><div style="display: block; width: 100%; "><button type="button" @click="sel = p; open = false;" style="width: 100% !important; text-align: left !important; padding: 0.48rem 0.75rem !important; border: 0 !important; border-radius: 0.45rem !important; font-size: 0.8rem !important; cursor: pointer; display: flex !important; align-items: center !important; justify-content: space-between !important;" :style="sel === p ? 'background: transparent; color: #0c4a6e; font-weight: 700;' : 'background: transparent; color: #1e293b; font-weight: 500;'"><span class="hs-filter-label" x-text="p"></span><span x-show="sel === p" style="color: #0284c7; font-weight: 800; flex-shrink: 0 !important; margin-left: auto !important;">✓</span></button></div></template>
        </div>
    </div>
    <div x-data="{ open: false, sel: @entangle('yearLevelFilter').live, items: @js($yearLevels ?? ['1st Year','2nd Year','3rd Year','4th Year','5th Year']) }" @click.outside="open = false" style="position: relative; width: 100%; min-width: 0;">
        <button type="button" class="hs-clean-filter-btn" :class="sel ? 'is-active' : ''" @click="open = !open">
            <span class="hs-filter-label" x-text="sel || 'All Year Levels'"></span>
            <span class="hs-filter-caret">▾</span>
        </button>
        <div x-show="open" x-cloak style="position: absolute; left: 0; right: 0; top: calc(100% + 6px); background: #fff; border: 1.5px solid #cbd5e1; border-radius: 0.85rem;  z-index: 9995; padding: 0.4rem;">
            <div style="display: block; width: 100%; "><button type="button" @click="sel = ''; open = false;" style="width: 100% !important; text-align: left !important; padding: 0.48rem 0.75rem !important; border: 0 !important; border-radius: 0.45rem !important; font-size: 0.8rem !important; cursor: pointer; display: flex !important; justify-content: flex-start !important; color: #0369a1 !important; font-weight: 700 !important; background: #f0f9ff !important;">All Year Levels</button></div>
            <template x-for="l in items" :key="l"><div style="display: block; width: 100%;"><button type="button" @click="sel = l; open = false;" style="width: 100% !important; min-width: 100% !important; box-sizing: border-box !important; text-align: left !important; padding: 0.48rem 0.75rem !important; border: 0 !important; border-radius: 0.45rem !important; font-size: 0.8rem !important; cursor: pointer; display: flex !important; align-items: center !important; justify-content: space-between !important;" :style="sel === l ? 'background: transparent; color: #0c4a6e; font-weight: 700;' : 'background: transparent; color: #1e293b; font-weight: 500;'"><span class="hs-filter-label" x-text="l"></span><span x-show="sel === l" style="color: #0284c7; font-weight: 800; flex-shrink: 0 !important; margin-left: auto !important;">✓</span></button></div></template>
        </div>
    </div>
        <select wire:model.live="sortBy" aria-label="Sort student identities" style="width: 100%; height: 2.65rem; padding: 0 0.85rem; border: 1.5px solid #cbd5e1; border-radius: 0.65rem; font-size: 0.82rem; font-weight: 600; color: #1e293b; background: #ffffff; cursor: pointer;">
            <option value="name_asc">Arrange by: Alphabetical (A – Z)</option>
        <option value="name_desc">Arrange by: Alphabetical (Z – A)</option>
        <option value="newest">Arrange by: Date Added (Newest First)</option>
        <option value="oldest">Arrange by: Date Added (Oldest First)</option>
        <option value="school_id_asc">Arrange by: Student ID</option>
    </select>
</div>

        

            @if (auth()->user()?->isAdmin())
                <div class="mx-4 mt-3 mb-2 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3" aria-label="Bulk student selection actions">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="rounded-md bg-blue-100 px-2.5 py-1 text-xs font-semibold text-blue-900">
                            {{ count($selectedIdentityIds ?? []) }} selected
                        </span>
                        <button type="button" wire:click="selectVisibleIdentities" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100">
                            Select this page
                        </button>
                        <button type="button" wire:click="selectAllMatchingIdentities" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100">
                            Select all ({{ $identities->total() }})
                        </button>
                        @if (count($selectedIdentityIds ?? []) > 0)
                            <button type="button" wire:click="clearSelectedIdentities" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-600 hover:bg-slate-100">
                                Clear selection
                            </button>
                        @endif
                    </div>

                    <button type="button" x-on:click.prevent="$dispatch('open-action-confirm', { title: 'Confirm Deletion', message: 'Permanently delete ' + {{ count($selectedIdentityIds ?? []) }} + ' selected student record(s)? Records linked to patient charts will be protected.', type: 'danger', run: () => $wire.deleteSelectedIdentities() })" @disabled(count($selectedIdentityIds ?? []) === 0) style="{{ count($selectedIdentityIds ?? []) > 0 ? 'background-color: #dc2626; color: #ffffff; border: 1px solid #b91c1c;' : 'background-color: #e2e8f0; color: #64748b; border: 1px solid #cbd5e1; cursor: not-allowed;' }}" class="rounded-lg px-3.5 py-1.5 text-xs font-semibold shadow-sm">
                        Delete Selected ({{ count($selectedIdentityIds ?? []) }})
                    </button>
                </div>

                @error('selectedIdentityIds')
                    <p class="clinical-notice" role="alert">{{ $message }}</p>
                @enderror
            @endif

            <div class="table-scroll" role="region" aria-label="Scrollable college student identities table" tabindex="0">
                <table class="health-table">
                    <thead>
                        <tr>
                            @if (auth()->user()?->isAdmin())
                                <th class="w-10"><span class="sr-only">Select</span></th>
                            @endif
                            <th>Student Name</th>
                            <th>Student ID</th>
                            <th>College Program & Year</th>
                            <th>Patient Record</th>
                            <th>Updated</th>
                            <th><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($identities as $identity)
                            <tr wire:key="patient-identity-{{ $identity->id }}">
                                @if (auth()->user()?->isAdmin())
                                    <td data-label="Select">
                                        <input type="checkbox" wire:model.live="selectedIdentityIds" value="{{ $identity->id }}" aria-label="Select {{ $identity->last_name }}, {{ $identity->first_name }}" class="h-4 w-4 rounded border-slate-300 text-blue-700 focus:ring-blue-600">
                                    </td>
                                @endif
                                <td data-label="Student Name">
                                    <strong>{{ $identity->last_name }}, {{ $identity->first_name }}</strong>
                                    @if ($identity->middle_name)
                                        <small class="block">{{ $identity->middle_name }}</small>
                                    @endif
                                    <small class="block">{{ $identity->date_of_birth?->format('M d, Y') ?: 'Birth date not recorded' }}</small>
                                </td>
                                <td data-label="Student ID">
                                    <strong>{{ $identity->school_id ?: '—' }}</strong>
                                </td>
                                <td data-label="College Program & Year">
                                    {{ $identity->program ?: 'Program not recorded' }}
                                    @if ($identity->year_level)
                                        <small class="block">{{ $identity->year_level }}</small>
                                    @endif
                                </td>
                                <td data-label="Patient Record">
                                    @if ($identity->patient)
                                        <a class="text-blue-700 underline" href="{{ route('patients', ['patient' => ($identity->patient)?->id ?? $identity->patient]) }}">
                                            {{ $identity->patient->patient_number }}
                                        </a>
                                    @else
                                        <span class="muted-cell">Auto-links on check-in</span>
                                    @endif
                                </td>
                                <td data-label="Updated">
                                    {{ \App\Support\ClinicTime::formatSystemTimestamp($identity->updated_at, 'M d, Y') }}
                                </td>
                                <td data-label="Actions">
                                    <button type="button" wire:click="editIdentity({{ $identity->id }})" x-on:click="let tries = 0; const timer = setInterval(() => { tries++; const el = document.getElementById('add-form-container'); if (el) { window.dispatchEvent(new CustomEvent('scroll-to-identity-editor')); clearInterval(timer); } else if (tries > 25) { clearInterval(timer); } }, 60);" class="small-outline-button">Edit</button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ auth()->user()?->isAdmin() ? 7 : 6 }}">No college student records match this search.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @include('livewire.partials.clean-pagination', ['paginator' => $identities, 'label' => 'students'])
        </section>
    </main>
</div>