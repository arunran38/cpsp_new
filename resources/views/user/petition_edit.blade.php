@extends(auth()->user()->canAccess('access admin dashboard') && !session('is_impersonating_seat') ? 'layouts.admin' : 'layouts.user')
@section('container_width', 'max-w-full')

@section('content')
    @php
        $unitsList = $units ?? \App\Models\Unit::orderBy('unit_name')->get();
        $draftData = isset($draft) && $draft ? $draft->form_data : null;
        $draftStep = isset($draft) && $draft ? $draft->step : null;
        $draftSavedAt = isset($draft) && $draft ? $draft->updated_at->format('d M, Y h:i A') : null;
    @endphp
    <div class="space-y-6" x-data="petitionForm()" @open-return-modal.window="showReturnModal = true">
        <!-- Premium Header Section -->
        <div
            class="relative overflow-hidden rounded-2xl bg-gradient-to-r from-[#1e293b] to-[#0f172a] border border-slate-700/50 shadow-lg mb-6 mt-2">
            <div class="absolute top-0 right-0 -translate-y-12 translate-x-1/3">
                <div class="w-72 h-72 bg-indigo-500/20 rounded-full blur-[60px]"></div>
            </div>
            <div class="absolute bottom-0 left-0 translate-y-1/3 -translate-x-1/3">
                <div class="w-72 h-72 bg-teal-500/20 rounded-full blur-[60px]"></div>
            </div>

            <div class="relative px-6 py-6 sm:px-8 flex flex-col sm:flex-row items-center justify-between gap-4 z-10">
                <div class="text-center sm:text-left z-10">
                    <h1 class="text-2xl sm:text-3xl font-black text-white tracking-tight mb-1">
                        Edit Petition
                    </h1>
                    <p class="text-slate-300 font-medium max-w-2xl text-sm">
                        Ref No: {{ $petition->receipt_no }}
                    </p>
                </div>

                <div class="flex flex-wrap items-center justify-center sm:justify-end gap-3 z-10">
                    <!-- Auto-save status -->
                    <div x-show="isSavingDraft"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-amber-500/10 border border-amber-400/30 text-amber-300 text-xs font-semibold backdrop-blur-sm shadow-sm"
                        style="display: none;">
                        <i data-lucide="loader-2" class="w-3.5 h-3.5 animate-spin"></i>
                        <span>Saving draft...</span>
                    </div>
                    <div x-show="!isSavingDraft && lastSavedText"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-emerald-500/10 border border-emerald-400/30 text-emerald-300 text-xs font-semibold backdrop-blur-sm shadow-sm"
                        style="display: none;">
                        <i data-lucide="check-circle-2" class="w-3.5 h-3.5 text-emerald-400"></i>
                        <span x-text="'Draft saved ' + lastSavedText"></span>
                    </div>

                    <!-- Reset / Clear Draft Button -->
                    <button type="button" @click="confirmClearDraft()"
                        class="px-3.5 py-1.5 text-xs font-bold text-slate-200 bg-slate-800/80 hover:bg-rose-500/20 hover:text-rose-200 border border-slate-700/60 hover:border-rose-500/40 rounded-xl transition-all flex items-center gap-1.5 shadow-sm backdrop-blur-sm cursor-pointer"
                        title="Discard draft changes and revert to original petition details">
                        <i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i>
                        <span>Reset Draft</span>
                    </button>

                    @if(!$petition->is_cpsp_processed && !$petition->is_returned_to_inward && $petition->isFromInward())
                        <button type="button"
                            onclick="window.openReturnModal('{{ $petition->hashid }}', '{{ addslashes($petition->receipt_no) }}')"
                            @click="showReturnModal = true; returnPetitionId = '{{ $petition->hashid }}'; returnReceiptNo = '{{ addslashes($petition->receipt_no) }}'; $dispatch('open-return-modal', { id: '{{ $petition->hashid }}', receipt: '{{ addslashes($petition->receipt_no) }}' })"
                            class="px-4 py-2 text-sm font-semibold text-rose-300 bg-rose-500/10 border border-rose-500/30 rounded-lg hover:bg-rose-500/20 transition-all flex items-center gap-2 backdrop-blur-sm shadow-sm cursor-pointer">
                            <i data-lucide="corner-up-left" class="w-4 h-4"></i> Return to Inward
                        </button>
                    @endif
                    <a href="{{ route('petitions.index', ['tab' => $petition->is_cpsp_processed ? 'all' : 'inward']) }}"
                        class="px-4 py-2 text-sm font-semibold text-slate-200 bg-slate-800/80 hover:bg-slate-700 hover:text-white border border-slate-700/50 rounded-xl transition-all flex items-center gap-2 shadow-sm backdrop-blur-sm">
                        Cancel
                    </a>
                    <a href="{{ route('petitions.show', $petition->hashid) }}"
                        class="px-4 py-2 text-sm font-semibold text-white bg-indigo-600 border border-transparent rounded-xl hover:bg-indigo-700 focus:outline-none shadow-sm flex items-center gap-2 transition-all">
                        <i data-lucide="eye" class="w-4 h-4"></i> View Current
                    </a>
                </div>
            </div>
        </div>

        <!-- Draft Restored Banner -->
        <div x-show="hasRestoredDraft && !dismissedRestoredBanner" x-transition
            class="bg-indigo-950/80 border border-indigo-500/40 rounded-2xl p-4 shadow-lg flex flex-col sm:flex-row items-center justify-between gap-3 text-indigo-100 backdrop-blur-md mb-6"
            style="display: none;">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-xl bg-indigo-500/20 flex items-center justify-center text-indigo-300 shrink-0">
                    <i data-lucide="history" class="w-5 h-5"></i>
                </div>
                <div>
                    <p class="text-sm font-bold text-white">Draft Changes Restored</p>
                    <p class="text-xs text-indigo-200"
                        x-text="'Your previously saved edit draft' + (lastSavedText ? ' from ' + lastSavedText : '') + ' has been automatically restored. You can continue editing or discard the draft.'">
                    </p>
                </div>
            </div>
            <div class="flex items-center gap-2 w-full sm:w-auto justify-end">
                <button type="button" @click="confirmClearDraft()"
                    class="px-3 py-1.5 text-xs font-bold text-rose-300 bg-rose-500/10 hover:bg-rose-500/20 border border-rose-500/30 rounded-lg transition-all flex items-center gap-1.5 cursor-pointer">
                    <i data-lucide="trash-2" class="w-3.5 h-3.5"></i> Discard Draft
                </button>
                <button type="button" @click="dismissedRestoredBanner = true"
                    class="px-3 py-1.5 text-xs font-bold text-indigo-200 bg-indigo-500/20 hover:bg-indigo-500/30 border border-indigo-400/30 rounded-lg transition-all flex items-center gap-1.5 cursor-pointer">
                    <i data-lucide="check" class="w-3.5 h-3.5"></i> Continue
                </button>
            </div>
        </div>

        @if(!$petition->is_cpsp_processed && !$petition->is_returned_to_inward && $petition->isFromInward())
            <div
                class="bg-amber-50 border border-amber-200 rounded-2xl p-4 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 text-xs">
                <div class="flex items-center gap-3">
                    <i data-lucide="help-circle" class="w-5 h-5 text-amber-600 shrink-0"></i>
                    <div>
                        <span class="font-bold text-amber-900 text-sm">Not your seat?</span>
                        <p class="text-amber-700 mt-0.5">If this inward petition is not related to your seat, you can return it
                            to Inward without editing.</p>
                    </div>
                </div>
                <button type="button"
                    onclick="window.openReturnModal({{ $petition->petition_id }}, '{{ addslashes($petition->receipt_no) }}')"
                    @click="showReturnModal = true; returnPetitionId = {{ $petition->petition_id }}; returnReceiptNo = '{{ addslashes($petition->receipt_no) }}'; $dispatch('open-return-modal', { id: {{ $petition->petition_id }}, receipt: '{{ addslashes($petition->receipt_no) }}' })"
                    class="px-4 py-2 text-xs font-bold text-rose-700 bg-rose-100 hover:bg-rose-200 border border-rose-300 rounded-xl transition-all flex items-center gap-1.5 whitespace-nowrap cursor-pointer">
                    <i data-lucide="corner-up-left" class="w-4 h-4"></i>
                    Return to Inward
                </button>
            </div>
        @endif

        @if ($errors->any())
            <div
                class="bg-rose-50 border-l-4 border-rose-500 p-4 rounded-r-xl shadow-sm animate-in fade-in slide-in-from-top-2">
                <div class="flex items-start gap-3">
                    <i data-lucide="alert-circle" class="w-5 h-5 text-rose-600 shrink-0 mt-0.5"></i>
                    <div>
                        <h3 class="text-sm font-bold text-rose-800 mb-1">Please fix the following validation errors:</h3>
                        <ul class="list-disc list-inside text-sm text-rose-700 space-y-1">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            </div>
        @endif



        <!-- Stepper Navigation (Catchy Dark Premium) -->
        <div
            class="relative overflow-hidden rounded-2xl bg-slate-900 border border-slate-800 shadow-2xl mb-6 py-4 px-6 sm:py-6 sm:px-10">
            <div class="absolute top-0 right-0 -translate-y-12 translate-x-1/3">
                <div class="w-96 h-96 bg-blue-600/20 rounded-full blur-[80px]"></div>
            </div>
            <div class="absolute bottom-0 left-0 translate-y-1/3 -translate-x-1/3">
                <div class="w-96 h-96 bg-teal-500/20 rounded-full blur-[80px]"></div>
            </div>

            <div class="relative max-w-3xl mx-auto px-4 md:px-0 z-10">
                <!-- Background Line -->
                <div class="absolute top-5 left-[12.5%] right-[12.5%] h-1 bg-slate-700 -translate-y-1/2 z-0 rounded-full">
                </div>
                <!-- Progress Line -->
                <div class="absolute top-5 left-[12.5%] h-1 bg-gradient-to-r from-teal-400 to-teal-500 -translate-y-1/2 transition-all duration-700 ease-out z-0 rounded-full shadow-[0_0_10px_rgba(45,212,191,0.5)]"
                    :style="`width: ${(step - 1) * 25}%`"></div>

                <div class="relative z-10 flex justify-between">
                    <!-- Step 1 -->
                    <button type="button" @click="setStep(1)"
                        class="flex-1 flex flex-col items-center gap-3 focus:outline-none group bg-transparent">
                        <div class="w-10 h-10 rounded-full flex items-center justify-center text-sm font-bold transition-all duration-500 ring-4 ring-slate-900 relative z-20"
                            :class="step === 1 ? 'bg-teal-400 text-slate-900 shadow-[0_0_20px_rgba(45,212,191,0.8)] scale-110' : (step > 1 ? 'bg-teal-500 text-white shadow-[0_0_10px_rgba(20,184,166,0.6)]' : 'bg-blue-600 text-blue-100 shadow-[0_0_15px_rgba(37,99,235,0.5)] hover:bg-blue-500')">
                            <span x-show="step > 1"><i data-lucide="check" class="w-5 h-5"></i></span>
                            <span x-show="step <= 1">1</span>
                        </div>
                        <span
                            class="text-[11px] uppercase tracking-wider font-extrabold whitespace-nowrap transition-all duration-300 relative z-20"
                            :class="step === 1 ? 'text-teal-300' : (step > 1 ? 'text-teal-400' : 'text-slate-300')">Petition
                            Details</span>
                    </button>

                    <!-- Step 2 -->
                    <button type="button" @click="setStep(2)"
                        class="flex-1 flex flex-col items-center gap-3 focus:outline-none group bg-transparent">
                        <div class="w-10 h-10 rounded-full flex items-center justify-center text-sm font-bold transition-all duration-500 ring-4 ring-slate-900 relative z-20"
                            :class="step === 2 ? 'bg-teal-400 text-slate-900 shadow-[0_0_20px_rgba(45,212,191,0.8)] scale-110' : (step > 2 ? 'bg-teal-500 text-white shadow-[0_0_10px_rgba(20,184,166,0.6)]' : 'bg-blue-600 text-blue-100 shadow-[0_0_15px_rgba(37,99,235,0.5)] hover:bg-blue-500')">
                            <span x-show="step > 2"><i data-lucide="check" class="w-5 h-5"></i></span>
                            <span x-show="step <= 2">2</span>
                        </div>
                        <span
                            class="text-[11px] uppercase tracking-wider font-extrabold whitespace-nowrap transition-all duration-300 relative z-20"
                            :class="step === 2 ? 'text-teal-300' : (step > 2 ? 'text-teal-400' : 'text-slate-300')">Complainant</span>
                    </button>

                    <!-- Step 3 -->
                    <button type="button" @click="setStep(3)"
                        class="flex-1 flex flex-col items-center gap-3 focus:outline-none group bg-transparent">
                        <div class="w-10 h-10 rounded-full flex items-center justify-center text-sm font-bold transition-all duration-500 ring-4 ring-slate-900 relative z-20"
                            :class="step === 3 ? 'bg-teal-400 text-slate-900 shadow-[0_0_20px_rgba(45,212,191,0.8)] scale-110' : (step > 3 ? 'bg-teal-500 text-white shadow-[0_0_10px_rgba(20,184,166,0.6)]' : 'bg-blue-600 text-blue-100 shadow-[0_0_15px_rgba(37,99,235,0.5)] hover:bg-blue-500')">
                            <span x-show="step > 3"><i data-lucide="check" class="w-5 h-5"></i></span>
                            <span x-show="step <= 3">3</span>
                        </div>
                        <span
                            class="text-[11px] uppercase tracking-wider font-extrabold whitespace-nowrap transition-all duration-300 relative z-20"
                            :class="step === 3 ? 'text-teal-300' : (step > 3 ? 'text-teal-400' : 'text-slate-300')">Suspect</span>
                    </button>

                    <!-- Step 4 -->
                    <button type="button" @click="setStep(4)"
                        class="flex-1 flex flex-col items-center gap-3 focus:outline-none group bg-transparent">
                        <div class="w-10 h-10 rounded-full flex items-center justify-center text-sm font-bold transition-all duration-500 ring-4 ring-slate-900 relative z-20"
                            :class="step === 4 ? 'bg-teal-400 text-slate-900 shadow-[0_0_20px_rgba(45,212,191,0.8)] scale-110' : 'bg-blue-600 text-blue-100 shadow-[0_0_15px_rgba(37,99,235,0.5)] hover:bg-blue-500'">
                            <span>4</span>
                        </div>
                        <span
                            class="text-[11px] uppercase tracking-wider font-extrabold whitespace-nowrap transition-all duration-300 relative z-20"
                            :class="step === 4 ? 'text-teal-300' : 'text-slate-300'">Complete</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Form Sections (Minimalist Cards) -->
        <form method="POST" action="{{ route('petitions.update', $petition->hashid) }}" enctype="multipart/form-data"
            class="bg-white rounded-2xl shadow-sm border border-slate-200" id="petitionFormElement" novalidate
            @submit="handleSubmit($event)" @focusout="validateField($event)" @input="clearError($event)"
            @change="clearError($event)">
            @csrf
            @method('PUT')

            <!-- STEP 1: Petition Details -->
            <div x-show="step === 1" x-transition:enter="transition ease-out duration-300"
                x-transition:enter-start="opacity-0 translate-y-2" x-transition:enter-end="opacity-100 translate-y-0"
                class="p-8 sm:p-10">

                <div class="space-y-8">
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                        <div>
                            <x-input label="Receipt No" :value="$petition->receipt_no" disabled readonly />
                        </div>
                        <div>
                            <x-input type="date" label="Date of Receipt" :value="$petition->date_of_petition_received ? \Carbon\Carbon::parse($petition->date_of_petition_received)->format('Y-m-d') : ''" disabled
                                readonly />
                        </div>
                        <div>
                            <x-select label="Concerned District *" name="concerned_district_id"
                                x-model="petitionDetails.concerned_district_id" required
                                :selected="old('concerned_district_id', $petition->concerned_district_id)" :options="['' => 'Select Concerned District'] + $districts->pluck('display_name', 'district_id')->toArray()" />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <x-select label="Nature of Petition *" name="nature_of_petition"
                                x-model="petitionDetails.nature" required
                                :selected="old('nature_of_petition', ($petition->nature_of_petition === 'General Inward' ? '' : ($petition->nature_of_petition ?? '')))"
                                :options="['' => 'Select Category', 'Amassment of Wealth' => 'Amassment of Wealth', 'Bribery' => 'Bribery', 'Misuse of authority' => 'Misuse of authority', 'Fraud / financial irregularities' => 'Fraud / financial irregularities', 'Serious negligence' => 'Serious negligence', 'others' => 'Others']" />
                        </div>
                        <div>
                            <x-select label="Mode of Petition *" name="mode_of_petition_received"
                                x-model="petitionDetails.mode" required
                                :selected="old('mode_of_petition_received', $petition->mode_of_petition_received ?? '')"
                                :options="['' => 'Select Origin', 'Email' => 'Email', 'Whatsapp' => 'Whatsapp', 'Tollfree' => 'Tollfree', 'Direct' => 'Direct', 'Unit' => 'Unit', 'Tapal' => 'Tapal', 'iaps' => 'iAPS', 'Government' => 'Government', 'others' => 'Others']" />
                        </div>
                    </div>

                    <div x-show="petitionDetails.mode === 'others'" x-transition:enter="transition ease-out duration-300"
                        x-transition:enter-start="opacity-0 -translate-y-2"
                        x-transition:enter-end="opacity-100 translate-y-0" style="display: none;"
                        class="bg-slate-50 p-5 rounded-xl border border-slate-200">
                        <x-input label="Specify Mode of Petition *" name="mode_others" x-model="petitionDetails.mode_others"
                            x-bind:required="petitionDetails.mode === 'others'"
                            placeholder="Type the custom mode of receipt..." />
                    </div>

                    <!-- NESTED SECTION: Appears ONLY if Mode of Receipt is "Unit" -->
                    <div x-show="petitionDetails.mode && petitionDetails.mode.toLowerCase() === 'unit'"
                        x-transition:enter="transition ease-out duration-300"
                        x-transition:enter-start="opacity-0 -translate-y-2"
                        x-transition:enter-end="opacity-100 translate-y-0" style="display: none;"
                        class="bg-indigo-50/60 p-5 rounded-xl border border-indigo-100 grid grid-cols-1 md:grid-cols-3 gap-6">

                        <!-- Concerned Unit Name -->
                        <div class="space-y-1.5">
                            <label for="unit_id"
                                class="block text-sm font-semibold text-indigo-900 flex items-center gap-1.5">
                                <i data-lucide="building-2" class="w-4 h-4 text-indigo-600"></i>
                                Concerned Unit Name <span class="required-mark text-red-600 font-bold ml-1"
                                    style="color: #dc2626 !important;">*</span>
                            </label>
                            <select name="unit_id" id="unit_id" x-model="petitionDetails.unit_id"
                                x-bind:required="petitionDetails.mode && petitionDetails.mode.toLowerCase() === 'unit'"
                                @change="validateField($event); if (petitionDetails.unit_id) delete formErrors['unit_id'];"
                                class="block w-full px-4 py-2.5 text-sm font-medium bg-white border rounded-xl text-slate-900 outline-none transition-all"
                                :class="formErrors['unit_id'] ? 'border-rose-500 ring-4 ring-rose-500/10 focus:border-rose-500 focus:ring-rose-500/10' : 'border-indigo-200 focus:ring-4 focus:ring-indigo-500/10 focus:border-indigo-600'">
                                <option value="">-- Select Concerned Unit --</option>
                                @foreach($unitsList as $unitItem)
                                    <option value="{{ $unitItem->unit_id }}" {{ (old('unit_id', $petition->unit_id) == $unitItem->unit_id) ? 'selected' : '' }}>
                                        {{ $unitItem->unit_name }} ({{ $unitItem->unit_code }})
                                    </option>
                                @endforeach
                            </select>
                            <template x-if="formErrors['unit_id']">
                                <p class="text-xs font-semibold text-rose-500 mt-1" x-text="formErrors['unit_id']"></p>
                            </template>
                            @error('unit_id')
                                <p class="text-xs font-semibold text-rose-500 mt-1">{{ $message }}</p>
                            @enderror
                        </div>

                        <!-- Petition Number at Unit (Optional) -->
                        <div class="space-y-1.5">
                            <label for="petition_number_at_unit"
                                class="block text-sm font-semibold text-indigo-900 flex items-center gap-1.5">
                                <i data-lucide="clipboard-list" class="w-4 h-4 text-indigo-600"></i>
                                Petition Number at Unit
                            </label>
                            <input type="text" name="petition_number_at_unit" id="petition_number_at_unit"
                                x-model="petitionDetails.petition_number_at_unit" maxlength="30"
                                placeholder="Enter unit petition number..."
                                class="block w-full px-4 py-2.5 text-sm bg-white border border-indigo-200 rounded-xl text-slate-900 focus:ring-4 focus:ring-indigo-500/10 focus:border-indigo-600 outline-none transition-all">
                            @error('petition_number_at_unit')
                                <p class="text-xs font-semibold text-rose-500 mt-1">{{ $message }}</p>
                            @enderror
                        </div>

                        <!-- Date of Petition Received at Unit -->
                        <div class="space-y-1.5">
                            <label for="date_of_petition_received_at_unit"
                                class="block text-sm font-semibold text-indigo-900 flex items-center gap-1.5">
                                <i data-lucide="calendar" class="w-4 h-4 text-indigo-600"></i>
                                Date of Petition Received at Unit
                                <span x-show="petitionDetails.mode && petitionDetails.mode.toLowerCase() === 'unit'"
                                    class="required-mark text-red-600 font-bold ml-1"
                                    style="color: #dc2626 !important;">*</span>
                            </label>
                            <input type="date" name="date_of_petition_received_at_unit"
                                id="date_of_petition_received_at_unit"
                                x-model="petitionDetails.date_of_petition_received_at_unit"
                                x-bind:required="petitionDetails.mode && petitionDetails.mode.toLowerCase() === 'unit'"
                                max="{{ now()->timezone(config('app.timezone', 'Asia/Kolkata'))->format('Y-m-d') }}"
                                @input="clearError($event)" @blur="validateField($event)"
                                class="block w-full px-4 py-2.5 text-sm bg-white border border-indigo-200 rounded-xl text-slate-900 focus:ring-4 focus:ring-indigo-500/10 focus:border-indigo-600 outline-none transition-all">
                            <template x-if="formErrors['date_of_petition_received_at_unit']">
                                <p class="text-xs font-semibold text-rose-500 mt-1"
                                    x-text="formErrors['date_of_petition_received_at_unit']"></p>
                            </template>
                            @error('date_of_petition_received_at_unit')
                                <p class="text-xs font-semibold text-rose-500 mt-1">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div>
                        <x-textarea label="Detailed Description *" name="description" x-model="petitionDetails.description"
                            rows="5" required placeholder="Type the complete factual description of the incident..." />
                    </div>

                    <div class="pt-4 mt-6 border-t border-slate-100">
                        <label class="block text-sm font-bold text-slate-800 mb-4">Supporting Evidence
                            (Attachments)</label>

                        @if($petition->uploads->count() > 0)
                            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 mb-6">
                                @foreach($petition->uploads as $upload)
                                    <div x-show="!deleted_uploads.includes({{ $upload->upload_id }})"
                                        class="flex items-center justify-between p-3 bg-slate-50 border border-slate-200 rounded-xl group transition-all hover:bg-white hover:shadow-sm">
                                        <div class="flex items-center gap-3 truncate pr-4">
                                            <div class="p-2 bg-indigo-100 text-indigo-600 rounded-lg shrink-0">
                                                <i data-lucide="file" class="w-4 h-4"></i>
                                            </div>
                                            <div class="truncate">
                                                <p class="text-xs font-semibold text-slate-900 truncate">
                                                    {{ $upload->original_filename }}
                                                </p>
                                                <p class="text-[10px] text-slate-600 uppercase font-bold tracking-tight">
                                                    {{ $upload->created_at->format('M d, Y') }}
                                                </p>
                                            </div>
                                        </div>
                                        <div class="flex items-center gap-1">
                                            <a href="{{ route('petitions.download', $upload->hashid) }}" target="_blank"
                                                class="shrink-0 p-2 text-slate-500 hover:text-indigo-600 hover:bg-indigo-50 rounded-lg transition-all"
                                                title="View Document">
                                                <i data-lucide="external-link" class="w-4 h-4"></i>
                                            </a>
                                            <button type="button" @click="removeExistingUpload({{ $upload->upload_id }})"
                                                class="shrink-0 p-2 text-slate-500 hover:text-rose-600 hover:bg-rose-50 rounded-lg transition-all"
                                                title="Remove Document">
                                                <i data-lucide="trash-2" class="w-4 h-4"></i>
                                            </button>
                                        </div>
                                    </div>
                                @endforeach
                            </div>

                            <!-- Hidden fields for deleted uploads -->
                            <template x-for="id in deleted_uploads" :key="id">
                                <input type="hidden" name="deleted_attachments[]" :value="id">
                            </template>
                        @endif

                        <x-file-upload name="evidence_files[]" label="" :multiple="true" />
                    </div>
                </div>

                <div class="mt-10 pt-6 border-t border-slate-200 flex justify-end">
                    <button type="button" @click="nextStep()"
                        class="px-6 py-2.5 text-sm font-bold text-white bg-indigo-600 rounded-lg hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500/50 shadow-sm transition-all flex items-center gap-2">
                        Continue to Complainant <i data-lucide="arrow-right" class="w-4 h-4"></i>
                    </button>
                </div>
            </div>

            <!-- STEP 2: Complainant Details -->
            <div x-show="step === 2" x-transition:enter="transition ease-out duration-300"
                x-transition:enter-start="opacity-0 translate-y-2" x-transition:enter-end="opacity-100 translate-y-0"
                class="p-8 sm:p-10" style="display: none;">

                <div class="space-y-8">
                    <template x-for="(comp, index) in complainants" :key="comp.id">
                        <div class="bg-white border border-slate-200 rounded-xl overflow-hidden">
                            <!-- Header for the section -->
                            <div class="flex justify-between items-center px-6 py-4 bg-slate-50 border-b border-slate-200">
                                <h3 class="text-sm font-bold text-slate-800 flex items-center gap-2">
                                    <span
                                        class="bg-indigo-100 text-indigo-700 w-5 h-5 rounded-md flex items-center justify-center text-xs"
                                        x-text="index + 1"></span>
                                    Complainant Information
                                </h3>
                                <button type="button" @click="removeComplainant(index)" x-show="complainants.length > 1"
                                    class="text-rose-600 hover:text-rose-700 text-xs font-semibold flex items-center gap-1">
                                    <i data-lucide="trash-2" class="w-3.5 h-3.5"></i> Remove
                                </button>
                            </div>

                            <div class="p-6">
                                <!-- Fields -->
                                <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
                                    <div>
                                        <x-input label="Full Name" name="comp_name"
                                            x-bind:name="`complainants[${index}][name]`" x-model="comp.name"
                                            placeholder="Full Name" />
                                    </div>
                                    <div>
                                        <x-input label="Phone Number" name="comp_phone"
                                            x-bind:name="`complainants[${index}][phone]`" x-model="comp.phone"
                                            placeholder="10-digit Mobile" />
                                    </div>
                                    <div>
                                        <x-input label="Email" name="comp_email"
                                            x-bind:name="`complainants[${index}][email]`" x-model="comp.email" type="email"
                                            placeholder="Email Address" />
                                    </div>
                                </div>

                                <!-- Nested Addresses -->
                                <div>
                                    <h4
                                        class="text-sm font-bold text-slate-800 flex items-center gap-2 mb-4 border-b border-slate-100 pb-2">
                                        <i data-lucide="map-pin" class="w-4 h-4 text-indigo-600"></i> Address Book
                                    </h4>

                                    <div class="space-y-4">
                                        <template x-for="(addr, addrIndex) in comp.addresses" :key="addrIndex">
                                            <div class="bg-slate-50 p-5 border border-slate-200 rounded-lg relative">
                                                <button type="button" @click="removeComplainantAddress(index, addrIndex)"
                                                    x-show="comp.addresses.length > 1"
                                                    class="absolute top-4 right-4 z-10 text-slate-400 hover:text-rose-600 transition-colors">
                                                    <i data-lucide="x" class="w-4 h-4"></i>
                                                </button>
                                                <div class="grid grid-cols-1 gap-5 md:grid-cols-6 xl:grid-cols-12">
                                                    <div class="min-w-0 md:col-span-2 xl:col-span-2">
                                                        <label class="block text-sm font-bold text-slate-800 mb-1.5">Address
                                                            Type</label>
                                                        <div class="relative flex items-center">
                                                            <select
                                                                :name="`complainants[${index}][addresses][${addrIndex}][address_type]`"
                                                                x-model="addr.address_type"
                                                                class="block w-full px-3 py-2 text-sm font-medium bg-white border border-slate-300 rounded-lg text-slate-900 focus:ring-2 focus:ring-indigo-600/20 focus:border-indigo-600 outline-none transition-all appearance-none pr-10"
                                                                style="background-image: none !important;">
                                                                <option value="Permanent"
                                                                    :disabled="comp.addresses.some((a, i) => i !== addrIndex && a.address_type === 'Permanent')"
                                                                    class="font-medium text-slate-900 bg-white">
                                                                    Permanent</option>
                                                                <option value="Temporary"
                                                                    :disabled="comp.addresses.some((a, i) => i !== addrIndex && a.address_type === 'Temporary')"
                                                                    class="font-medium text-slate-900 bg-white">
                                                                    Temporary</option>
                                                                <option value="Office"
                                                                    :disabled="comp.addresses.some((a, i) => i !== addrIndex && a.address_type === 'Office')"
                                                                    class="font-medium text-slate-900 bg-white">
                                                                    Office</option>
                                                            </select>
                                                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16"
                                                                viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                                                stroke-width="2.5" stroke-linecap="round"
                                                                stroke-linejoin="round"
                                                                class="w-4 h-4 text-slate-500 absolute right-2 pointer-events-none">
                                                                <path d="m6 9 6 6 6-6" />
                                                            </svg>
                                                        </div>
                                                    </div>
                                                    <div class="min-w-0 md:col-span-4 xl:col-span-5">
                                                        <x-input label="Address" name="comp_address"
                                                            x-bind:name="`complainants[${index}][addresses][${addrIndex}][address]`"
                                                            x-model="addr.address" x-bind:required="step === 2"
                                                            placeholder="House No, Street, Locality" />
                                                    </div>
                                                    <div class="min-w-0 md:col-span-4 xl:col-span-3">
                                                        <x-select label="District"
                                                            x-bind:name="`complainants[${index}][addresses][${addrIndex}][district_id]`"
                                                            x-model="addr.district_id" x-bind:required="step === 2"
                                                            placeholder="Select District" class="min-w-0 pr-10 text-left"
                                                            :options="($addressDistricts ?? $districts->reject->isStatewide())->pluck('display_name', 'district_id')->toArray()" />
                                                    </div>
                                                    <div class="min-w-0 md:col-span-2 xl:col-span-2">
                                                        <x-input label="Pincode" name="comp_pincode"
                                                            x-bind:name="`complainants[${index}][addresses][${addrIndex}][pincode]`"
                                                            x-model="addr.pincode" x-bind:required="step === 2"
                                                            placeholder="Code" />
                                                    </div>
                                                </div>
                                            </div>
                                        </template>
                                    </div>

                                    <div class="mt-4" x-show="comp.addresses.length < 3">
                                        <button type="button" @click="addComplainantAddress(index)"
                                            class="text-sm font-bold text-indigo-600 hover:text-indigo-700 bg-white hover:bg-indigo-50/50 px-4 py-2 rounded-lg border border-slate-200 flex items-center gap-2 transition-all shadow-sm">
                                            <i data-lucide="plus" class="w-4 h-4"></i> Add Additional Address
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </template>

                    <div class="pt-2 text-center">
                        <button type="button" @click="addComplainant()"
                            class="px-6 py-3 border-2 border-dashed border-slate-300 text-sm font-bold text-slate-700 bg-slate-50 rounded-xl hover:bg-slate-100 hover:border-slate-400 hover:text-slate-900 transition-all flex items-center justify-center gap-2 w-full">
                            <i data-lucide="user-plus" class="w-5 h-5"></i> Register Another Complainant
                        </button>
                    </div>
                </div>

                <div class="mt-10 pt-6 border-t border-slate-200 flex justify-between items-center">
                    <button type="button" @click="prevStep()"
                        class="px-6 py-2.5 text-sm font-bold text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50 hover:text-slate-900 transition-all flex items-center gap-2">
                        <i data-lucide="arrow-left" class="w-4 h-4"></i> Back
                    </button>
                    <button type="button" @click="nextStep()"
                        class="px-6 py-2.5 text-sm font-bold text-white bg-indigo-600 rounded-lg hover:bg-indigo-700 shadow-sm transition-all flex items-center gap-2">
                        Continue to Suspect <i data-lucide="arrow-right" class="w-4 h-4"></i>
                    </button>
                </div>
            </div>

            <!-- STEP 3: Suspect Details -->
            <div x-show="step === 3" x-transition:enter="transition ease-out duration-300"
                x-transition:enter-start="opacity-0 translate-y-2" x-transition:enter-end="opacity-100 translate-y-0"
                class="p-8 sm:p-10" style="display: none;">
                <!-- Duplicate Detection Banner -->
                <div x-show="duplicates.length > 0 && !linkedPetitionId" x-cloak
                    class="mb-6 p-4 border rounded-xl flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 shadow-sm"
                    style="background-color: #fffbeb; border-color: #fde68a;" x-transition>
                    <div class="flex items-start gap-3">
                        <div class="mt-0.5" style="color: #d97706;">
                            <i data-lucide="alert-triangle" class="w-5 h-5"></i>
                        </div>
                        <div>
                            <h4 class="text-sm font-bold" style="color: #92400e;">Potential Duplicates Detected!</h4>
                            <p class="text-xs mt-1" style="color: #b45309;">We found <span x-text="duplicates.length"
                                    class="font-bold"></span>
                                existing petition(s) that look similar to the details you entered.</p>
                        </div>
                    </div>
                    <button type="button" @click="showDuplicateModal = true"
                        style="background-color: #f59e0b; color: white;"
                        class="whitespace-nowrap text-xs font-bold px-4 py-2 rounded-lg shadow-sm hover:opacity-90 transition-opacity">
                        View & Link Duplicates
                    </button>
                </div>

                <input type="hidden" name="linked_petition_id" :value="linkedPetitionId">

                <div class="space-y-8">
                    <template x-for="(acc, index) in accused" :key="acc.id">
                        <div class="bg-white border border-slate-200 rounded-xl overflow-hidden">
                            <!-- Header for the section -->
                            <div
                                class="flex flex-wrap justify-between items-center px-6 py-4 bg-slate-50/80 border-b border-slate-200 gap-4">
                                <div class="flex flex-wrap items-center gap-6">
                                    <h3 class="text-sm font-bold text-slate-800 flex items-center gap-2">
                                        <span
                                            class="bg-indigo-100 text-indigo-700 w-5 h-5 rounded-md flex items-center justify-center text-xs"
                                            x-text="index + 1"></span>
                                        Suspect Information
                                    </h3>

                                    <!-- Catchy Entity Type Selection -->
                                    <div class="inline-flex p-1 bg-indigo-600 rounded-full shadow-inner">
                                        <label class="relative flex-1 cursor-pointer min-w-[150px] text-center mb-0">
                                            <input type="radio" x-model="acc.entity_type" value="Person"
                                                x-bind:name="`accused[${index}][entity_type]`"
                                                @change="changeEntityType(index, 'Person')" class="sr-only">
                                            <div class="px-4 py-1.5 rounded-full text-sm font-bold transition-all duration-300 flex items-center justify-center gap-2"
                                                :class="acc.entity_type === 'Person' ? 'bg-white text-indigo-700 shadow-sm' : 'text-indigo-100 hover:text-white'">
                                                <i data-lucide="user" class="w-4 h-4"></i> Person
                                            </div>
                                        </label>
                                        <label class="relative flex-1 cursor-pointer min-w-[150px] text-center mb-0">
                                            <input type="radio" x-model="acc.entity_type" value="Firm"
                                                x-bind:name="`accused[${index}][entity_type]`"
                                                @change="changeEntityType(index, 'Firm')" class="sr-only">
                                            <div class="px-4 py-1.5 rounded-full text-sm font-bold transition-all duration-300 flex items-center justify-center gap-2"
                                                :class="acc.entity_type === 'Firm' ? 'bg-white text-indigo-700 shadow-sm' : 'text-indigo-100 hover:text-white'">
                                                <i data-lucide="building-2" class="w-4 h-4"></i> Firm / Project
                                            </div>
                                        </label>
                                    </div>
                                </div>

                                <div class="flex items-center gap-2">
                                    <button type="button" @click="clearAccused(index)"
                                        x-show="accused.length === 1 && (acc.name || acc.department_id || acc.phone || acc.pen_number)"
                                        class="text-amber-800 hover:text-amber-900 text-xs font-bold flex items-center gap-1 bg-amber-50 hover:bg-amber-100 border border-amber-300 px-3 py-1.5 rounded-lg transition-colors">
                                        <i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i> Clear Accused Details
                                    </button>
                                    <button type="button" @click="removeAccused(index)" x-show="accused.length > 1"
                                        class="text-rose-700 hover:text-rose-800 text-xs font-bold flex items-center gap-1 bg-rose-50 hover:bg-rose-100 border border-rose-300 px-3 py-1.5 rounded-lg transition-colors">
                                        <i data-lucide="trash-2" class="w-3.5 h-3.5"></i> Remove
                                    </button>
                                </div>
                            </div>

                            <div class="p-6 pt-7">
                                <!-- Fields -->
                                <div class="space-y-6 mb-8">
                                    <!-- Row 1: Name, Phone, and optional PEN -->
                                    <div class="grid gap-6 grid-cols-1"
                                        :class="acc.entity_type === 'Person' ? 'md:grid-cols-3' : 'md:grid-cols-2'">
                                        <div x-show="acc.entity_type === 'Person'">
                                            <x-input label="Full Name" name="acc_name"
                                                x-bind:name="`accused[${index}][name]`" x-model="acc.name"
                                                @input="onAccusedNameChange(index)" placeholder="Full Name" />
                                        </div>
                                        <div x-show="acc.entity_type === 'Firm'">
                                            <x-input label="Firm / Project Name" name="acc_firm_name"
                                                x-bind:name="`accused[${index}][name]`" x-model="acc.name"
                                                @input="onAccusedNameChange(index)" placeholder="Firm / Project Name" />
                                        </div>
                                        <div>
                                            <x-input label="Phone Number" name="acc_phone"
                                                x-bind:name="`accused[${index}][phone]`" x-model="acc.phone"
                                                placeholder="Mobile Number" />
                                        </div>
                                        <div x-show="acc.entity_type === 'Person'">
                                            <x-input label="PEN Number" name="acc_pen_number"
                                                x-bind:name="`accused[${index}][pen_number]`" x-model="acc.pen_number"
                                                placeholder="6 or 7 digit PEN" pattern="\d{6,7}"
                                                title="PEN must be 6 or 7 digits" />
                                        </div>
                                    </div>

                                    <!-- Row 2: Designation and Department -->
                                    <div class="grid gap-6 grid-cols-1 md:grid-cols-2">
                                        <div>
                                            <x-searchable-select label="Designation"
                                                x-bind:name="`accused[${index}][designation_id]`"
                                                x-model="acc.designation_id"
                                                :options="$designations->pluck('designation_name', 'id')->toArray()"
                                                placeholder="Select Designation" />
                                        </div>
                                        <div>
                                            <x-searchable-select
                                                label="Department <span class='required-mark text-red-600 font-bold ml-1' style='color: #dc2626 !important;'>*</span>"
                                                x-bind:name="`accused[${index}][department_id]`" x-model="acc.department_id"
                                                :options="$departments->pluck('department_name', 'id')->toArray()"
                                                placeholder="Select Department" />
                                        </div>
                                    </div>
                                </div>

                                <!-- Nested Addresses -->
                                <div>
                                    <h4
                                        class="text-sm font-bold text-slate-800 flex items-center gap-2 mb-4 border-b border-slate-100 pb-2">
                                        <i data-lucide="map-pin" class="w-4 h-4 text-indigo-600"></i> Known Addresses
                                    </h4>

                                    <div class="space-y-4">
                                        <template x-for="(addr, addrIndex) in acc.addresses" :key="addrIndex">
                                            <div class="bg-slate-50 p-5 border border-slate-200 rounded-lg relative">
                                                <button type="button" @click="removeAccusedAddress(index, addrIndex)"
                                                    x-show="acc.addresses.length > 1"
                                                    class="absolute top-4 right-4 z-10 text-slate-400 hover:text-rose-600 transition-colors">
                                                    <i data-lucide="x" class="w-4 h-4"></i>
                                                </button>
                                                <div class="grid grid-cols-1 gap-5 md:grid-cols-6 xl:grid-cols-12">
                                                    <div class="min-w-0 md:col-span-2 xl:col-span-2">
                                                        <label class="block text-sm font-bold text-slate-800 mb-1.5">Address
                                                            Type</label>
                                                        <div class="relative flex items-center">
                                                            <select
                                                                :name="`accused[${index}][addresses][${addrIndex}][address_type]`"
                                                                x-model="addr.address_type"
                                                                :class="acc.entity_type === 'Firm' ? 'pointer-events-none bg-slate-100 text-slate-700 font-semibold block w-full px-3 py-2 text-sm border border-slate-300 rounded-lg outline-none transition-all appearance-none pr-10' : 'block w-full px-3 py-2 text-sm font-medium bg-white border border-slate-300 rounded-lg text-slate-900 focus:ring-2 focus:ring-indigo-600/20 focus:border-indigo-600 outline-none transition-all appearance-none pr-10'"
                                                                style="background-image: none !important;">
                                                                <option value="Permanent"
                                                                    :disabled="acc.entity_type === 'Firm' || acc.addresses.some((a, i) => i !== addrIndex && a.address_type === 'Permanent')"
                                                                    x-show="acc.entity_type !== 'Firm'"
                                                                    class="font-medium text-slate-900 bg-white">Permanent
                                                                </option>
                                                                <option value="Temporary"
                                                                    :disabled="acc.entity_type === 'Firm' || acc.addresses.some((a, i) => i !== addrIndex && a.address_type === 'Temporary')"
                                                                    x-show="acc.entity_type !== 'Firm'"
                                                                    class="font-medium text-slate-900 bg-white">Temporary
                                                                </option>
                                                                <option value="Office"
                                                                    :disabled="acc.entity_type !== 'Firm' && acc.addresses.some((a, i) => i !== addrIndex && a.address_type === 'Office')"
                                                                    class="font-medium text-slate-900 bg-white">
                                                                    Office</option>
                                                            </select>
                                                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16"
                                                                viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                                                stroke-width="2.5" stroke-linecap="round"
                                                                stroke-linejoin="round"
                                                                class="w-4 h-4 text-slate-500 absolute right-2 pointer-events-none">
                                                                <path d="m6 9 6 6 6-6" />
                                                            </svg>
                                                        </div>
                                                    </div>
                                                    <div class="min-w-0 md:col-span-4 xl:col-span-5">
                                                        <x-input label="Address" name="acc_address"
                                                            x-bind:name="`accused[${index}][addresses][${addrIndex}][address]`"
                                                            x-model="addr.address" x-bind:required="step === 3"
                                                            placeholder="House No, Name, Locality" />
                                                    </div>
                                                    <div class="min-w-0 md:col-span-4 xl:col-span-3">
                                                        <x-select label="District"
                                                            x-bind:name="`accused[${index}][addresses][${addrIndex}][district_id]`"
                                                            x-model="addr.district_id" x-bind:required="step === 3"
                                                            placeholder="Select District" class="min-w-0 pr-10 text-left"
                                                            :options="($addressDistricts ?? $districts->reject->isStatewide())->pluck('display_name', 'district_id')->toArray()" />
                                                    </div>
                                                    <div class="min-w-0 md:col-span-2 xl:col-span-2">
                                                        <x-input label="Pincode"
                                                            x-bind:name="`accused[${index}][addresses][${addrIndex}][pincode]`"
                                                            x-model="addr.pincode" x-bind:required="step === 3"
                                                            placeholder="Code" />
                                                    </div>
                                                </div>
                                            </div>
                                        </template>
                                    </div>

                                    <div class="mt-4" x-show="acc.entity_type !== 'Firm' && acc.addresses.length < 3">
                                        <button type="button" @click="addAccusedAddress(index)"
                                            class="text-sm font-bold text-indigo-600 hover:text-indigo-700 bg-white hover:bg-indigo-50/50 px-4 py-2 rounded-lg border border-slate-200 flex items-center gap-2 transition-all shadow-sm">
                                            <i data-lucide="plus" class="w-4 h-4"></i> Add Additional Address
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </template>

                    <div class="pt-2 text-center"
                        x-show="accused.length > 0 && (accused[accused.length - 1].department_id || (accused[accused.length - 1].name && accused[accused.length - 1].name.trim() !== ''))">
                        <button type="button" @click="addAccused()"
                            class="px-6 py-3 border-2 border-dashed border-slate-300 text-sm font-bold text-slate-700 bg-slate-50 rounded-xl hover:bg-slate-100 hover:border-slate-400 hover:text-slate-900 transition-all flex items-center justify-center gap-2 w-full">
                            <i data-lucide="user-plus" class="w-5 h-5"></i> Register Another Suspect
                        </button>
                    </div>
                </div>

                <div class="mt-10 pt-6 border-t border-slate-200 flex justify-between items-center">
                    <button type="button" @click="prevStep()"
                        class="px-6 py-2.5 text-sm font-bold text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50 hover:text-slate-900 transition-all flex items-center gap-2">
                        <i data-lucide="arrow-left" class="w-4 h-4"></i> Back
                    </button>
                    <button type="button" @click="nextStep()"
                        class="px-6 py-2.5 text-sm font-bold text-white bg-indigo-600 rounded-lg hover:bg-indigo-700 shadow-sm transition-all flex items-center gap-2">
                        Review Changes <i data-lucide="arrow-right" class="w-4 h-4"></i>
                    </button>
                </div>
            </div>

            <!-- STEP 4: Review & Finalize -->
            <div x-show="step === 4" x-transition:enter="transition ease-out duration-300"
                x-transition:enter-start="opacity-0 translate-y-2" x-transition:enter-end="opacity-100 translate-y-0"
                class="p-8 sm:p-10" style="display: none;">

                <div class="max-w-2xl mx-auto py-8">
                    <div class="bg-slate-50 p-6 rounded-xl border border-slate-200 mb-8">
                        <x-textarea label="Current Assessment/Action Note" name="proposed_action"
                            x-model="petitionDetails.proposed_action" rows="4"
                            placeholder="Enter the remarks/notes here..." />
                    </div>

                    <div class="flex justify-between items-center py-6 border-t border-slate-200 mt-6">
                        <button type="button" @click="prevStep()"
                            class="px-6 py-2.5 text-sm font-bold text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50 hover:text-slate-900 transition-all flex items-center gap-2">
                            <i data-lucide="arrow-left" class="w-4 h-4"></i> Edit Details
                        </button>
                        <button type="submit"
                            class="px-8 py-3 text-sm font-bold text-white bg-slate-900 rounded-xl shadow-md hover:bg-slate-800 transition-all flex items-center gap-2">
                            <i data-lucide="save" class="w-5 h-5"></i> Update Petition Record
                        </button>
                    </div>
                </div>
            </div>

            <!-- Duplicate Detection Modal (Redesigned) -->
            <div x-show="showDuplicateModal" x-cloak
                class="fixed inset-0 z-50 flex items-center justify-center p-4 sm:p-6 bg-slate-900/60 backdrop-blur-md"
                x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0"
                x-transition:enter-end="opacity-100" x-transition:leave="transition ease-in duration-200"
                x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0">
                <div class="bg-white/95 backdrop-blur-xl border border-white/20 shadow-[0_30px_60px_-15px_rgba(0,0,0,0.3)] w-full max-w-4xl rounded-3xl overflow-hidden flex flex-col max-h-[90vh]"
                    @click.stop x-transition:enter="transition ease-out duration-300"
                    x-transition:enter-start="opacity-0 scale-95 translate-y-4"
                    x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                    x-transition:leave="transition ease-in duration-200"
                    x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                    x-transition:leave-end="opacity-0 scale-95 translate-y-4">

                    <!-- Premium Header -->
                    <div
                        class="relative overflow-hidden bg-gradient-to-r from-violet-600 via-indigo-600 to-blue-600 px-8 py-6">
                        <!-- Background decorative elements -->
                        <div
                            class="absolute top-0 right-0 -mt-10 -mr-10 w-40 h-40 bg-white/10 blur-2xl rounded-full pointer-events-none">
                        </div>
                        <div
                            class="absolute bottom-0 left-10 w-32 h-32 bg-indigo-400/20 blur-2xl rounded-full pointer-events-none">
                        </div>

                        <div class="relative z-10 flex items-center justify-between">
                            <div class="flex items-center gap-4">
                                <div
                                    class="p-3 bg-white/10 rounded-2xl shadow-inner border border-white/10 backdrop-blur-sm text-indigo-100">
                                    <i data-lucide="copy" class="w-6 h-6"></i>
                                </div>
                                <div>
                                    <h3 class="text-xl font-bold text-white tracking-tight">Potential Duplicates Found</h3>
                                    <p class="text-indigo-100 text-sm mt-0.5">We found matches based on your recent inputs.
                                        Review
                                        and link if needed.</p>
                                </div>
                            </div>
                            <button type="button" @click="showDuplicateModal = false"
                                class="p-2 text-white/70 hover:text-white hover:bg-white/10 rounded-full transition-all focus:outline-none focus:ring-2 focus:ring-white/20">
                                <i data-lucide="x" class="w-6 h-6"></i>
                            </button>
                        </div>
                    </div>

                    <!-- Content Area -->
                    <div class="p-6 sm:p-8 overflow-y-auto custom-scrollbar bg-slate-50/50"
                        style="max-height: calc(90vh - 100px);">

                        <div class="grid grid-cols-1 gap-6">
                            <template x-for="dup in duplicates" :key="dup.petition_id">
                                <div
                                    class="group relative bg-white rounded-2xl border border-slate-200 p-6 flex flex-col xl:flex-row gap-6 items-start xl:items-center justify-between shadow-sm hover:shadow-xl hover:border-indigo-300 hover:-translate-y-1 transition-all duration-300 overflow-hidden">
                                    <!-- Subtle highlight strip on hover -->
                                    <div
                                        class="absolute left-0 top-0 bottom-0 w-1 bg-gradient-to-b from-indigo-500 to-violet-500 opacity-0 group-hover:opacity-100 transition-opacity">
                                    </div>

                                    <div class="flex-1 w-full space-y-5">
                                        <!-- Top Row: Badges -->
                                        <div class="flex flex-wrap items-center gap-3">
                                            <div
                                                class="inline-flex items-center gap-2 bg-indigo-50 text-indigo-700 px-3 py-1.5 rounded-lg border border-indigo-100 shadow-sm">
                                                <i data-lucide="hash" class="w-4 h-4"></i>
                                                <span class="text-sm font-bold tracking-wide"
                                                    x-text="dup.receipt_no"></span>
                                            </div>
                                            <template x-if="dup.file_no">
                                                <div
                                                    class="inline-flex items-center gap-2 bg-blue-50 text-blue-700 px-3 py-1.5 rounded-lg border border-blue-100 shadow-sm">
                                                    <i data-lucide="folder-open" class="w-4 h-4 text-blue-500"></i>
                                                    <span class="text-sm font-semibold" x-text="dup.file_no"></span>
                                                </div>
                                            </template>
                                            <div
                                                class="inline-flex items-center gap-2 bg-slate-100 text-slate-700 px-3 py-1.5 rounded-lg border border-slate-200 shadow-sm">
                                                <i data-lucide="calendar-days" class="w-4 h-4 text-slate-500"></i>
                                                <span class="text-sm font-semibold" x-text="dup.date"></span>
                                            </div>
                                            <div
                                                class="inline-flex items-center gap-2 bg-emerald-50 text-emerald-700 px-3 py-1.5 rounded-lg border border-emerald-100 shadow-sm">
                                                <span
                                                    class="text-xs font-bold uppercase tracking-wider text-emerald-600">Status</span>
                                                <span class="text-sm font-bold" x-text="dup.status"></span>
                                            </div>
                                            <template x-if="dup.decision">
                                                <div
                                                    class="inline-flex items-center gap-2 bg-amber-50 text-amber-700 px-3 py-1.5 rounded-lg border border-amber-100 shadow-sm">
                                                    <span
                                                        class="text-xs font-bold uppercase tracking-wider text-amber-600">Decision</span>
                                                    <span class="text-sm font-bold" x-text="dup.decision"></span>
                                                </div>
                                            </template>
                                            <template x-if="dup.seat_name">
                                                <div class="inline-flex items-center gap-1.5 bg-slate-100 text-slate-700 px-3 py-1.5 rounded-lg border border-slate-200 shadow-sm"
                                                    title="Assigned / Processed Seat">
                                                    <i data-lucide="building-2" class="w-4 h-4 text-slate-500"></i>
                                                    <span
                                                        class="text-xs font-bold uppercase tracking-wider text-slate-500">Seat</span>
                                                    <span class="text-sm font-bold" x-text="dup.seat_name"></span>
                                                </div>
                                            </template>
                                            <template x-if="dup.match_reason_en">
                                                <div class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-xs font-bold shadow-sm"
                                                    :class="dup.badge_color || 'bg-purple-50 text-purple-700 border-purple-200'">
                                                    <i data-lucide="sparkles" class="w-3.5 h-3.5"></i>
                                                    <span x-text="dup.match_reason_en"></span>
                                                </div>
                                            </template>
                                        </div>

                                        <!-- Match Reasons Indicator Breakdown -->
                                        <template x-if="dup.match_reasons && dup.match_reasons.length > 0">
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider mr-0.5">Matched on:</span>
                                                <template x-for="(reason, rIdx) in dup.match_reasons" :key="rIdx">
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold bg-slate-100 text-slate-700 border border-slate-200"
                                                        x-text="reason"></span>
                                                </template>
                                            </div>
                                        </template>

                                        <!-- Middle Row: Complainant, Suspect, Seat & User Details -->
                                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                                            <div class="flex items-start gap-3">
                                                <div
                                                    class="mt-1 w-8 h-8 rounded-full bg-blue-100 flex items-center justify-center text-blue-600 shrink-0 border border-blue-200">
                                                    <i data-lucide="user" class="w-4 h-4"></i>
                                                </div>
                                                <div>
                                                    <p
                                                        class="text-[11px] font-bold text-blue-500 uppercase tracking-widest">
                                                        Complainant</p>
                                                    <p class="text-sm font-bold text-slate-800 mt-0.5"
                                                        x-text="dup.complainant"></p>
                                                </div>
                                            </div>
                                            <div class="flex items-start gap-3">
                                                <div
                                                    class="mt-1 w-8 h-8 rounded-full bg-rose-100 flex items-center justify-center text-rose-600 shrink-0 border border-rose-200">
                                                    <i data-lucide="user-x" class="w-4 h-4"></i>
                                                </div>
                                                <div>
                                                    <p
                                                        class="text-[11px] font-bold text-rose-500 uppercase tracking-widest">
                                                        Suspect
                                                    </p>
                                                    <p class="text-sm font-bold text-slate-800 mt-0.5" x-text="dup.accused">
                                                    </p>
                                                </div>
                                            </div>
                                            <template x-if="dup.seat_name || dup.user_name">
                                                <div class="flex items-start gap-3">
                                                    <div
                                                        class="mt-1 w-8 h-8 rounded-full bg-indigo-100 flex items-center justify-center text-indigo-600 shrink-0 border border-indigo-200">
                                                        <i data-lucide="shield-check" class="w-4 h-4"></i>
                                                    </div>
                                                    <div>
                                                        <p
                                                            class="text-[11px] font-bold text-indigo-500 uppercase tracking-widest">
                                                            Seat & User
                                                        </p>
                                                        <p class="text-sm font-bold text-slate-800 mt-0.5">
                                                            <span x-text="dup.seat_name || 'N/A'"></span>
                                                            <template x-if="dup.user_name">
                                                                <span
                                                                    class="text-xs font-semibold text-slate-500 block sm:inline sm:ml-1"
                                                                    x-text="'(' + dup.user_name + ')'"></span>
                                                            </template>
                                                        </p>
                                                    </div>
                                                </div>
                                            </template>
                                        </div>

                                        <!-- Bottom Row: Description Preview -->
                                        <div
                                            class="bg-gradient-to-r from-slate-50 to-white p-4 rounded-xl border border-slate-100 shadow-inner group-hover:bg-slate-50 transition-colors">
                                            <p class="text-sm text-slate-600 italic leading-relaxed line-clamp-2">"<span
                                                    x-text="dup.description"></span>"</p>
                                        </div>
                                    </div>

                                    <!-- Action Button -->
                                    @if(Auth::user()->canAccess('link petitions'))
                                        <div class="w-full xl:w-auto shrink-0 flex items-center">
                                            <button type="button" @click="linkPetition(dup.receipt_no)"
                                                :disabled="isLinkingDuplicate"
                                                class="w-full xl:w-auto px-6 py-3.5 bg-gradient-to-r from-emerald-500 to-teal-500 text-white text-sm font-bold rounded-xl shadow-md hover:shadow-lg hover:from-emerald-600 hover:to-teal-600 active:scale-95 transition-all flex justify-center items-center gap-2 group-hover:animate-pulse focus:outline-none focus:ring-2 focus:ring-emerald-500/50">
                                                <i data-lucide="link"
                                                    class="w-4 h-4 transition-transform group-hover:rotate-12"></i>
                                                <span x-text="isLinkingDuplicate ? 'Linking...' : 'Link & Merge'"></span>
                                            </button>
                                        </div>
                                    @endif
                                </div>
                            </template>
                        </div>
                    </div>
                </div>
            </div>
        </form>
        @include('user.partials.return_to_inward_modal')
    </div>

    <script>
        function petitionForm() {
            const validNatures = ['Amassment of Wealth', 'Bribery', 'Misuse of authority', 'Fraud / financial irregularities', 'Serious negligence', 'others'];
            const rawNature = {!! json_encode($petition->nature_of_petition ?? '') !!};
            const sanitizedOriginalNature = (rawNature && rawNature !== 'General Inward' && validNatures.includes(rawNature)) ? rawNature : '';

            const originalPetitionDetails = {
                receipt_no: {!! json_encode($petition->receipt_no) !!},
                date: {!! json_encode($petition->date_of_petition_received) !!},
                concerned_district_id: {!! json_encode($petition->concerned_district_id ? (string) $petition->concerned_district_id : '') !!},
                nature: sanitizedOriginalNature,
                mode: {!! json_encode($petition->mode_of_petition_received ?? '') !!},
                mode_others: {!! json_encode($petition->mode_of_petition_received_others ?? '') !!},
                unit_id: {!! json_encode($petition->unit_id ? (string) $petition->unit_id : '') !!},
                petition_number_at_unit: {!! json_encode($petition->petition_number_at_unit ?? '', JSON_UNESCAPED_SLASHES) !!},
                date_of_petition_received_at_unit: {!! json_encode($petition->date_of_petition_received_at_unit ? $petition->date_of_petition_received_at_unit->format('Y-m-d') : '') !!},
                description: {!! json_encode($petition->description ?? '') !!},
                proposed_action: {!! json_encode($petition->proposed_action ?? '') !!}
            };
            const originalComplainants = {!! json_encode($complainants) !!}.length > 0 ? {!! json_encode($complainants) !!} : [{ id: Date.now(), name: '', phone: '', email: '', addresses: [{ address_type: 'Permanent', address: '', district_id: '', pincode: '' }] }];
            const originalAccused = {!! json_encode($accused) !!}.length > 0 ? {!! json_encode($accused) !!} : [{ id: Date.now() + 1, entity_type: 'Person', designation_id: '', department_id: '', name: '', phone: '', pen_number: '', addresses: [{ address_type: 'Permanent', address: '', district_id: '', pincode: '' }] }];

            const serverDraft = @json($draftData, JSON_UNESCAPED_SLASHES);
            const serverDraftStep = {{ $draftStep ?? 1 }};
            const serverDraftSavedAt = {!! json_encode($draftSavedAt) !!};
            const storageKey = 'cpsp_draft_edit_{{ Auth::id() }}_{{ $petition->petition_id }}';

            let initialDraft = serverDraft;
            let initialStep = serverDraftStep;
            let initialSavedText = serverDraftSavedAt;
            let isRestored = !!serverDraft;

            if (!initialDraft) {
                try {
                    const localRaw = localStorage.getItem(storageKey);
                    if (localRaw) {
                        const parsed = JSON.parse(localRaw);
                        if (parsed && parsed.form_data) {
                            initialDraft = parsed.form_data;
                            initialStep = parsed.step || 1;
                            initialSavedText = parsed.timestamp ? new Date(parsed.timestamp).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : 'recently';
                            isRestored = true;
                        }
                    }
                } catch (e) { }
            }

            const oldComplainants = @json(old('complainants'));
            const oldAccused = @json(old('accused'));

            let initialComplainants = oldComplainants || (initialDraft?.complainants && initialDraft.complainants.length > 0 ? initialDraft.complainants : originalComplainants);
            if (Array.isArray(initialComplainants)) {
                initialComplainants.forEach(c => {
                    if (Array.isArray(c.addresses)) {
                        const hasPermanent = c.addresses.some(a => a.address_type === 'Permanent');
                        if (!hasPermanent && c.addresses.length === 1 && c.addresses[0].address_type === 'Temporary') {
                            c.addresses[0].address_type = 'Permanent';
                        }
                    }
                });
            }

            return {
                draftType: 'update',
                draftPetitionId: {{ $petition->petition_id }},
                localStorageKey: storageKey,
                isSavingDraft: false,
                lastSavedText: initialSavedText,
                hasRestoredDraft: isRestored,
                dismissedRestoredBanner: false,
                autoSaveTimer: null,

                step: {{ old('step') ? old('step') : 'initialStep' }},
                formErrors: @json((object) $errors->getMessages()),
                showReturnModal: false,
                returnPetitionId: {{ $petition->petition_id }},
                returnReceiptNo: {!! json_encode($petition->receipt_no) !!},
                petitionDetails: {
                    receipt_no: {!! json_encode($petition->receipt_no) !!},
                    date: {!! json_encode($petition->date_of_petition_received) !!},
                    concerned_district_id: {!! json_encode(old('concerned_district_id')) !!} || (initialDraft?.petitionDetails?.concerned_district_id ?? originalPetitionDetails.concerned_district_id ?? ''),
                    nature: (function () {
                        const oldNature = {!! json_encode(old('nature_of_petition')) !!};
                        if (oldNature && oldNature !== 'General Inward' && validNatures.includes(oldNature)) return oldNature;
                        const draftNature = initialDraft?.petitionDetails?.nature;
                        if (draftNature && draftNature !== 'General Inward' && validNatures.includes(draftNature)) return draftNature;
                        return originalPetitionDetails.nature || '';
                    })(),
                    mode: {!! json_encode(old('mode_of_petition_received')) !!} || (initialDraft?.petitionDetails?.mode ?? originalPetitionDetails.mode),
                    mode_others: {!! json_encode(old('mode_others')) !!} || (initialDraft?.petitionDetails?.mode_others ?? originalPetitionDetails.mode_others),
                    unit_id: {!! json_encode(old('unit_id')) !!} || (initialDraft?.petitionDetails?.unit_id ?? originalPetitionDetails.unit_id),
                    petition_number_at_unit: {!! json_encode(old('petition_number_at_unit')) !!} || (initialDraft?.petitionDetails?.petition_number_at_unit ?? originalPetitionDetails.petition_number_at_unit),
                    date_of_petition_received_at_unit: {!! json_encode(old('date_of_petition_received_at_unit')) !!} || (initialDraft?.petitionDetails?.date_of_petition_received_at_unit ?? originalPetitionDetails.date_of_petition_received_at_unit),
                    description: {!! json_encode(old('description')) !!} || (initialDraft?.petitionDetails?.description ?? originalPetitionDetails.description),
                    proposed_action: {!! json_encode(old('proposed_action')) !!} || (initialDraft?.petitionDetails?.proposed_action ?? originalPetitionDetails.proposed_action)
                },
                complainants: initialComplainants,
                accused: oldAccused || (initialDraft?.accused && initialDraft.accused.length > 0 ? initialDraft.accused : originalAccused),
                deleted_uploads: [],

                // Duplicate Checking State
                duplicates: [],
                showDuplicateModal: false,
                linkedPetitionId: '{{ $petition->linked_petition_id }}' || null,
                isCheckingDuplicates: false,
                isLinkingDuplicate: false,
                debounceTimer: null,

                debouncedAutoSave() {
                    clearTimeout(this.autoSaveTimer);
                    this.autoSaveTimer = setTimeout(() => {
                        this.saveDraft();
                    }, 1500);
                },

                saveDraft() {
                    this.isSavingDraft = true;
                    const payload = {
                        type: this.draftType,
                        petition_id: this.draftPetitionId,
                        step: this.step,
                        form_data: {
                            petitionDetails: this.petitionDetails,
                            complainants: this.complainants,
                            accused: this.accused
                        }
                    };

                    try {
                        localStorage.setItem(this.localStorageKey, JSON.stringify({
                            step: this.step,
                            form_data: payload.form_data,
                            timestamp: new Date().toISOString()
                        }));
                    } catch (e) { }

                    fetch('{{ route('petitions.draft.save') }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}',
                            'Accept': 'application/json'
                        },
                        body: JSON.stringify(payload)
                    })
                        .then(res => res.json())
                        .then(data => {
                            this.isSavingDraft = false;
                            if (data.success) {
                                this.lastSavedText = data.saved_at || 'just now';
                                this.refreshIcons();
                            }
                        })
                        .catch(() => {
                            this.isSavingDraft = false;
                        });
                },

                confirmClearDraft() {
                    Swal.fire({
                        title: 'Discard Draft Changes?',
                        text: 'Are you sure you want to discard your draft changes? The form will reset to the original saved petition records.',
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonColor: '#e11d48',
                        cancelButtonColor: '#64748b',
                        confirmButtonText: 'Yes, Discard Draft',
                        cancelButtonText: 'Cancel',
                        customClass: {
                            popup: 'cpsp-swal-popup',
                            title: 'cpsp-swal-title',
                            confirmButton: 'cpsp-swal-confirm-btn'
                        }
                    }).then((result) => {
                        if (result.isConfirmed) {
                            this.clearDraft();
                        }
                    });
                },

                clearDraft() {
                    try {
                        localStorage.removeItem(this.localStorageKey);
                    } catch (e) { }

                    fetch('{{ route('petitions.draft.clear') }}', {
                        method: 'DELETE',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}',
                            'Accept': 'application/json'
                        },
                        body: JSON.stringify({
                            type: this.draftType,
                            petition_id: this.draftPetitionId
                        })
                    })
                        .finally(() => {
                            this.resetFormState();
                            if (window.showToast) {
                                window.showToast('success', 'Draft changes discarded. Reverted to original petition records.');
                            } else if (typeof Swal !== 'undefined') {
                                Swal.fire({
                                    title: 'Draft Discarded',
                                    text: 'The form has been reverted to saved petition records.',
                                    icon: 'success',
                                    timer: 1500,
                                    showConfirmButton: false
                                });
                            }
                        });
                },

                resetFormState() {
                    this.step = 1;
                    this.petitionDetails = JSON.parse(JSON.stringify(originalPetitionDetails));
                    this.complainants = JSON.parse(JSON.stringify(originalComplainants));
                    this.accused = JSON.parse(JSON.stringify(originalAccused));
                    this.formErrors = {};
                    this.lastSavedText = null;
                    this.hasRestoredDraft = false;
                    this.dismissedRestoredBanner = true;
                    this.scrollToTop();
                    this.refreshIcons();
                },

                init() {
                    this.$watch('petitionDetails', () => this.debouncedAutoSave(), { deep: true });
                    this.$watch('complainants', () => this.debouncedAutoSave(), { deep: true });
                    this.$watch('accused', () => this.debouncedAutoSave(), { deep: true });

                    this.$watch('petitionDetails.concerned_district_id', (newDistrict) => {
                        if (newDistrict && String(newDistrict).trim() !== '') {
                            delete this.formErrors['concerned_district_id'];
                        } else {
                            this.formErrors['concerned_district_id'] = 'Concerned district is required.';
                        }
                        this.formErrors = { ...this.formErrors };
                    });
                    this.$watch('petitionDetails.mode', (newMode) => {
                        if (newMode && String(newMode).trim() !== '') {
                            delete this.formErrors['mode_of_petition_received'];
                        }
                        if (!newMode || newMode.toLowerCase() !== 'unit') {
                            delete this.formErrors['unit_id'];
                            delete this.formErrors['date_of_petition_received_at_unit'];
                        }
                        if (newMode !== 'others') {
                            delete this.formErrors['mode_others'];
                        }
                        this.formErrors = { ...this.formErrors };
                    });
                    this.$watch('petitionDetails.unit_id', (newUnit) => {
                        if (newUnit && String(newUnit).trim() !== '') {
                            delete this.formErrors['unit_id'];
                            this.formErrors = { ...this.formErrors };
                        }
                    });
                    this.$watch('petitionDetails.mode_others', (newVal) => {
                        if (newVal && String(newVal).trim() !== '') {
                            delete this.formErrors['mode_others'];
                            this.formErrors = { ...this.formErrors };
                        }
                    });
                    this.$watch('petitionDetails.nature', (newNature) => {
                        if (newNature && String(newNature).trim() !== '' && newNature !== 'General Inward' && validNatures.includes(newNature)) {
                            delete this.formErrors['nature_of_petition'];
                        } else {
                            this.formErrors['nature_of_petition'] = 'This field is required.';
                        }
                        this.formErrors = { ...this.formErrors };
                    });
                    this.$watch('accused', () => {
                        if (this.step === 3) this.debouncedCheckDuplicates();
                    }, { deep: true });
                    this.$watch('complainants', () => {
                        if (this.step === 3) this.debouncedCheckDuplicates();
                    }, { deep: true });
                    this.$watch('petitionDetails.description', () => {
                        if (this.step === 3) this.debouncedCheckDuplicates();
                    });
                    this.$watch('petitionDetails.nature', () => {
                        if (this.step === 3) this.debouncedCheckDuplicates();
                    });
                    this.$watch('petitionDetails.concerned_district_id', () => {
                        if (this.step === 3) this.debouncedCheckDuplicates();
                    });
                    this.$watch('step', (newStep) => {
                        if (newStep === 3) this.debouncedCheckDuplicates();
                    });
                },

                debouncedCheckDuplicates() {
                    clearTimeout(this.debounceTimer);
                    this.debounceTimer = setTimeout(() => {
                        this.fetchDuplicates();
                    }, 1000);
                },

                fetchDuplicates() {
                    this.isCheckingDuplicates = true;
                    fetch('{{ route('petitions.checkDuplicates') }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}',
                            'Accept': 'application/json'
                        },
                        body: JSON.stringify({
                            complainants: this.complainants,
                            accused: this.accused,
                            description: this.petitionDetails.description,
                            nature_of_petition: this.petitionDetails.nature,
                            concerned_district_id: this.petitionDetails.concerned_district_id || null,
                            exclude_id: {{ $petition->petition_id }}
                        })
                    })
                        .then(res => res.json())
                        .then(data => {
                            // Filter out the current petition itself from duplicates
                            this.duplicates = data.filter(d => d.petition_id != {{ $petition->petition_id }});
                            this.isCheckingDuplicates = false;

                            this.$nextTick(() => {
                                if (typeof lucide !== 'undefined') {
                                    lucide.createIcons();
                                }
                            });
                        })
                        .catch(err => {
                            console.error('Error checking duplicates', err);
                            this.isCheckingDuplicates = false;
                        });
                },

                async linkPetition(number) {
                    if (this.isLinkingDuplicate) return;

                    this.isLinkingDuplicate = true;
                    try {
                        const response = await fetch('{{ route('petitions.linkDuplicate', $petition->hashid) }}', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                'Accept': 'application/json'
                            },
                            body: JSON.stringify({ original_receipt_no: number })
                        });
                        const data = await response.json();

                        if (!response.ok) {
                            const validationMessage = data.errors
                                ? Object.values(data.errors).flat().join(' ')
                                : data.message;
                            throw new Error(validationMessage || 'The petition could not be linked.');
                        }

                        this.showDuplicateModal = false;
                        const result = await Swal.fire({
                            title: 'Petition Linked!',
                            text: data.message,
                            icon: 'success',
                            confirmButtonText: 'OK',
                            confirmButtonColor: '#10b981',
                            allowOutsideClick: false
                        });

                        if (result.isConfirmed && data.redirect_url) {
                            window.location.assign(data.redirect_url);
                        }
                    } catch (error) {
                        Swal.fire({
                            title: 'Unable to Link Petition',
                            text: error.message || 'An unexpected error occurred.',
                            icon: 'error',
                            confirmButtonColor: '#e11d48'
                        });
                    } finally {
                        this.isLinkingDuplicate = false;
                    }
                },

                removeExistingUpload(id) {
                    Swal.fire({
                        title: 'Remove Document?',
                        text: 'Are you sure you want to remove this document? It will be permanently deleted once you update the petition.',
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonText: 'Yes, remove',
                        cancelButtonText: 'Cancel',
                        confirmButtonColor: '#ef4444',
                        cancelButtonColor: '#64748b',
                        reverseButtons: true,
                        customClass: {
                            popup: 'cpsp-swal-popup',
                            title: 'cpsp-swal-title',
                            htmlContainer: 'cpsp-swal-html',
                            confirmButton: 'cpsp-swal-confirm-btn',
                            cancelButton: 'cpsp-swal-cancel-btn'
                        }
                    }).then((result) => {
                        if (result.isConfirmed) {
                            this.deleted_uploads.push(id);
                            if (window.showToast) {
                                window.showToast('info', 'Document marked for removal.');
                            }
                        }
                    });
                },

                nextStep() {
                    if (this.validateStep(this.step)) {
                        if (this.step < 4) {
                            this.step++;
                            this.scrollToTop();
                            this.saveDraft();
                        }
                    }
                },
                prevStep() {
                    if (this.step > 1) {
                        this.step--;
                        this.scrollToTop();
                        this.saveDraft();
                    }
                },
                handleSubmit(event) {
                    if (!this.validateStep(1)) {
                        event.preventDefault();
                        this.step = 1;
                        this.scrollToTop();
                        if (window.showToast) {
                            window.showToast('error', 'Please fill in all required Petition Details before updating.');
                        }
                        return false;
                    }
                    if (!this.validateStep(2)) {
                        event.preventDefault();
                        this.step = 2;
                        this.scrollToTop();
                        if (window.showToast) {
                            window.showToast('error', 'Please fix errors in Complainant details before updating.');
                        }
                        return false;
                    }
                    if (!this.validateStep(3)) {
                        event.preventDefault();
                        this.step = 3;
                        this.scrollToTop();
                        if (window.showToast) {
                            window.showToast('error', 'Please fix errors in Suspect details before updating.');
                        }
                        return false;
                    }

                    try {
                        localStorage.removeItem(this.localStorageKey);
                    } catch (e) { }

                    return true;
                },
                validateStep(step) {
                    let isValid = true;
                    const formElements = document.getElementById('petitionFormElement').querySelectorAll('input, select, textarea');
                    formElements.forEach(el => {
                        const stepContainer = el.closest(`[x-show*="step === ${step}"]`);
                        if (stepContainer && el.name && !el.disabled) {
                            let customError = '';
                            if (el.value) {
                                if ((el.name.includes('[pincode]') || el.name === 'comp_pincode' || el.name === 'acc_pincode') && !/^\d{6}$/.test(el.value)) {
                                    customError = 'Pincode must be 6 digits.';
                                } else if ((el.name.includes('[phone]') || el.name === 'comp_phone' || el.name === 'acc_phone') && !/^\d{10}$/.test(el.value)) {
                                    customError = 'Phone number must be 10 digits.';
                                } else if ((el.name.includes('[pen_number]') || el.name === 'acc_pen_number') && !/^\d{6,7}$/.test(el.value)) {
                                    customError = 'PEN must be 6 or 7 digits.';
                                }
                            }

                            if (step === 2 || step === 3) {
                                if (step === 3 && el.name.includes('[department_id]')) {
                                    if (!el.value) {
                                        customError = 'Department is mandatory.';
                                    }
                                }
                                if (customError) {
                                    isValid = false;
                                    this.formErrors[el.name] = customError;
                                } else if (el.value && !el.checkValidity()) {
                                    isValid = false;
                                    if (el.validity.patternMismatch) {
                                        this.formErrors[el.name] = 'Invalid format.';
                                    } else if (el.validity.typeMismatch) {
                                        this.formErrors[el.name] = 'Please enter a valid value.';
                                    } else {
                                        this.formErrors[el.name] = el.validationMessage;
                                    }
                                } else {
                                    this.formErrors[el.name] = '';
                                }
                            } else {
                                if (customError) {
                                    isValid = false;
                                    this.formErrors[el.name] = customError;
                                } else if (!el.checkValidity()) {
                                    isValid = false;
                                    if (el.validity.valueMissing) {
                                        this.formErrors[el.name] = 'This field is required.';
                                    } else if (el.validity.rangeOverflow) {
                                        this.formErrors[el.name] = 'Date cannot be in the future.';
                                    } else if (el.validity.patternMismatch) {
                                        this.formErrors[el.name] = 'Invalid format.';
                                    } else if (el.validity.typeMismatch) {
                                        this.formErrors[el.name] = 'Please enter a valid value.';
                                    } else {
                                        this.formErrors[el.name] = el.validationMessage;
                                    }
                                } else {
                                    delete this.formErrors[el.name];
                                }
                            }
                        }
                    });

                    // Explicit check for step 1 required fields in Alpine model
                    if (step === 1) {
                        const step1Required = [
                            { key: 'concerned_district_id', name: 'concerned_district_id', message: 'Concerned district is required.' },
                            { key: 'nature', name: 'nature_of_petition', message: 'This field is required.' },
                            { key: 'mode', name: 'mode_of_petition_received', message: 'This field is required.' },
                            { key: 'description', name: 'description', message: 'This field is required.' }
                        ];
                        step1Required.forEach(f => {
                            const val = this.petitionDetails[f.key];
                            const isNatureInvalid = f.key === 'nature' && (!val || val === 'General Inward' || !validNatures.includes(val));
                            if (!val || String(val).trim() === '' || isNatureInvalid) {
                                this.formErrors[f.name] = f.message;
                                isValid = false;
                            } else if (this.formErrors[f.name] === f.message) {
                                delete this.formErrors[f.name];
                            }
                        });
                        if (this.petitionDetails.mode === 'others') {
                            if (!this.petitionDetails.mode_others || this.petitionDetails.mode_others.trim() === '') {
                                this.formErrors['mode_others'] = 'This field is required.';
                                isValid = false;
                            }
                        }
                        if (this.petitionDetails.mode && this.petitionDetails.mode.toLowerCase() === 'unit') {
                            if (!this.petitionDetails.unit_id || String(this.petitionDetails.unit_id).trim() === '') {
                                this.formErrors['unit_id'] = 'This field is required.';
                                isValid = false;
                            }
                            if (!this.petitionDetails.date_of_petition_received_at_unit || String(this.petitionDetails.date_of_petition_received_at_unit).trim() === '') {
                                this.formErrors['date_of_petition_received_at_unit'] = 'Date of Petition Received at Unit is required when Mode of Petition is Unit.';
                                isValid = false;
                            }
                        } else {
                            delete this.formErrors['unit_id'];
                            delete this.formErrors['date_of_petition_received_at_unit'];
                        }
                    } else if (step === 2) {
                        this.complainants.forEach((c, idx) => {
                            const nameField = `complainants[${idx}][name]`;
                            this.formErrors[nameField] = '';
                        });
                    } else if (step === 3) {
                        this.accused.forEach((a, idx) => {
                            const deptField = `accused[${idx}][department_id]`;
                            const nameField = `accused[${idx}][name]`;
                            this.formErrors[nameField] = '';
                            if (!a || !a.department_id) {
                                this.formErrors[deptField] = 'Department is mandatory.';
                                isValid = false;
                            } else {
                                this.formErrors[deptField] = '';
                            }
                        });
                    }

                    this.formErrors = { ...this.formErrors };

                    if (!isValid) {
                        this.$nextTick(() => {
                            const firstErrKey = Object.keys(this.formErrors).find(k => this.formErrors[k]);
                            if (firstErrKey) {
                                const el = document.querySelector(`[name="${firstErrKey}"]`);
                                if (el) {
                                    el.focus();
                                    el.scrollIntoView({ behavior: 'smooth', block: 'center' });
                                }
                            }
                        });
                    }

                    return isValid;
                },
                validateField(event) {
                    const el = event.target;
                    if (!el || !['INPUT', 'SELECT', 'TEXTAREA'].includes(el.tagName)) return;
                    if (!el.name) return;

                    const fieldName = el.name;
                    const fieldValue = el.value ? el.value.trim() : '';

                    const stepContainer = el.closest('[x-show*="step === 2"], [x-show*="step === 3"]');
                    if (stepContainer) {
                        if (fieldName.includes('[department_id]')) {
                            if (!fieldValue) {
                                this.formErrors[fieldName] = 'Department is mandatory.';
                            } else {
                                this.formErrors[fieldName] = '';
                            }
                            return;
                        }

                        if (fieldValue) {
                            if (fieldName.includes('[phone]') || fieldName === 'comp_phone' || fieldName === 'acc_phone') {
                                if (fieldValue && !/^\d{10}$/.test(fieldValue)) {
                                    this.formErrors[fieldName] = 'Phone number must be 10 digits.';
                                } else {
                                    this.formErrors[fieldName] = '';
                                }
                            } else if (fieldName.includes('[email]') || fieldName === 'comp_email' || fieldName === 'acc_email') {
                                if (fieldValue && !/^\S+@\S+\.\S+$/.test(fieldValue)) {
                                    this.formErrors[fieldName] = 'Please enter a valid email address.';
                                } else {
                                    this.formErrors[fieldName] = '';
                                }
                            } else if (fieldName.includes('[pincode]') || fieldName === 'comp_pincode' || fieldName === 'acc_pincode') {
                                if (!/^\d{6}$/.test(fieldValue)) {
                                    this.formErrors[fieldName] = 'Pincode must be 6 digits.';
                                } else {
                                    this.formErrors[fieldName] = '';
                                }
                            } else if (fieldName.includes('[pen_number]') || fieldName === 'acc_pen_number') {
                                if (!/^\d{6,7}$/.test(fieldValue)) {
                                    this.formErrors[fieldName] = 'PEN must be 6 or 7 digits.';
                                } else {
                                    this.formErrors[fieldName] = '';
                                }
                            } else if (fieldName.includes('[department_id]')) {
                                this.formErrors[fieldName] = '';
                            } else {
                                this.formErrors[fieldName] = '';
                            }
                        } else {
                            this.formErrors[fieldName] = '';
                        }
                        return;
                    }

                    if (fieldName === 'concerned_district_id') {
                        if (!fieldValue || String(fieldValue).trim() === '') {
                            this.formErrors[fieldName] = 'Concerned district is required.';
                        } else {
                            delete this.formErrors[fieldName];
                        }
                        this.formErrors = { ...this.formErrors };
                        return;
                    }
                    if (fieldName === 'nature_of_petition') {
                        if (!fieldValue || fieldValue === 'General Inward' || !validNatures.includes(fieldValue)) {
                            this.formErrors[fieldName] = 'This field is required.';
                        } else {
                            delete this.formErrors[fieldName];
                        }
                        this.formErrors = { ...this.formErrors };
                        return;
                    }
                    if (fieldName === 'mode_of_petition_received') {
                        if (!fieldValue) {
                            this.formErrors[fieldName] = 'This field is required.';
                        } else {
                            delete this.formErrors[fieldName];
                        }
                        this.formErrors = { ...this.formErrors };
                        return;
                    }
                    if (fieldName === 'unit_id') {
                        if (!fieldValue && this.petitionDetails.mode && this.petitionDetails.mode.toLowerCase() === 'unit') {
                            this.formErrors[fieldName] = 'This field is required.';
                        } else {
                            delete this.formErrors[fieldName];
                        }
                        this.formErrors = { ...this.formErrors };
                        return;
                    }
                    if (fieldName === 'mode_others') {
                        if (!fieldValue && this.petitionDetails.mode === 'others') {
                            this.formErrors[fieldName] = 'This field is required.';
                        } else {
                            delete this.formErrors[fieldName];
                        }
                        this.formErrors = { ...this.formErrors };
                        return;
                    }

                    if (fieldName === 'date_of_petition_received_at_unit') {
                        if (!fieldValue) {
                            this.formErrors[fieldName] = 'This field is required.';
                        } else {
                            const [year, month, day] = fieldValue.split('-').map(Number);
                            const selected = new Date(year, month - 1, day);
                            const today = new Date();
                            today.setHours(0, 0, 0, 0);
                            if (selected > today) {
                                this.formErrors[fieldName] = 'Date cannot be in the future.';
                            } else {
                                this.formErrors[fieldName] = '';
                            }
                        }
                    } else {
                        if (el.checkValidity()) {
                            this.formErrors[fieldName] = '';
                        } else {
                            if (el.validity.valueMissing) {
                                this.formErrors[fieldName] = 'This field is required.';
                            } else if (el.validity.rangeOverflow) {
                                this.formErrors[fieldName] = 'Date cannot be in the future.';
                            } else if (el.validity.patternMismatch) {
                                this.formErrors[fieldName] = 'Invalid format.';
                            } else if (el.validity.typeMismatch) {
                                this.formErrors[fieldName] = 'Please enter a valid value.';
                            } else {
                                this.formErrors[fieldName] = el.validationMessage;
                            }
                        }
                    }
                    this.formErrors = { ...this.formErrors };
                },
                clearError(event) {
                    const el = event.target;
                    if (!el || !['INPUT', 'SELECT', 'TEXTAREA'].includes(el.tagName)) return;
                    if (!el.name) return;

                    const fieldName = el.name;
                    const fieldValue = el.value ? el.value.trim() : '';

                    const stepContainer = el.closest('[x-show*="step === 2"], [x-show*="step === 3"]');
                    if (stepContainer) {
                        if (fieldName.includes('[phone]') || fieldName === 'comp_phone') {
                            if (fieldValue && /^\d{10}$/.test(fieldValue)) {
                                this.formErrors[fieldName] = '';
                            }
                        } else if (fieldName.includes('[pincode]') || fieldName === 'comp_pincode' || fieldName === 'acc_pincode') {
                            if (!fieldValue || /^\d{6}$/.test(fieldValue)) {
                                this.formErrors[fieldName] = '';
                            } else {
                                this.formErrors[fieldName] = 'Pincode must be 6 digits.';
                            }
                        } else if (fieldName.includes('[pen_number]') || fieldName === 'acc_pen_number') {
                            if (!fieldValue || /^\d{6,7}$/.test(fieldValue)) {
                                this.formErrors[fieldName] = '';
                            }
                        } else if (fieldName.includes('[name]') || fieldName === 'comp_name') {
                            this.formErrors[fieldName] = '';
                        } else {
                            if (fieldValue) {
                                this.formErrors[fieldName] = '';
                            }
                        }
                    } else {
                        if (fieldName === 'concerned_district_id') {
                            if (fieldValue) {
                                delete this.formErrors[fieldName];
                                this.formErrors = { ...this.formErrors };
                            }
                            return;
                        }
                        if (fieldName === 'nature_of_petition') {
                            if (fieldValue && fieldValue !== 'General Inward' && validNatures.includes(fieldValue)) {
                                delete this.formErrors[fieldName];
                                this.formErrors = { ...this.formErrors };
                            }
                            return;
                        }
                        if (fieldName === 'mode_of_petition_received' || fieldName === 'unit_id' || fieldName === 'mode_others') {
                            if (fieldValue) {
                                delete this.formErrors[fieldName];
                                this.formErrors = { ...this.formErrors };
                            }
                            return;
                        }
                        if (fieldValue || !el.hasAttribute('required')) {
                            delete this.formErrors[fieldName];
                        }
                    }
                    this.formErrors = { ...this.formErrors };
                },
                setStep(target) {
                    // Prevent moving forward if Step 1 is invalid
                    if (target > 1 && !this.validateStep(1)) {
                        this.step = 1;
                        this.scrollToTop();
                        return;
                    }
                    if (target < this.step || this.validateStep(this.step)) {
                        if (target >= 1 && target <= 4) {
                            this.step = target;
                            this.scrollToTop();
                            this.saveDraft();
                        }
                    }
                },
                scrollToTop() {
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                    this.refreshIcons();
                },
                formatReceiptNo() {
                    const val = (this.petitionDetails.receipt_no || '').trim();
                    if (!val) return;
                    const currentYear = new Date().getFullYear();
                    // If no slash present, append current year
                    if (!val.includes('/')) {
                        this.petitionDetails.receipt_no = `${val}/${currentYear}`;
                    } else if (val.endsWith('/')) {
                        // Trailing slash — append the year
                        this.petitionDetails.receipt_no = `${val}${currentYear}`;
                    }
                    // Otherwise: already has /YYYY or custom format — leave as-is
                },
                addComplainant() {
                    this.complainants.push({
                        id: Date.now(), name: '', phone: '', email: '',
                        addresses: [{ address_type: 'Permanent', address: '', district_id: '', pincode: '' }]
                    });
                    this.refreshIcons();
                },
                removeComplainant(index) {
                    if (this.complainants.length > 1) this.complainants.splice(index, 1);
                },
                addComplainantAddress(compIndex) {
                    if (this.complainants[compIndex].addresses.length < 3) {
                        const existingTypes = this.complainants[compIndex].addresses.map(a => a.address_type);
                        const allTypes = ['Permanent', 'Temporary', 'Office'];
                        const nextType = allTypes.find(t => !existingTypes.includes(t)) || 'Temporary';

                        this.complainants[compIndex].addresses.push({ address_type: nextType, address: '', district_id: '', pincode: '' });
                        this.refreshIcons();
                    }
                },
                removeComplainantAddress(compIndex, addrIndex) {
                    if (this.complainants[compIndex].addresses.length > 1) {
                        this.complainants[compIndex].addresses.splice(addrIndex, 1);
                    }
                },
                addAccused() {
                    const last = this.accused[this.accused.length - 1];
                    if (!last || last.name.trim() !== '') {
                        this.accused.push({
                            id: Date.now(), entity_type: 'Person', designation_id: '', department_id: '', name: '', phone: '', pen_number: '',
                            addresses: [{ address_type: 'Permanent', address: '', district_id: '', pincode: '' }]
                        });
                        this.refreshIcons();
                    }
                },
                removeAccused(index) {
                    if (this.accused.length > 1) this.accused.splice(index, 1);
                },
                clearAccused(index) {
                    if (this.accused[index]) {
                        this.accused[index].name = '';
                        this.accused[index].designation_id = '';
                        this.accused[index].department_id = '';
                        this.accused[index].phone = '';
                        this.accused[index].pen_number = '';
                        this.accused[index].addresses = [{ address_type: 'Permanent', address: '', district_id: '', pincode: '' }];
                        delete this.formErrors[`accused[${index}][name]`];
                        delete this.formErrors[`accused[${index}][department_id]`];
                        this.refreshIcons();
                    }
                },
                onAccusedNameChange(index) {
                    delete this.formErrors[`accused[${index}][name]`];
                },
                changeEntityType(accIndex, newType) {
                    let acc = this.accused[accIndex];
                    acc.entity_type = newType;
                    if (newType === 'Firm') {
                        if (acc.addresses.length > 0 && acc.addresses[0].address_type === 'Permanent') {
                            acc.addresses[0].address_type = 'Office';
                        }
                    } else {
                        if (acc.addresses.length > 0 && acc.addresses[0].address_type === 'Office') {
                            acc.addresses[0].address_type = 'Permanent';
                        }
                    }
                    this.refreshIcons();
                },
                addAccusedAddress(accIndex) {
                    if (this.accused[accIndex].addresses.length < 3) {
                        const existingTypes = this.accused[accIndex].addresses.map(a => a.address_type);
                        const allTypes = ['Permanent', 'Temporary', 'Office'];
                        const nextType = allTypes.find(t => !existingTypes.includes(t)) || 'Temporary';

                        this.accused[accIndex].addresses.push({ address_type: nextType, address: '', district_id: '', pincode: '' });
                        this.refreshIcons();
                    }
                },
                removeAccusedAddress(accIndex, addrIndex) {
                    if (this.accused[accIndex].addresses.length > 1) {
                        this.accused[accIndex].addresses.splice(addrIndex, 1);
                    }
                },
                refreshIcons() {
                    if (typeof lucide !== 'undefined') {
                        this.$nextTick(() => { lucide.createIcons(); });
                    }
                }
            }
        }
    </script>
@endsection