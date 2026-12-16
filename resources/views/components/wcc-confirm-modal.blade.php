{{-- Global WCC Action Confirmation Modal --}}
<div
    x-data="{
        open: false,
        title: 'Confirm Action',
        message: '',
        type: 'primary',
        requireCampus: false,
        selectedCampus: 'QC',
        actionFn: null,
        executeAction() {
            if (this.actionFn) {
                this.requireCampus ? this.actionFn(this.selectedCampus) : this.actionFn();
            }
            this.open = false;
        }
    }"
    x-on:open-action-confirm.window="
        title = $event.detail.title || 'Confirm Action';
        message = $event.detail.message || '';
        type = $event.detail.type || 'primary';
        requireCampus = Boolean($event.detail.requireCampus);
        selectedCampus = $event.detail.defaultCampus || 'QC';
        actionFn = $event.detail.run;
        open = true;
    "
    x-on:keydown.escape.window="open = false"
    x-show="open"
    x-cloak
    style="display: none; position: fixed; inset: 0; z-index: 9999; background-color: rgba(16, 42, 86, 0.35); backdrop-filter: blur(3px);"
>
    <div style="display: flex; align-items: center; justify-content: center; min-height: 100vh; width: 100%; padding: 16px;">
        <div
            x-show="open"
            x-transition.opacity.duration.150ms
            x-on:click.outside="open = false"
            style="width: 100%; max-width: 420px; border-radius: 16px; overflow: hidden; background-color: #ffffff; border: 1px solid #dbeafe; box-shadow: 0 20px 45px -12px rgba(16, 42, 86, 0.2);"
        >
            {{-- Simple Light WCC Header --}}
            <div
                :style="(type === 'danger'
                    ? 'background-color: #fef2f2; border-bottom: 1px solid #fecaca;'
                    : 'background-color: #eff6ff; border-bottom: 1px solid #dbeafe;')
                    + ' padding: 18px 24px; text-align: center;'"
            >
                <h3
                    x-text="title"
                    :style="(type === 'danger' ? 'color: #991b1b;' : 'color: #102a56;') + ' margin: 0; font-size: 18px; font-weight: 700; text-align: center;'"
                ></h3>
            </div>

            {{-- Body --}}
            <div style="padding: 22px 24px 24px 24px; background-color: #ffffff;">
                <p x-text="message" style="margin: 0; text-align: center; font-size: 14px; line-height: 1.55; font-weight: 500; color: #1e293b;"></p>

                {{-- Campus Picker (Shown when switching from Super Admin / All Campuses) --}}
                <div x-show="requireCampus" style="margin-top: 16px; padding: 14px; border-radius: 12px; background-color: #f8fafc; border: 1px solid #e2e8f0;">
                    <label style="display: block; font-size: 12px; font-weight: 700; color: #102a56; margin-bottom: 10px; text-align: center;">
                        Select Assigned Campus <span style="color: #dc2626;">*</span>
                    </label>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                        <button
                            type="button"
                            x-on:click="selectedCampus = 'QC'"
                            :style="(selectedCampus === 'QC'
                                ? 'background-color: #dbeafe; border: 1.5px solid #2563eb; color: #102a56; font-weight: 700; box-shadow: 0 1px 2px rgba(37, 99, 235, 0.12);'
                                : 'background-color: #ffffff; border: 1px solid #cbd5e1; color: #475569; font-weight: 600;')
                                + ' display: inline-flex; align-items: center; justify-content: center; border-radius: 10px; padding: 10px 12px; font-size: 13px; cursor: pointer; transition: all 0.15s ease;'"
                        >
                            Quezon City (QC)
                        </button>
                        <button
                            type="button"
                            x-on:click="selectedCampus = 'ANTIPOLO'"
                            :style="(selectedCampus === 'ANTIPOLO'
                                ? 'background-color: #fef9c3; border: 1.5px solid #eab308; color: #854d0e; font-weight: 700; box-shadow: 0 1px 2px rgba(234, 179, 8, 0.15);'
                                : 'background-color: #ffffff; border: 1px solid #cbd5e1; color: #475569; font-weight: 600;')
                                + ' display: inline-flex; align-items: center; justify-content: center; border-radius: 10px; padding: 10px 12px; font-size: 13px; cursor: pointer; transition: all 0.15s ease;'"
                        >
                            Antipolo
                        </button>
                    </div>
                </div>

                <div style="margin-top: 22px; display: flex; align-items: center; justify-content: center; gap: 10px;">
                    <button
                        type="button"
                        x-on:click="open = false"
                        style="display: inline-flex; align-items: center; justify-content: center; border-radius: 10px; border: 1px solid #cbd5e1; background-color: #ffffff; padding: 9px 20px; font-size: 13px; font-weight: 600; color: #475569; cursor: pointer;"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        x-on:click="executeAction()"
                        :style="(type === 'danger'
                            ? 'background-color: #fee2e2; color: #b91c1c; border: 1px solid #fca5a5;'
                            : 'background-color: #dbeafe; color: #102a56; border: 1px solid #93c5fd;')
                            + ' display: inline-flex; align-items: center; justify-content: center; border-radius: 10px; padding: 9px 24px; font-size: 13px; font-weight: 700; cursor: pointer;'"
                    >
                        Confirm
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
