@extends(auth()->user()->canAccess('access admin dashboard') && !session('is_impersonating_seat') ? 'layouts.admin' : 'layouts.user')
@section('container_width', 'max-w-full')

@section('content')
    @php
        $unitsList = $units ?? \App\Models\Unit::orderBy('unit_name')->get();
        $draftData = isset($draft) && $draft ? $draft->form_data : null;
        $draftStep = isset($draft) && $draft ? $draft->step : null;
        $draftSavedAt = isset($draft) && $draft ? $draft->updated_at->format('d M, Y h:i A') : null;
    @endphp
    <div class="space-y-6" x-data="petitionForm()">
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
                <div class="flex items-center gap-4 z-10">
                    <div
                        class="flex items-center justify-center w-12 h-12 rounded-xl bg-teal-500/10 border border-teal-400/20 text-teal-400 shadow-inner shrink-0">
                        <i data-lucide="scroll-text" class="w-6 h-6"></i>
                    </div>
                    <div class="text-center sm:text-left">
                        <h1 class="text-2xl sm:text-3xl font-black text-white tracking-tight mb-1">
                            New Petition
                        </h1>
                        <p class="text-slate-300 font-medium max-w-2xl text-sm">
                            Register a new petition with all necessary details.
                        </p>
                    </div>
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
                        title="Clear all saved draft data and reset form">
                        <i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i>
                        <span>Reset Form</span>
                    </button>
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
                    <p class="text-sm font-bold text-white">Draft Restored</p>
                    <p class="text-xs text-indigo-200"
                        x-text="'Your previously entered data' + (lastSavedText ? ' from ' + lastSavedText : '') + ' has been automatically restored. You can continue editing or reset.'">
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




        @if ($errors->any())
            <div
                class="bg-rose-50 border-l-4 border-rose-500 p-4 rounded-r-xl shadow-sm mb-6 animate-in fade-in slide-in-from-top-2">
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

        @if (session('error'))
            <div
                class="bg-rose-50 border-l-4 border-rose-500 p-4 rounded-r-xl shadow-sm mb-6 animate-in fade-in slide-in-from-top-2">
                <div class="flex items-start gap-3">
                    <i data-lucide="alert-circle" class="w-5 h-5 text-rose-600 shrink-0 mt-0.5"></i>
                    <div>
                        <h3 class="text-sm font-bold text-rose-800 mb-1">Error</h3>
                        <p class="text-sm text-rose-700">{{ session('error') }}</p>
                    </div>
                </div>
            </div>
        @endif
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
                    <button type="button" @click="step >= 2 ? setStep(2) : null"
                        class="flex-1 flex flex-col items-center gap-3 focus:outline-none group bg-transparent"
                        :class="{ 'cursor-not-allowed': step < 2 }">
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
                    <button type="button" @click="step >= 3 ? setStep(3) : null"
                        class="flex-1 flex flex-col items-center gap-3 focus:outline-none group bg-transparent"
                        :class="{ 'cursor-not-allowed': step < 3 }">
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
                    <button type="button" @click="step >= 4 ? setStep(4) : null"
                        class="flex-1 flex flex-col items-center gap-3 focus:outline-none group bg-transparent"
                        :class="{ 'cursor-not-allowed': step < 4 }">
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
        <form method="POST" action="{{ route('petitions.store') }}" enctype="multipart/form-data"
            class="bg-white rounded-2xl shadow-sm border border-slate-200" id="petitionFormElement" novalidate
            @submit="handleSubmit($event)" @focusout="validateField($event)" @input="clearError($event)"
            @change="clearError($event)">
            @csrf
            <input type="hidden" name="step" :value="step">


            <!-- STEP 1: Petition Details -->
            <div x-show="step === 1" x-transition:enter="transition ease-out duration-300"
                x-transition:enter-start="opacity-0 translate-y-2" x-transition:enter-end="opacity-100 translate-y-0"
                class="p-8 sm:p-10">

                <div class="mb-8 border-b border-slate-100 pb-5">
                    {{-- <h2 class="text-lg font-bold text-slate-900 flex items-center gap-2">
                        <i data-lucide="file-text" class="w-5 h-5 text-indigo-600"></i> Section 1: Petition Overview
                    </h2>
                    <p class="text-sm text-slate-500 mt-1">Provide the fundamental details of the petition received.</p>
                    --}}
                </div>

                <div class="space-y-8">
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                        <div>
                            <x-input label="Receipt No *" name="receipt_no" x-model="petitionDetails.receipt_no" required
                                placeholder="Ex. 12589/{{ now()->year }}" @input="count = $event.target.value.length"
                                @blur="formatReceiptNo(); validateField($event); checkPetitionNumberUniqueness(petitionDetails.receipt_no)" />
                        </div>
                        <div>
                            <x-input type="date" placeholder="DD-MM-YYYY" label="Date of Receipt *"
                                name="date_of_petition_received" x-model="petitionDetails.date" required
                                max="{{ now()->timezone(config('app.timezone', 'Asia/Kolkata'))->format('Y-m-d') }}" />
                        </div>
                        <div>
                            <x-select label="Concerned District *" name="concerned_district_id"
                                x-model="petitionDetails.concerned_district_id" required
                                :selected="old('concerned_district_id')" :options="['' => 'Select Concerned District'] + $districts->pluck('display_name', 'district_id')->toArray()" />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <x-select label="Nature of Petition *" name="nature_of_petition"
                                x-model="petitionDetails.nature" required :selected="old('nature_of_petition')"
                                :options="['' => 'Select Category', 'Amassment of Wealth' => 'Amassment of Wealth', 'Bribery' => 'Bribery', 'Misuse of authority' => 'Misuse of authority', 'Fraud / financial irregularities' => 'Fraud / financial irregularities', 'Serious negligence' => 'Serious negligence', 'others' => 'Others']" />
                        </div>
                        <div>
                            <x-select label="Mode of Petition *" name="mode_of_petition_received"
                                x-model="petitionDetails.mode" required :selected="old('mode_of_petition_received')"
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
                                    <option value="{{ $unitItem->unit_id }}" {{ old('unit_id') == $unitItem->unit_id ? 'selected' : '' }}>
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
                                x-model="petitionDetails.petition_number_at_unit"
                                value="{{ old('petition_number_at_unit') }}" maxlength="30"
                                placeholder="Enter Petition Reference Number at Unit"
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
                                value="{{ old('date_of_petition_received_at_unit') }}"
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

                    <x-file-upload name="evidence_files[]" label="Supporting Evidence (Attachments)" :multiple="true" />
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

                <div class="mb-8 border-b border-slate-100 pb-5">
                    {{-- <h2 class="text-lg font-bold text-slate-900 flex items-center gap-2">
                        <i data-lucide="user" class="w-5 h-5 text-indigo-600"></i> Section 2: Complainant Details
                    </h2>
                    <p class="text-sm text-slate-500 mt-1">Add one or more primary applicants filing this petition.</p> --}}
                </div>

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
                                        <x-input label="Phone Number (Optional)" name="comp_phone"
                                            x-bind:name="`complainants[${index}][phone]`" x-model="comp.phone"
                                            placeholder="Mobile Number" />
                                    </div>
                                    <div>
                                        <x-input label="Email" name="comp_email"
                                            x-bind:name="`complainants[${index}][email]`" x-model="comp.email" type="email"
                                            placeholder="Email Address" />
                                    </div>
                                </div>
                            </div>

                            <!-- Nested Addresses -->
                            <div>
                                <h4
                                    class="text-sm font-bold text-slate-800 flex items-center gap-2 mb-4 border-b border-slate-100 pb-2">
                                    <i data-lucide="map-pin" class="w-4 h-4 text-indigo-600"></i> Complainant Address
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
                                                    <x-select label="Address Type"
                                                        x-bind:name="`complainants[${index}][addresses][${addrIndex}][address_type]`"
                                                        x-model="addr.address_type">
                                                        <option value="Permanent"
                                                            :disabled="comp.addresses.some((a, i) => i !== addrIndex && a.address_type === 'Permanent')"
                                                            class="font-semibold text-slate-900 bg-white">Permanent</option>
                                                        <option value="Temporary"
                                                            :disabled="comp.addresses.some((a, i) => i !== addrIndex && a.address_type === 'Temporary')"
                                                            class="font-semibold text-slate-900 bg-white">Temporary</option>
                                                        <option value="Office"
                                                            :disabled="comp.addresses.some((a, i) => i !== addrIndex && a.address_type === 'Office')"
                                                            class="font-semibold text-slate-900 bg-white">Office</option>
                                                    </x-select>
                                                </div>
                                                <div class="min-w-0 md:col-span-4 xl:col-span-5">
                                                    <x-input label="Address" name="comp_address"
                                                        x-bind:name="`complainants[${index}][addresses][${addrIndex}][address]`"
                                                        x-model="addr.address"
                                                        placeholder="House/Building Name, Locality" />
                                                </div>
                                                <div class="min-w-0 md:col-span-4 xl:col-span-3">
                                                    <x-select label="District"
                                                        x-bind:name="`complainants[${index}][addresses][${addrIndex}][district_id]`"
                                                        x-model="addr.district_id" placeholder="Select District"
                                                        class="min-w-0 pr-10 text-left" :options="($addressDistricts ?? $districts->reject->isStatewide())->pluck('display_name', 'district_id')->toArray()" />
                                                </div>
                                                <div class="min-w-0 md:col-span-2 xl:col-span-2">
                                                    <x-input label="Pincode" name="comp_pincode"
                                                        x-bind:name="`complainants[${index}][addresses][${addrIndex}][pincode]`"
                                                        x-model="addr.pincode" placeholder="Code" />
                                                </div>
                                            </div>
                                        </div>
                                    </template>
                                </div>

                                <div class="mt-4"
                                    x-show="comp.addresses.length < 3 && comp.addresses[comp.addresses.length - 1].address.trim() !== ''">
                                    <button type="button" @click="addComplainantAddress(index)"
                                        class="text-sm font-bold text-indigo-600 hover:text-indigo-700 bg-white hover:bg-indigo-50/50 px-4 py-2 rounded-lg border border-slate-200 flex items-center gap-2 transition-all shadow-sm">
                                        <i data-lucide="plus" class="w-4 h-4"></i> Add Additional Address
                                    </button>
                                </div>
                            </div>
                        </div>
                </div>
                </template>

                <div class="pt-2 text-center" x-show="complainants[complainants.length - 1].name.trim() !== ''">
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

    <div x-show="step === 3" x-transition:enter="transition ease-out duration-300"
        x-transition:enter-start="opacity-0 translate-y-2" x-transition:enter-end="opacity-100 translate-y-0"
        class="p-8 sm:p-10" style="display: none;">

        <!-- Duplicate Detection Banner -->
        @if(Auth::user()->canAccess('view duplicate warnings'))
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
                @if(Auth::user()->canAccess('link petitions'))
                    <button type="button" @click="showDuplicateModal = true" style="background-color: #f59e0b; color: white;"
                        class="whitespace-nowrap text-xs font-bold px-4 py-2 rounded-lg shadow-sm hover:opacity-90 transition-opacity">
                        View & Link Duplicates
                    </button>
                @endif
            </div>
        @endif

        <input type="hidden" name="linked_petition_id" :value="linkedPetitionId">

        <div class="mb-8 border-b border-slate-100 pb-5">
            {{-- <h2 class="text-lg font-bold text-slate-900 flex items-center gap-2">
                <i data-lucide="users" class="w-5 h-5 text-indigo-600"></i> Section 3: Suspect Details
            </h2>
            <p class="text-sm text-slate-500 mt-1">Add one or more accused individuals regarding this petition.</p> --}}
        </div>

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
                                <i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i> Clear Suspect Details
                            </button>
                            <button type="button" @click="removeAccused(index)" x-show="accused.length > 1"
                                class="text-rose-700 hover:text-rose-800 text-xs font-bold flex items-center gap-1 bg-rose-50 hover:bg-rose-100 border border-rose-300 px-3 py-1.5 rounded-lg transition-colors">
                                <i data-lucide="trash-2" class="w-3.5 h-3.5"></i> Remove
                            </button>
                        </div>
                    </div>

                    <div class="p-6 pt-7">
                        <div class="space-y-6 mb-8">
                            <!-- Row 1: Name, Phone, and optional PEN -->
                            <div class="grid gap-6 grid-cols-1"
                                :class="acc.entity_type === 'Person' ? 'md:grid-cols-3' : 'md:grid-cols-2'">
                                <div x-show="acc.entity_type === 'Person'">
                                    <x-input label="Full Name" name="acc_name" x-bind:name="`accused[${index}][name]`"
                                        x-model="acc.name" @input="onAccusedNameChange(index)" placeholder="Full Name" />
                                </div>
                                <div x-show="acc.entity_type === 'Firm'">
                                    <x-input label="Firm / Project Name" name="acc_firm_name"
                                        x-bind:name="`accused[${index}][name]`" x-model="acc.name"
                                        @input="onAccusedNameChange(index)" placeholder="Firm / Project Name" />
                                </div>
                                <div>
                                    <x-input label="Phone Number" name="acc_phone" x-bind:name="`accused[${index}][phone]`"
                                        x-model="acc.phone" placeholder="Mobile Number" />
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
                                        x-bind:name="`accused[${index}][designation_id]`" x-model="acc.designation_id"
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
                                <i data-lucide="map-pin" class="w-4 h-4 text-indigo-600"></i> Suspect Addresses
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
                                                <x-select label="Address Type"
                                                    x-bind:name="`accused[${index}][addresses][${addrIndex}][address_type]`"
                                                    x-model="addr.address_type"
                                                    x-bind:class="acc.entity_type === 'Firm' ? 'pointer-events-none bg-slate-100 text-slate-700 font-semibold' : ''"
                                                    x-bind:tabindex="acc.entity_type === 'Firm' ? '-1' : '0'">
                                                    <option value="Permanent"
                                                        :disabled="acc.entity_type === 'Firm' || acc.addresses.some((a, i) => i !== addrIndex && a.address_type === 'Permanent')"
                                                        x-show="acc.entity_type !== 'Firm'"
                                                        class="font-semibold text-slate-900 bg-white">Permanent</option>
                                                    <option value="Temporary"
                                                        :disabled="acc.entity_type === 'Firm' || acc.addresses.some((a, i) => i !== addrIndex && a.address_type === 'Temporary')"
                                                        x-show="acc.entity_type !== 'Firm'"
                                                        class="font-semibold text-slate-900 bg-white">Temporary</option>
                                                    <option value="Office"
                                                        :disabled="acc.entity_type !== 'Firm' && acc.addresses.some((a, i) => i !== addrIndex && a.address_type === 'Office')"
                                                        class="font-semibold text-slate-900 bg-white">Office</option>
                                                </x-select>
                                            </div>
                                            <div class="min-w-0 md:col-span-4 xl:col-span-5">
                                                <x-input label="Address" name="acc_address"
                                                    x-bind:name="`accused[${index}][addresses][${addrIndex}][address]`"
                                                    x-model="addr.address" placeholder="House/Building Name, Locality" />
                                            </div>
                                            <div class="min-w-0 md:col-span-4 xl:col-span-3">
                                                <x-select label="District"
                                                    x-bind:name="`accused[${index}][addresses][${addrIndex}][district_id]`"
                                                    x-model="addr.district_id" placeholder="Select District"
                                                    class="min-w-0 pr-10 text-left" :options="($addressDistricts ?? $districts->reject->isStatewide())->pluck('display_name', 'district_id')->toArray()" />
                                            </div>
                                            <div class="min-w-0 md:col-span-2 xl:col-span-2">
                                                <x-input label="Pincode" name="acc_pincode"
                                                    x-bind:name="`accused[${index}][addresses][${addrIndex}][pincode]`"
                                                    x-model="addr.pincode" placeholder="Code" />
                                            </div>
                                        </div>
                                    </div>
                                </template>
                            </div>

                            <div class="mt-4"
                                <x-show="acc.entity_type !== 'Firm' && acc.addresses.length < 3 && acc.addresses[acc.addresses.length - 1].address.trim() !== ''">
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
                x-show="accused[accused.length - 1].department_id || (accused[accused.length - 1].name && accused[accused.length - 1].name.trim() !== '')">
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
                Finalize Details <i data-lucide="arrow-right" class="w-4 h-4"></i>
            </button>
        </div>
    </div>

    <!-- STEP 4: Complete -->
    <div x-show="step === 4" x-transition:enter="transition ease-out duration-300"
        x-transition:enter-start="opacity-0 translate-y-2" x-transition:enter-end="opacity-100 translate-y-0"
        class="p-8 sm:p-10" style="display: none;">

        <div x-show="!showPreview" class="relative">
            <div class="max-w-2xl mx-auto py-8">


                <div class="bg-slate-50 p-6 rounded-xl border border-slate-200 mb-8">
                    <x-textarea label="Proposed Action" name="proposed_action" x-model="petitionDetails.proposed_action"
                        rows="4" placeholder="Enter the remarks/notes here..." />
                </div>

                <div class="flex gap-4 mb-4">
                    <button type="button" @click="togglePreview()"
                        class="w-full px-6 py-3 text-sm font-bold text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50 shadow-sm flex items-center justify-center gap-2 transition-all">
                        <i data-lucide="eye" class="w-4 h-4"></i> Full-Preview
                    </button>
                </div>

                <div class="flex justify-between items-center py-6 border-t border-slate-200 mt-6">
                    <button type="button" @click="prevStep()"
                        class="px-6 py-2.5 text-sm font-bold text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50 hover:text-slate-900 transition-all flex items-center gap-2">
                        <i data-lucide="arrow-left" class="w-4 h-4"></i> Edit Petition
                    </button>
                    <button type="submit"
                        class="px-8 py-2.5 text-sm font-bold text-white bg-slate-900 rounded-lg shadow-md hover:bg-slate-800 focus:ring-4 focus:ring-slate-900/20 transition-all flex items-center gap-2">
                        <i data-lucide="shield-check" class="w-4 h-4"></i> Submit Petition
                    </button>
                </div>
            </div>
        </div>

        <!-- Modern Catchy Preview Section -->
        <div x-show="showPreview" x-transition:enter="transition ease-out duration-300"
            x-transition:enter-start="opacity-0 translate-y-4 scale-[0.98]"
            x-transition:enter-end="opacity-100 translate-y-0 scale-100" style="display: none;"
            class="text-left bg-white rounded-2xl shadow-2xl shadow-indigo-500/10 border border-slate-200 relative overflow-hidden mt-8">

            <!-- Premium Header -->
            <div
                class="bg-gradient-to-r from-slate-900 via-indigo-950 to-slate-900 border-b border-indigo-900/50 relative overflow-hidden">
                <div
                    class="absolute top-0 right-0 -mt-10 -mr-10 w-40 h-40 bg-indigo-500 opacity-20 blur-3xl rounded-full pointer-events-none">
                </div>
                <div
                    class="absolute bottom-0 left-1/4 w-32 h-32 bg-blue-500 opacity-20 blur-3xl rounded-full pointer-events-none">
                </div>

                <div class="px-8 py-8 relative z-10 flex justify-between items-center text-white">
                    <div class="flex items-center gap-5">
                        <div class="bg-white/10 p-3 rounded-2xl backdrop-blur-md border border-white/20 shadow-inner">
                            <i data-lucide="shield-check" class="w-8 h-8 text-indigo-200"></i>
                        </div>
                        <div>
                            <h3 class="text-2xl font-black tracking-tight">Verification Summary</h3>
                            <p class="text-indigo-200 text-sm font-medium mt-1 flex items-center gap-2">
                                <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                                Ready for Final Authorization
                            </p>
                        </div>
                    </div>
                    <button type="button" @click="togglePreview()"
                        class="p-2.5 bg-white/5 hover:bg-white/10 border border-white/10 rounded-full text-indigo-100 transition-all backdrop-blur-sm focus:outline-none focus:ring-2 focus:ring-white/20">
                        <i data-lucide="x" class="w-5 h-5"></i>
                    </button>
                </div>
            </div>

            <div class="p-8 sm:p-10 bg-slate-50/50 space-y-12">

                <!-- 1. Petition Overview Panel -->
                <div class="relative">
                    <div class="flex items-center gap-4 mb-6">
                        <div
                            class="flex items-center justify-center w-8 h-8 rounded-full bg-indigo-100 text-indigo-700 font-bold text-sm shadow-sm border border-indigo-200 ring-4 ring-white z-10">
                            1</div>
                        <h4 class="text-lg font-bold text-slate-900">Petition Outline</h4>
                        <div class="flex-1 h-px bg-slate-200"></div>
                    </div>

                    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                        <div
                            class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 divide-y sm:divide-y-0 sm:divide-x divide-slate-100">
                            <div class="p-5">
                                <p
                                    class="text-[11px] font-bold text-slate-600 uppercase tracking-widest mb-1.5 flex items-center gap-1.5">
                                    <i data-lucide="hash" class="w-3.5 h-3.5"></i> Record Number
                                </p>
                                <p class="text-base font-bold text-slate-900 font-mono bg-slate-50 inline-block px-2 py-1 rounded"
                                    x-text="petitionDetails.receipt_no || 'Pending...'"></p>
                            </div>
                            <div class="p-5">
                                <p
                                    class="text-[11px] font-bold text-slate-600 uppercase tracking-widest mb-1.5 flex items-center gap-1.5">
                                    <i data-lucide="calendar" class="w-3.5 h-3.5"></i> Log Date
                                </p>
                                <p class="text-base font-semibold text-slate-900" x-text="petitionDetails.date || '-'"></p>
                            </div>
                            <div class="p-5">
                                <p
                                    class="text-[11px] font-bold text-slate-600 uppercase tracking-widest mb-1.5 flex items-center gap-1.5">
                                    <i data-lucide="map-pin" class="w-3.5 h-3.5 text-rose-500"></i> District
                                </p>
                                <p class="text-base font-semibold text-slate-900"
                                    x-text="districtNames[petitionDetails.concerned_district_id] || '-'">
                                </p>
                            </div>
                            <div class="p-5">
                                <p
                                    class="text-[11px] font-bold text-slate-600 uppercase tracking-widest mb-1.5 flex items-center gap-1.5">
                                    <i data-lucide="alert-triangle" class="w-3.5 h-3.5"></i> Nature
                                </p>
                                <p class="text-base font-semibold text-slate-900" x-text="petitionDetails.nature || '-'">
                                </p>
                            </div>
                            <div class="p-5">
                                <p
                                    class="text-[11px] font-bold text-slate-600 uppercase tracking-widest mb-1.5 flex items-center gap-1.5">
                                    <i data-lucide="radio" class="w-3.5 h-3.5"></i> Origin Mode
                                </p>
                                <template x-if="petitionDetails.mode === 'others'">
                                    <p class="text-base font-semibold text-slate-900" x-text="petitionDetails.mode_others">
                                    </p>
                                </template>
                                <template x-if="petitionDetails.mode !== 'others'">
                                    <p class="text-base font-semibold text-slate-900 capitalize"
                                        x-text="petitionDetails.mode || '-'"></p>
                                </template>
                            </div>
                            <template x-if="petitionDetails.mode && petitionDetails.mode.toLowerCase() === 'unit'">
                                <div class="p-5 border-t sm:border-t-0 sm:border-l border-slate-100">
                                    <p
                                        class="text-[11px] font-bold text-slate-600 uppercase tracking-widest mb-1.5 flex items-center gap-1.5">
                                        <i data-lucide="building-2" class="w-3.5 h-3.5"></i> Concerned Unit
                                    </p>
                                    <p class="text-base font-semibold text-slate-900"
                                        x-text="unitNames[petitionDetails.unit_id] || '-'"></p>
                                </div>
                            </template>
                            <template x-if="petitionDetails.mode && petitionDetails.mode.toLowerCase() === 'unit'">
                                <div class="p-5 border-t sm:border-t-0 sm:border-l border-slate-100">
                                    <p
                                        class="text-[11px] font-bold text-slate-600 uppercase tracking-widest mb-1.5 flex items-center gap-1.5">
                                        <i data-lucide="clipboard-list" class="w-3.5 h-3.5"></i> Petition Number at Unit
                                    </p>
                                    <p class="text-base font-semibold text-slate-900"
                                        x-text="petitionDetails.petition_number_at_unit || '-'"></p>
                                </div>
                            </template>
                            <template x-if="petitionDetails.mode && petitionDetails.mode.toLowerCase() === 'unit'">
                                <div class="p-5 border-t sm:border-t-0 sm:border-l border-slate-100">
                                    <p
                                        class="text-[11px] font-bold text-slate-600 uppercase tracking-widest mb-1.5 flex items-center gap-1.5">
                                        <i data-lucide="calendar" class="w-3.5 h-3.5"></i> Received at Unit Date
                                    </p>
                                    <p class="text-base font-semibold text-slate-900"
                                        x-text="petitionDetails.date_of_petition_received_at_unit || '-'"></p>
                                </div>
                            </template>
                        </div>
                        <div class="p-6 bg-slate-50 border-t border-slate-100">
                            <p
                                class="text-[11px] font-bold text-indigo-500 uppercase tracking-widest mb-2 flex items-center gap-1.5">
                                <i data-lucide="align-left" class="w-3.5 h-3.5"></i> Registered Description
                            </p>
                            <p class="text-sm font-medium text-slate-700 leading-relaxed max-w-4xl"
                                x-text="petitionDetails.description || 'No description explicitly provided.'"></p>
                        </div>
                    </div>
                </div>

                <!-- 2. Parties Involved Grid -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-10">

                    <!-- Complainants Column -->
                    <div class="relative">
                        <div class="flex items-center gap-4 mb-6">
                            <div
                                class="flex items-center justify-center w-8 h-8 rounded-full bg-blue-100 text-blue-700 font-bold text-sm shadow-sm border border-blue-200 ring-4 ring-white z-10">
                                2</div>
                            <h4 class="text-lg font-bold text-slate-900">Complainants</h4>
                            <div class="flex-1 h-px bg-slate-200"></div>
                        </div>

                        <div class="space-y-4">
                            <template x-for="(comp, idx) in complainants" :key="idx">
                                <div class="bg-white rounded-xl border border-blue-100 shadow-sm overflow-hidden transition-all hover:border-blue-300"
                                    x-show="comp.name">
                                    <div
                                        class="bg-blue-50/50 px-5 py-3 border-b border-blue-50 flex justify-between items-center">
                                        <div class="flex items-center gap-3">
                                            <div
                                                class="w-8 h-8 bg-blue-100 text-blue-600 rounded-full flex justify-center items-center text-xs font-bold ring-2 ring-white">
                                                C</div>
                                            <h5 class="font-bold text-slate-800 text-base" x-text="comp.name"></h5>
                                        </div>
                                        <span
                                            class="text-[10px] bg-white text-blue-600 border border-blue-200 px-2 py-1 rounded-md font-bold uppercase tracking-wider"
                                            x-text="`ID: 0${idx+1}`"></span>
                                    </div>
                                    <div class="p-5">
                                        <div class="flex flex-wrap gap-x-8 gap-y-4 mb-4">
                                            <div>
                                                <p
                                                    class="text-[11px] font-bold text-slate-600 uppercase tracking-widest mb-1">
                                                    Contact</p>
                                                <p class="text-sm font-semibold text-slate-900"
                                                    x-text="comp.phone || 'N/A'"></p>
                                                <p class="text-xs text-slate-600 font-medium">Email</p>
                                                <p class="text-sm font-semibold text-slate-900"
                                                    x-text="comp.email || 'N/A'"></p>
                                            </div>

                                        </div>
                                        <div class="space-y-2 mt-4 pt-4 border-t border-slate-100">
                                            <p
                                                class="text-[11px] font-bold text-slate-600 uppercase tracking-widest mb-2 flex items-center gap-1">
                                                <i data-lucide="map-pin" class="w-3 h-3 text-blue-500"></i> Localities
                                            </p>
                                            <template x-for="(addr, aIdx) in comp.addresses" :key="aIdx">
                                                <div x-show="addr.address || addr.district_id"
                                                    class="flex items-center gap-3 text-sm">
                                                    <span
                                                        class="inline-flex items-center justify-center bg-blue-100 text-blue-800 text-[10px] font-bold uppercase px-2 py-0.5 rounded tracking-wider w-20 text-center shrink-0 leading-normal"
                                                        x-text="addr.address_type"></span>
                                                    <span class="font-medium text-slate-800 text-xs leading-normal"
                                                        x-text="formatAddressPreview(addr)"></span>
                                                </div>
                                            </template>
                                        </div>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>

                    <!-- Suspects Column -->
                    <div class="relative">
                        <div class="flex items-center gap-4 mb-6">
                            <div
                                class="flex items-center justify-center w-8 h-8 rounded-full bg-rose-100 text-rose-700 font-bold text-sm shadow-sm border border-rose-200 ring-4 ring-white z-10">
                                3</div>
                            <h4 class="text-lg font-bold text-slate-900">Suspects</h4>
                            <div class="flex-1 h-px bg-slate-200"></div>
                        </div>

                        <div class="space-y-4">
                            <template x-for="(acc, idx) in accused" :key="idx">
                                <div class="bg-white rounded-xl border border-rose-100 shadow-sm overflow-hidden transition-all hover:border-rose-300"
                                    x-show="acc.name || acc.department_id">
                                    <div
                                        class="bg-rose-50/50 px-5 py-3 border-b border-rose-50 flex justify-between items-center">
                                        <div class="flex items-center gap-3">
                                            <div
                                                class="w-8 h-8 bg-rose-100 text-rose-600 rounded-full flex justify-center items-center text-xs font-bold ring-2 ring-white">
                                                R</div>
                                            <h5 class="font-bold text-slate-800 text-base"
                                                x-text="acc.name || 'Unknown Suspect'"></h5>
                                        </div>
                                        <span
                                            class="text-[10px] bg-white text-rose-600 border border-rose-200 px-2 py-1 rounded-md font-bold uppercase tracking-wider"
                                            x-text="`ID: 0${idx+1}`"></span>
                                    </div>
                                    <div class="p-5">
                                        <div class="flex flex-wrap gap-x-8 gap-y-4 mb-4">
                                            <div>
                                                <p
                                                    class="text-[11px] font-bold text-slate-600 uppercase tracking-widest mb-1">
                                                    Contact</p>
                                                <p class="text-sm font-semibold text-slate-900" x-text="acc.phone || 'N/A'">
                                                </p>
                                            </div>

                                        </div>
                                        <div class="space-y-2 mt-4 pt-4 border-t border-slate-100">
                                            <p
                                                class="text-[11px] font-bold text-slate-600 uppercase tracking-widest mb-2 flex items-center gap-1">
                                                <i data-lucide="map-pin" class="w-3 h-3 text-rose-500"></i> Localities
                                            </p>
                                            <template x-for="(addr, aIdx) in acc.addresses" :key="aIdx">
                                                <div x-show="addr.address || addr.district_id"
                                                    class="flex items-center gap-3 text-sm">
                                                    <span
                                                        class="inline-flex items-center justify-center bg-rose-100 text-rose-800 text-[10px] font-bold uppercase px-2 py-0.5 rounded tracking-wider w-20 text-center shrink-0 leading-normal"
                                                        x-text="addr.address_type"></span>
                                                    <span class="font-medium text-slate-800 text-xs leading-normal"
                                                        x-text="formatAddressPreview(addr)"></span>
                                                </div>
                                            </template>
                                        </div>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>
                </div>

                <!-- 4. Proposed Action -->
                <div class="relative">
                    <div class="flex items-center gap-4 mb-6">
                        <div
                            class="flex items-center justify-center w-8 h-8 rounded-full bg-emerald-100 text-emerald-700 font-bold text-sm shadow-sm border border-emerald-200 ring-4 ring-white z-10">
                            4</div>
                        <h4 class="text-lg font-bold text-slate-900">Proposed Action</h4>
                        <div class="flex-1 h-px bg-slate-200"></div>
                    </div>

                    <div class="bg-emerald-50/30 rounded-2xl border border-emerald-100 shadow-sm p-6">
                        <p
                            class="text-[11px] font-bold text-emerald-700 uppercase tracking-widest mb-2 flex items-center gap-1.5">
                            <i data-lucide="clipboard-check" class="w-3.5 h-3.5"></i> Assessment Notes
                        </p>
                        <p class="text-sm font-medium text-slate-700 leading-relaxed"
                            x-text="petitionDetails.proposed_action || 'No assessment notes provided yet.'"></p>
                    </div>
                </div>
            </div>

            <!-- Footer Action Bar -->
            <div
                class="bg-white border-t border-slate-200 px-8 py-5 flex flex-col sm:flex-row justify-between items-center gap-4">
                <p class="text-xs text-slate-500 font-medium"></p>
                <div class="flex items-center gap-3 w-full sm:w-auto">
                    <button type="button" @click="togglePreview()"
                        class="w-full sm:w-auto px-6 py-2.5 text-sm font-bold text-slate-700 bg-white border border-slate-300 rounded-xl hover:bg-slate-50 hover:text-slate-900 transition-all focus:ring-4 focus:ring-slate-100 shadow-sm">
                        Make Edits
                    </button>
                    <button type="submit"
                        class="w-full sm:w-auto px-8 py-2.5 text-sm font-bold text-white bg-gradient-to-r from-emerald-600 to-teal-600 border border-transparent rounded-xl shadow-lg shadow-emerald-500/20 hover:shadow-xl hover:shadow-emerald-500/30 hover:from-emerald-500 hover:to-teal-500 transition-all flex justify-center items-center gap-2 transform hover:-translate-y-0.5">
                        <i data-lucide="shield-check" class="w-5 h-5"></i> Submit & Register
                    </button>
                </div>
            </div>
        </div>
    </div>
    @if(Auth::user()->canAccess('view duplicate warnings'))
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
                <div class="relative overflow-hidden bg-gradient-to-r from-violet-600 via-indigo-600 to-blue-600 px-8 py-6">
                    <!-- Background decorative elements -->
                    <div
                        class="absolute top-0 right-0 -mt-10 -mr-10 w-40 h-40 bg-white/10 blur-2xl rounded-full pointer-events-none">
                    </div>
                    <div class="absolute bottom-0 left-10 w-32 h-32 bg-indigo-400/20 blur-2xl rounded-full pointer-events-none">
                    </div>

                    <div class="relative z-10 flex items-center justify-between">
                        <div class="flex items-center gap-4">
                            <div
                                class="p-3 bg-white/10 rounded-2xl shadow-inner border border-white/10 backdrop-blur-sm text-indigo-100">
                                <i data-lucide="copy" class="w-6 h-6"></i>
                            </div>
                            <div>
                                <h3 class="text-xl font-bold text-white tracking-tight">Potential Duplicates Found</h3>
                                <p class="text-indigo-100 text-sm mt-0.5">We found matches based on your recent inputs. Review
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
                <div class="p-6 sm:p-8 overflow-y-auto custom-scrollbar bg-slate-50/50" style="max-height: calc(90vh - 100px);">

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
                                            <span class="text-sm font-bold tracking-wide" x-text="dup.receipt_no"></span>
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
                                                <p class="text-[11px] font-bold text-blue-500 uppercase tracking-widest">
                                                    Complainant</p>
                                                <p class="text-sm font-bold text-slate-800 mt-0.5" x-text="dup.complainant"></p>
                                            </div>
                                        </div>
                                        <div class="flex items-start gap-3">
                                            <div
                                                class="mt-1 w-8 h-8 rounded-full bg-rose-100 flex items-center justify-center text-rose-600 shrink-0 border border-rose-200">
                                                <i data-lucide="user-x" class="w-4 h-4"></i>
                                            </div>
                                            <div>
                                                <p class="text-[11px] font-bold text-rose-500 uppercase tracking-widest">Suspect
                                                </p>
                                                <p class="text-sm font-bold text-slate-800 mt-0.5" x-text="dup.accused"></p>
                                            </div>
                                        </div>
                                        <template x-if="dup.seat_name || dup.user_name">
                                            <div class="flex items-start gap-3">
                                                <div
                                                    class="mt-1 w-8 h-8 rounded-full bg-indigo-100 flex items-center justify-center text-indigo-600 shrink-0 border border-indigo-200">
                                                    <i data-lucide="shield-check" class="w-4 h-4"></i>
                                                </div>
                                                <div>
                                                    <p class="text-[11px] font-bold text-indigo-500 uppercase tracking-widest">
                                                        Seat & User</p>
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
                                        <button type="button" @click="linkPetition(dup.petition_id, dup.receipt_no)"
                                            class="w-full xl:w-auto px-6 py-3.5 bg-gradient-to-r from-emerald-500 to-teal-500 text-white text-sm font-bold rounded-xl shadow-md hover:shadow-lg hover:from-emerald-600 hover:to-teal-600 active:scale-95 transition-all flex justify-center items-center gap-2 group-hover:animate-pulse focus:outline-none focus:ring-2 focus:ring-emerald-500/50">
                                            <i data-lucide="link" class="w-4 h-4 transition-transform group-hover:rotate-12"></i>
                                            Link & Merge
                                        </button>
                                    </div>
                                @endif
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        </div>
    @endif
    </form>
    </div>

    <script>
        function petitionForm() {
            const serverDraft = @json($draftData, JSON_UNESCAPED_SLASHES);
            const serverDraftStep = {{ $draftStep ?? 1 }};
            const serverDraftSavedAt = {!! json_encode($draftSavedAt) !!};
            const storageKey = 'cpsp_draft_create_{{ Auth::id() }}';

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

            const validNatures = ['Amassment of Wealth', 'Bribery', 'Misuse of authority', 'Fraud / financial irregularities', 'Serious negligence', 'others'];
            const defaultComplainants = [{ id: Date.now(), name: '', phone: '', email: '', addresses: [{ address_type: 'Permanent', address: '', district_id: '', pincode: '' }] }];
            const defaultAccused = [{ id: Date.now() + 1, entity_type: 'Person', designation_id: '', department_id: '', name: '', phone: '', pen_number: '', addresses: [{ address_type: 'Permanent', address: '', district_id: '', pincode: '' }] }];

            const oldComplainants = @json(old('complainants'));
            const oldAccused = @json(old('accused'));

            return {
                draftType: 'create',
                draftPetitionId: null,
                localStorageKey: storageKey,
                isSavingDraft: false,
                lastSavedText: initialSavedText,
                hasRestoredDraft: isRestored,
                dismissedRestoredBanner: false,
                autoSaveTimer: null,

                step: {{ old('step') ? old('step') : 'initialStep' }},
                districtNames: @json($districts->pluck('display_name', 'district_id')),
                unitNames: @json($unitsList->pluck('unit_name', 'unit_id')),
                formErrors: @json((object) $errors->getMessages()),

                showPreview: false,
                petitionDetails: {
                    receipt_no: '{{ old('receipt_no') }}' || (initialDraft?.petitionDetails?.receipt_no || ''),
                    date: '{{ old('date_of_petition_received') }}' || (initialDraft?.petitionDetails?.date || ''),
                    concerned_district_id: '{{ old('concerned_district_id') }}' || (initialDraft?.petitionDetails?.concerned_district_id || ''),
                    nature: (function () {
                        const oldNature = '{{ old('nature_of_petition') }}';
                        if (oldNature && oldNature !== 'General Inward' && validNatures.includes(oldNature)) return oldNature;
                        const draftNature = initialDraft?.petitionDetails?.nature;
                        if (draftNature && draftNature !== 'General Inward' && validNatures.includes(draftNature)) return draftNature;
                        return '';
                    })(),
                    mode: '{{ old('mode_of_petition_received') }}' || (initialDraft?.petitionDetails?.mode || ''),
                    mode_others: '{{ old('mode_others') }}' || (initialDraft?.petitionDetails?.mode_others || ''),
                    unit_id: '{{ old('unit_id') }}' || (initialDraft?.petitionDetails?.unit_id || ''),
                    petition_number_at_unit: '{{ old('petition_number_at_unit') }}' || (initialDraft?.petitionDetails?.petition_number_at_unit || ''),
                    date_of_petition_received_at_unit: '{{ old('date_of_petition_received_at_unit') }}' || (initialDraft?.petitionDetails?.date_of_petition_received_at_unit || ''),
                    description: `{!! addslashes(old('description')) !!}` || (initialDraft?.petitionDetails?.description || ''),
                    proposed_action: `{!! addslashes(old('proposed_action')) !!}` || (initialDraft?.petitionDetails?.proposed_action || '')
                },
                complainants: oldComplainants || (initialDraft?.complainants && initialDraft.complainants.length > 0 ? initialDraft.complainants : defaultComplainants),
                accused: oldAccused || (initialDraft?.accused && initialDraft.accused.length > 0 ? initialDraft.accused : defaultAccused),

                // Duplicate Checking State
                duplicates: [],
                showDuplicateModal: false,
                linkedPetitionId: '{{ old('linked_petition_id') }}' || null,
                isCheckingDuplicates: false,
                debounceTimer: null,

                debouncedAutoSave() {
                    clearTimeout(this.autoSaveTimer);
                    this.autoSaveTimer = setTimeout(() => {
                        this.saveDraft();
                    }, 1500);
                },

                saveDraft() {
                    const pd = this.petitionDetails;
                    const hasData = (pd.receipt_no && pd.receipt_no.trim()) ||
                        (pd.concerned_district_id && String(pd.concerned_district_id).trim()) ||
                        (pd.nature && pd.nature.trim()) ||
                        (pd.description && pd.description.trim()) ||
                        this.step > 1 ||
                        (this.complainants.length > 0 && this.complainants[0].name && this.complainants[0].name.trim()) ||
                        (this.accused.length > 0 && ((this.accused[0].name && this.accused[0].name.trim()) || this.accused[0].department_id));

                    if (!hasData) return;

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
                                this.$nextTick(() => {
                                    if (typeof lucide !== 'undefined') lucide.createIcons();
                                });
                            }
                        })
                        .catch(() => {
                            this.isSavingDraft = false;
                        });
                },

                confirmClearDraft() {
                    Swal.fire({
                        title: 'Reset Form?',
                        text: 'Are you sure you want to clear all entered information? All unsaved details will be discarded.',
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonColor: '#e11d48',
                        cancelButtonColor: '#64748b',
                        confirmButtonText: 'Yes, Clear All',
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
                                window.showToast('success', 'Form draft cleared successfully.');
                            } else if (typeof Swal !== 'undefined') {
                                Swal.fire({
                                    title: 'Reset Complete',
                                    text: 'The form has been reset to initial state.',
                                    icon: 'success',
                                    timer: 1500,
                                    showConfirmButton: false
                                });
                            }
                        });
                },

                resetFormState() {
                    this.step = 1;
                    this.petitionDetails = {
                        receipt_no: '',
                        date: '',
                        concerned_district_id: '',
                        nature: '',
                        mode: '',
                        mode_others: '',
                        unit_id: '',
                        petition_number_at_unit: '',
                        date_of_petition_received_at_unit: '',
                        description: '',
                        proposed_action: ''
                    };
                    this.complainants = [{ id: Date.now(), name: '', phone: '', email: '', addresses: [{ address_type: 'Permanent', address: '', district_id: '', pincode: '' }] }];
                    this.accused = [{ id: Date.now() + 1, entity_type: 'Person', designation_id: '', department_id: '', name: '', phone: '', pen_number: '', addresses: [{ address_type: 'Permanent', address: '', district_id: '', pincode: '' }] }];
                    this.formErrors = {};
                    this.lastSavedText = null;
                    this.hasRestoredDraft = false;
                    this.dismissedRestoredBanner = true;
                    this.scrollToTop();
                    this.$nextTick(() => {
                        if (typeof lucide !== 'undefined') lucide.createIcons();
                    });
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
                            concerned_district_id: this.petitionDetails.concerned_district_id || null
                        })
                    })
                        .then(res => res.json())
                        .then(data => {
                            this.duplicates = data;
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

                linkPetition(id, number) {
                    this.linkedPetitionId = id;
                    this.showDuplicateModal = false;

                    Swal.fire({
                        title: 'Petition Linked!',
                        text: 'Petition is linked to ' + number,
                        icon: 'success',
                        confirmButtonText: 'OK',
                        confirmButtonColor: '#10b981',
                        allowOutsideClick: false
                    }).then((result) => {
                        if (result.isConfirmed) {
                            let form = document.getElementById('petitionFormElement');
                            let redirectInput = document.createElement('input');
                            redirectInput.type = 'hidden';
                            redirectInput.name = 'duplicate_link_number';
                            redirectInput.value = number;
                            form.appendChild(redirectInput);
                            form.submit();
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
                    // Validate step 1
                    if (!this.validateStep(1)) {
                        event.preventDefault();
                        this.step = 1;
                        this.scrollToTop();
                        if (window.showToast) {
                            window.showToast('error', 'Please fill in all required Petition Details before submitting.');
                        }
                        return false;
                    }
                    // Validate step 2
                    if (!this.validateStep(2)) {
                        event.preventDefault();
                        this.step = 2;
                        this.scrollToTop();
                        if (window.showToast) {
                            window.showToast('error', 'Please fix errors in Complainant details before submitting.');
                        }
                        return false;
                    }
                    // Validate step 3
                    if (!this.validateStep(3)) {
                        event.preventDefault();
                        this.step = 3;
                        this.scrollToTop();
                        if (window.showToast) {
                            window.showToast('error', 'Please fix errors in Suspect details before submitting.');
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
                        const stepContainer = el.closest(`[x-show="step === ${step}"]`);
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

                            if (customError) {
                                isValid = false;
                                this.formErrors[el.name] = customError;
                            } else if (step === 1) {
                                if (!el.checkValidity()) {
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

                    // Explicit check for Step 1 required fields
                    if (step === 1) {
                        const step1Required = [
                            { key: 'receipt_no', name: 'receipt_no', message: 'This field is required.' },
                            { key: 'date', name: 'date_of_petition_received', message: 'This field is required.' },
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
                        if (this.formErrors['receipt_no']) {
                            isValid = false;
                        }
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
                            const nameField = `accused[${idx}][name]`;
                            const deptField = `accused[${idx}][department_id]`;
                            this.formErrors[nameField] = '';
                            if (!a || !a.department_id) {
                                this.formErrors[deptField] = 'Department is mandatory.';
                                isValid = false;
                            } else {
                                this.formErrors[deptField] = '';
                            }
                        });
                    }

                    // Check for duplicates in Step 2 (Complainants) - only if there are complainants
                    if (step === 2 && isValid && this.complainants.some(c => c.name.trim() || c.phone.trim())) {
                        const duplicates = this.checkDuplicateComplainants();
                        if (duplicates.length > 0) {
                            isValid = false;
                            Swal.fire({
                                icon: 'warning',
                                title: 'Duplicate Complainant Information',
                                html: '<div class="text-left text-sm text-slate-700 space-y-1.5">' + duplicates.map(d => `<div class="p-2.5 bg-amber-50 rounded-xl border border-amber-200">${d}</div>`).join('') + '</div>',
                                confirmButtonColor: '#4f46e5',
                                confirmButtonText: 'I Understand',
                                customClass: {
                                    popup: 'cpsp-swal-popup',
                                    title: 'cpsp-swal-title',
                                    confirmButton: 'cpsp-swal-confirm-btn'
                                }
                            });
                        }
                    }

                    // Check for duplicates in Step 3 (Accused) - only if there are accused
                    if (step === 3 && isValid && this.accused.some(a => a.name.trim() || a.phone.trim())) {
                        const duplicates = this.checkDuplicateAccused();
                        if (duplicates.length > 0) {
                            isValid = false;
                            Swal.fire({
                                icon: 'warning',
                                title: 'Duplicate Accused Information',
                                html: '<div class="text-left text-sm text-slate-700 space-y-1.5">' + duplicates.map(d => `<div class="p-2.5 bg-amber-50 rounded-xl border border-amber-200">${d}</div>`).join('') + '</div>',
                                confirmButtonColor: '#4f46e5',
                                confirmButtonText: 'I Understand',
                                customClass: {
                                    popup: 'cpsp-swal-popup',
                                    title: 'cpsp-swal-title',
                                    confirmButton: 'cpsp-swal-confirm-btn'
                                }
                            });
                        }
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
                checkDuplicateComplainants() {
                    const errors = [];
                    const names = new Set();
                    const phones = new Set();
                    this.complainants.forEach((comp, index) => {
                        const name = comp.name.trim().toLowerCase();
                        const phone = comp.phone.trim();

                        // Check for duplicate names
                        if (name && names.has(name)) {
                            errors.push(`Complainant #${index + 1}: Name "${comp.name}" is already used by another complainant.`);
                        }
                        if (name) names.add(name);

                        // Check for duplicate phone numbers
                        if (phone && phones.has(phone)) {
                            errors.push(`Complainant #${index + 1}: Phone number "${phone}" is already used by another complainant.`);
                        }
                        if (phone) phones.add(phone);
                    });

                    return errors;
                },
                checkDuplicateAccused() {
                    const errors = [];
                    const names = new Set();
                    const phones = new Set();
                    this.accused.forEach((acc, index) => {
                        const name = acc.name.trim().toLowerCase();
                        const phone = acc.phone.trim();

                        // Check for duplicate names
                        if (name && names.has(name)) {
                            errors.push(`Suspect #${index + 1}: Name "${acc.name}" is already used by another suspect.`);
                        }
                        if (name) names.add(name);

                        // Check for duplicate phone numbers
                        if (phone && phones.has(phone)) {
                            errors.push(`Suspect #${index + 1}: Phone number "${phone}" is already used by another suspect.`);
                        }
                        if (phone) phones.add(phone);
                    });

                    return errors;
                },
                validateField(event) {
                    const el = event.target;
                    if (!['INPUT', 'SELECT', 'TEXTAREA'].includes(el.tagName)) return;
                    if (!el.name) return;

                    // Get the actual field name (handles array names like complainants[0][phone])
                    const fieldName = el.name;
                    const fieldValue = el.value.trim();

                    if (fieldName === 'receipt_no') {
                        this.formErrors[fieldName] = '';
                        return;
                    }

                    // Check if this field is in Step 2 or Step 3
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

                        // For Step 2 and Step 3, only validate format if field has a value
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
                            } else {
                                // For other fields in Step 2/3, clear errors if they have valid input
                                this.formErrors[fieldName] = '';
                            }
                        } else {
                            // If field is empty in Step 2/3, clear any errors
                            this.formErrors[fieldName] = '';
                        }
                        return;
                    }

                    // For Step 1 and other steps, normal validation
                    // Custom validation rules by field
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
                    if (fieldName.includes('[phone]') || fieldName === 'comp_phone') {
                        if (el.hasAttribute('required') && !fieldValue) {
                            this.formErrors[fieldName] = 'Phone number is required.';
                        } else if (fieldValue && !/^\d{10}$/.test(fieldValue)) {
                            this.formErrors[fieldName] = 'Phone number must be 10 digits.';
                        } else {
                            this.formErrors[fieldName] = '';
                        }
                    } else if (fieldName.includes('[email]') || fieldName === 'comp_email') {
                        if (fieldValue && !/^\S+@\S+\.\S+$/.test(fieldValue)) {
                            this.formErrors[fieldName] = 'Please enter a valid email address.';
                        } else {
                            this.formErrors[fieldName] = '';
                        }
                    } else if (fieldName.includes('[pincode]') || fieldName === 'comp_pincode') {
                        if (fieldValue && !/^\d{6}$/.test(fieldValue)) {
                            this.formErrors[fieldName] = 'Pincode must be 6 digits.';
                        } else {
                            this.formErrors[fieldName] = '';
                        }
                    } else if (fieldName.includes('[address]') || fieldName === 'address') {
                        if (el.hasAttribute('required') && !fieldValue) {
                            this.formErrors[fieldName] = 'Address is required.';
                        } else {
                            this.formErrors[fieldName] = '';
                        }
                    } else if (fieldName === 'concerned_district_id') {
                        if (!fieldValue || String(fieldValue).trim() === '') {
                            this.formErrors[fieldName] = 'Concerned district is required.';
                        } else {
                            this.formErrors[fieldName] = '';
                        }
                    } else if (fieldName === 'date_of_petition_received' || fieldName === 'date_of_petition_received_at_unit') {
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
                        // Default HTML5 validation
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
                async checkPetitionNumberUniqueness(petitionNo) {
                    if (!petitionNo || !petitionNo.trim()) return;

                    try {
                        const response = await fetch(`/petitions/check-petition-no`, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                            },
                            body: JSON.stringify({ receipt_no: petitionNo.trim() })
                        });

                        const data = await response.json();

                        if (data.exists) {
                            this.formErrors['receipt_no'] = data.message || 'Receipt number already exists';
                        } else {
                            this.formErrors['receipt_no'] = '';
                        }
                    } catch (error) {
                        console.error('Error checking petition number uniqueness:', error);
                        // Don't show error on network failure, let server validation handle it
                    }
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
                clearError(event) {
                    const el = event.target;
                    if (!['INPUT', 'SELECT', 'TEXTAREA'].includes(el.tagName)) return;
                    if (!el.name) return;

                    const fieldName = el.name;
                    const fieldValue = el.value.trim();

                    // Special handling for petition number - don't clear server-side validation errors
                    if (fieldName === 'receipt_no') {
                        return; // Don't clear errors for petition number on input
                    }

                    // For Step 2 and Step 3 fields, only clear format errors, not required errors
                    const stepContainer = el.closest('[x-show*="step === 2"], [x-show*="step === 3"]');
                    if (stepContainer) {
                        // Only clear format validation errors for Step 2 and 3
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
                            if (fieldValue) {
                                this.formErrors[fieldName] = '';
                            }
                        } else {
                            // For other fields in Step 2/3, clear if they have a value
                            if (fieldValue) {
                                this.formErrors[fieldName] = '';
                            }
                        }
                    } else {
                        // For Step 1 and other steps, normal clearing logic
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
                        if (fieldName.includes('[phone]') || fieldName === 'comp_phone') {
                            if (fieldValue && /^\d{10}$/.test(fieldValue)) {
                                this.formErrors[fieldName] = '';
                            } else if (!fieldValue && !el.hasAttribute('required')) {
                                this.formErrors[fieldName] = '';
                            }

                        } else if (fieldName.includes('[pincode]') || fieldName === 'comp_pincode' || fieldName === 'acc_pincode') {
                            if (!fieldValue || /^\d{6}$/.test(fieldValue)) {
                                this.formErrors[fieldName] = '';
                            } else {
                                this.formErrors[fieldName] = 'Pincode must be 6 digits.';
                            }
                        } else if (fieldName.includes('[name]') || fieldName === 'comp_name') {
                            if (fieldValue) {
                                this.formErrors[fieldName] = '';
                            }
                        } else {
                            // For other fields, clear on valid input
                            if (fieldValue || !el.hasAttribute('required')) {
                                this.formErrors[fieldName] = '';
                            }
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
                    // Allow navigating back and forth if already visited or current
                    if (target < this.step || this.validateStep(this.step)) {
                        if (target >= 1 && target <= 4) {
                            this.step = target;
                            this.scrollToTop();
                            this.saveDraft();
                        }
                    }
                },
                togglePreview() {
                    if (this.validateStep(3)) {
                        this.showPreview = !this.showPreview;
                        this.scrollToTop();
                    }
                },
                scrollToTop() {
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                    this.refreshIcons();
                },
                addComplainant() {
                    const last = this.complainants[this.complainants.length - 1];
                    if (last.name.trim() !== '') {
                        this.complainants.push({
                            id: Date.now(), name: '', phone: '', email: '',
                            addresses: [{ address_type: 'Permanent', address: '', district_id: '', pincode: '' }]
                        });
                        this.refreshIcons();
                    }
                },
                removeComplainant(index) {
                    if (this.complainants.length > 1) this.complainants.splice(index, 1);
                },
                addComplainantAddress(compIndex) {
                    if (this.complainants[compIndex].addresses.length < 3) {
                        // find an available type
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
                    if (last.name.trim() !== '') {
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
                        this.accused[index].phone = '';
                        this.accused[index].pen_number = '';
                        this.accused[index].department_id = '';
                        this.accused[index].designation_id = '';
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
                        // find an available type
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
                formatAddressPreview(addr) {
                    if (!addr) return '';
                    let address = (addr.address || '').replace(/,\s*,+/g, ',').replace(/\s*,\s*/g, ', ').trim().replace(/^,+|,+$/g, '').trim();
                    let district = (this.districtNames && this.districtNames[addr.district_id]) ? this.districtNames[addr.district_id].trim() : '';
                    let pincode = (addr.pincode || '').toString().trim();

                    let parts = [];
                    if (address && !['not provided', 'not_provided', 'n/a', 'none', 'null', 'nil', '-'].includes(address.toLowerCase())) {
                        parts.push(address);
                    }
                    if (district) {
                        parts.push(district);
                    }

                    let location = parts.join(', ');
                    if (location && pincode) {
                        return `${location} - ${pincode}`;
                    }
                    if (location) return location;
                    if (pincode) return pincode;
                    return 'Not provided';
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