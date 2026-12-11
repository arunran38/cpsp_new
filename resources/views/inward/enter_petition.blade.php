@extends(auth()->user()->canAccess('access admin dashboard') && !session('is_impersonating_seat') ? 'layouts.admin' : 'layouts.user')
@section('container_width', 'max-w-full')

@section('content')
    @php
        $seatsList = $seats ?? \App\Models\Seat::eligibleForInward()->with(['activeAssignment.user'])->get()->sortBy('seat_name', SORT_NATURAL | SORT_FLAG_CASE);
        $unitsList = $units ?? \App\Models\Unit::orderBy('unit_name')->get();
        $tab = 'inward';

        $currentUser = Auth::user();
        $hasInwardRole = $currentUser && (
            $currentUser->hasRole(['inward', 'Inward']) ||
            ($currentUser->currentSeatUser()?->seat && (
                $currentUser->currentSeatUser()->seat->hasRole(['inward', 'Inward']) ||
                str_contains(strtolower($currentUser->currentSeatUser()->seat->seat_name), 'inward')
            ))
        );

        $canRegisterInward = $currentUser && (
            $hasInwardRole ||
            $currentUser->canAccess('create inward petitions') ||
            $currentUser->hasRole(['inward', 'Inward', 'admin', 'Admin', 'super admin', 'Super Admin', 'developer', 'Developer'])
        );

        $shouldHideForm = false;
        if (!$errors->any() && !session('success')) {
            if (request()->has('show_form')) {
                $shouldHideForm = !request()->boolean('show_form');
            } elseif (request()->has('hide_form')) {
                $shouldHideForm = request()->boolean('hide_form');
            } elseif (request()->cookie('inward_form_hidden') === '1') {
                $shouldHideForm = true;
            }
        }
        $hideRegistrationForm = $shouldHideForm;
    @endphp

    <div class="space-y-6" x-data="inwardPetitionForm()" @keydown.ctrl.enter.prevent="openConfirmationModal()"
        @keydown.cmd.enter.prevent="openConfirmationModal()">

        @if($canRegisterInward)
            <div id="inward-registration-section" x-show="showRegistrationForm" x-cloak
                x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0 -translate-y-2"
                x-transition:enter-end="opacity-100 translate-y-0" x-transition:leave="transition ease-in duration-200"
                x-transition:leave-start="opacity-100 translate-y-0" x-transition:leave-end="opacity-0 -translate-y-2"
                style="{{ $hideRegistrationForm ? 'display: none;' : '' }}" class="space-y-6">

                <!-- Premium Header Section -->
                <div
                    class="relative overflow-hidden rounded-2xl bg-gradient-to-r from-[#1e293b] to-[#0f172a] border border-slate-700/50 shadow-lg mb-2">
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
                                <h1 class="text-2xl sm:text-3xl font-black text-white tracking-tight drop-shadow-sm mb-1">
                                    Inward Petition Registration
                                </h1>
                                <p class="text-slate-300 font-medium max-w-2xl text-sm">
                                    Minimal inward petition entry and seat transfer.
                                </p>
                            </div>
                        </div>
                        <div class="z-10">
                            <button type="button" @click="setFormVisibility(false)"
                                class="px-4 py-2 text-xs font-bold text-slate-300 hover:text-white bg-slate-800/80 hover:bg-slate-700/80 border border-slate-700/50 rounded-xl transition-all flex items-center gap-2 shadow-sm backdrop-blur-sm cursor-pointer">
                                <i data-lucide="eye-off" class="w-4 h-4"></i> Hide Form
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Alert / Validation Feedback -->

                @if(session('receipt_petition_hashid'))
                    <!-- Receipt Printing Quick Banner -->
                    <div
                        class="rounded-2xl bg-gradient-to-r from-emerald-950 via-teal-900 to-slate-900 border border-emerald-500/50 p-4 sm:p-5 shadow-lg text-white">
                        <div class="flex flex-col sm:flex-row items-center justify-between gap-4">
                            <div class="flex items-center gap-3.5">
                                <div
                                    class="w-11 h-11 rounded-xl bg-emerald-500/20 border border-emerald-400/30 flex items-center justify-center text-emerald-300 shrink-0">
                                    <i data-lucide="check-circle-2" class="w-6 h-6"></i>
                                </div>
                                <div>
                                    <div class="flex items-center gap-2">
                                        <span class="text-xs font-bold text-emerald-300 uppercase tracking-wider">Registration Successful</span>
                                    </div>
                                    <h3 class="text-base sm:text-lg font-bold text-white mt-0.5">
                                        Receipt No: <span
                                            class="font-mono text-emerald-300 font-extrabold ml-1">{{ session('receipt_petition_no') }}</span>
                                    </h3>
                                </div>
                            </div>
                            @if($currentUser && $currentUser->canAccess('print inward receipt'))
                                <div class="flex items-center gap-3 shrink-0 w-full sm:w-auto justify-end">
                                    <button type="button"
                                        onclick="window.printInwardReceipt('{{ route('inward.receipt', session('receipt_petition_hashid')) }}', true)"
                                        class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-5 py-2.5 bg-emerald-400 hover:bg-emerald-300 text-slate-950 font-bold text-sm rounded-xl shadow-md transition-all transform hover:-translate-y-0.5 active:translate-y-0 cursor-pointer">
                                        <i data-lucide="printer" class="w-4 h-4 text-slate-950"></i>
                                        <span>Print Receipt</span>
                                    </button>
                                </div>
                            @endif
                        </div>
                    </div>
                @endif

                @if($errors->any())
                    <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 space-y-1">
                        <div class="flex items-center gap-2 font-semibold text-rose-800 text-sm">
                            <i data-lucide="alert-triangle" class="w-4 h-4 text-rose-600"></i>
                            Please check the form for errors:
                        </div>
                        <ul class="list-disc list-inside text-xs text-rose-700 space-y-0.5 pl-2">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <!-- Main Inward Form (CLEAN SINGLE CARD) -->
                <form method="POST" action="{{ route('petitions.store') }}" id="inwardPetitionForm"
                    @submit.prevent="openConfirmationModal()">
                    @csrf
                    <input type="hidden" name="is_inward_entry" value="1">

                    <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
                        <!-- Card Header -->
                        <div class="px-6 py-4 bg-slate-50/80 border-b border-slate-200 flex items-center justify-between">
                            <div class="flex items-center gap-3">
                                <div
                                    class="w-9 h-9 rounded-xl bg-indigo-600 text-white flex items-center justify-center font-bold text-sm shadow-sm">
                                    <i data-lucide="file-text" class="w-5 h-5"></i>
                                </div>
                                <div>
                                    <h2 class="text-base font-bold text-slate-900">Inward & Receipt Details</h2>
                                    <p class="text-xs text-slate-500">Register inward petition and transfer to concerned seat
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Card Body -->
                        <div class="p-6 sm:p-8 space-y-6">
                            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                                <!-- Receipt Number -->
                                <div class="space-y-1.5">
                                    <label for="receipt_no" class="block text-sm font-semibold text-slate-700">
                                        Receipt No <span class="required-mark text-red-600 font-bold ml-1"
                                            style="color: #dc2626 !important;">*</span>
                                    </label>
                                    <div class="relative">
                                        <input type="text" name="receipt_no" id="receipt_no" x-model="receiptNo"
                                            @blur="handleReceiptBlur()" @keydown.enter.prevent="focusNextField($event)" required
                                            placeholder="Ex. 123456/{{ now()->year }}"
                                            class="block w-full px-4 py-2.5 text-sm bg-white border border-slate-200 rounded-xl text-slate-900 focus:ring-4 focus:ring-indigo-500/10 focus:border-indigo-600 outline-none transition-all placeholder:text-slate-400"
                                            :class="receiptError ? 'border-rose-500 ring-2 ring-rose-500/20' : (receiptAvailable ? 'border-emerald-500 ring-2 ring-emerald-500/20' : 'border-slate-200')">

                                        <div x-show="receiptChecking" class="absolute right-3 top-3" style="display: none;">
                                            <i data-lucide="loader-2" class="w-4 h-4 text-indigo-600 animate-spin"></i>
                                        </div>
                                    </div>
                                    <template x-if="receiptError">
                                        <p class="text-xs font-medium text-rose-500 flex items-center gap-1 mt-1">
                                            <i data-lucide="x-circle" class="w-3.5 h-3.5 shrink-0"
                                                x-show="!receiptError.startsWith('⚠️')"></i>
                                            <span x-text="receiptError"></span>
                                        </p>
                                    </template>
                                    <template x-if="receiptAvailable">
                                        <p class="text-xs font-medium text-emerald-600 flex items-center gap-1 mt-1">
                                            <i data-lucide="check-circle" class="w-3.5 h-3.5"></i>
                                            Receipt number available
                                        </p>
                                    </template>
                                </div>

                                <!-- Date of Receipt -->
                                <div class="space-y-1.5">
                                    <label for="date_of_petition_received"
                                        class="block text-sm font-semibold text-slate-700 flex items-center justify-between">
                                        <span>Date of Receipt <span class="required-mark text-red-600 font-bold ml-1"
                                                style="color: #dc2626 !important;">*</span></span>
                                    </label>
                                    <div class="relative cursor-not-allowed">
                                        <input type="date" name="date_of_petition_received" id="date_of_petition_received"
                                            x-model="dateOfReceipt"
                                            value="{{ now()->timezone(config('app.timezone', 'Asia/Kolkata'))->format('Y-m-d') }}"
                                            readonly tabindex="-1" required
                                            title="Date of receipt is automatically set to the current date and is read-only"
                                            class="block w-full px-4 py-2.5 text-sm bg-slate-100 border border-slate-200 rounded-xl text-slate-600 cursor-not-allowed select-none pointer-events-none focus:outline-none focus:ring-0">
                                    </div>
                                </div>

                                <!-- Mode of Receipt -->
                                <div>
                                    <x-select label="Mode of Receipt *" name="mode_of_petition_received"
                                        x-model="modeOfPetition" required :options="[
                                                                                          '' => 'Select Mode', 
                                                                                          'Tapal' => 'Tapal', 
                                                                                          'Email' => 'Email', 
                                                                                          'Direct' => 'Direct', 
                                                                                          'Whatsapp' => 'Whatsapp', 
                                                                                          'Tollfree' => 'Tollfree', 
                                                                                          'Unit' => 'Unit', 
                                                                                          'iaps' => 'iAPS', 
                                                                                          'Government' => 'Government', 
                                                                                          'others' => 'Others'
                                                                                      ]" />
                                </div>

                                <!-- NESTED SECTION: Appears ONLY if Mode of Receipt is "Unit" -->
                                <div x-show="modeOfPetition && modeOfPetition.toLowerCase() === 'unit'"
                                    x-transition:enter="transition ease-out duration-200"
                                    x-transition:enter-start="opacity-0 -translate-y-2"
                                    x-transition:enter-end="opacity-100 translate-y-0" style="display: none;"
                                    class="md:col-span-2 lg:col-span-3 bg-indigo-50/60 p-4 rounded-xl border border-indigo-100 grid grid-cols-1 md:grid-cols-3 gap-4">

                                    <!-- Select Concerned Unit -->
                                    <div class="space-y-1.5">
                                        <label for="unit_id"
                                            class="block text-sm font-semibold text-indigo-900 flex items-center gap-1.5">
                                            <i data-lucide="building-2" class="w-4 h-4 text-indigo-600"></i>
                                            Concerned Unit Name <span class="required-mark text-red-600 font-bold ml-1"
                                                style="color: #dc2626 !important;">*</span>
                                        </label>
                                        <select name="unit_id" id="unit_id" x-model="selectedUnitId"
                                            x-bind:required="modeOfPetition && modeOfPetition.toLowerCase() === 'unit'"
                                            class="block w-full px-4 py-2.5 text-sm font-medium bg-white border border-indigo-200 rounded-xl text-slate-900 focus:ring-4 focus:ring-indigo-500/10 focus:border-indigo-600 outline-none transition-all">
                                            <option value="">-- Select Concerned Unit --</option>
                                            @foreach($unitsList as $unitItem)
                                                <option value="{{ $unitItem->unit_id }}" {{ old('unit_id') == $unitItem->unit_id ? 'selected' : '' }}>
                                                    {{ $unitItem->unit_name }} ({{ $unitItem->unit_code }})
                                                </option>
                                            @endforeach
                                        </select>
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
                                            x-model="petitionNumberAtUnit" value="{{ old('petition_number_at_unit') }}"
                                            maxlength="30" placeholder="Enter Petition Reference Number at Unit"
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
                                        </label>
                                        <input type="date" name="date_of_petition_received_at_unit"
                                            id="date_of_petition_received_at_unit" x-model="dateOfPetitionReceivedAtUnit"
                                            value="{{ old('date_of_petition_received_at_unit') }}"
                                            max="{{ now()->timezone(config('app.timezone', 'Asia/Kolkata'))->format('Y-m-d') }}"
                                            class="block w-full px-4 py-2.5 text-sm bg-white border border-indigo-200 rounded-xl text-slate-900 focus:ring-4 focus:ring-indigo-500/10 focus:border-indigo-600 outline-none transition-all">
                                        @error('date_of_petition_received_at_unit')
                                            <p class="text-xs font-semibold text-rose-500 mt-1">{{ $message }}</p>
                                        @enderror
                                    </div>
                                </div>

                                <!-- Mode Others Conditional Input -->
                                <div x-show="modeOfPetition === 'others'" x-transition:enter="transition ease-out duration-200"
                                    x-transition:enter-start="opacity-0 -translate-y-2"
                                    x-transition:enter-end="opacity-100 translate-y-0" style="display: none;"
                                    class="bg-slate-50 p-3.5 rounded-xl border border-slate-200">
                                    <x-input label="Specify Mode of Receipt *" name="mode_others"
                                        placeholder="Enter custom mode of receipt..."
                                        x-bind:required="modeOfPetition === 'others'" />
                                </div>

                                <!-- Complainant Name -->
                                <div class="space-y-1.5">
                                    <label for="complainant_name" class="block text-sm font-semibold text-slate-700">
                                        Complainant Name <span class="required-mark text-red-600 font-bold ml-1"
                                            style="color: #dc2626 !important;">*</span>
                                    </label>
                                    <input type="text" name="complainants[0][name]" id="complainant_name"
                                        x-model="complainantName" value="{{ old('complainants.0.name') }}" required
                                        @keydown.enter.prevent="focusNextField($event)"
                                        placeholder="Enter full name of complainant..."
                                        class="block w-full px-4 py-2.5 text-sm bg-white border border-slate-200 rounded-xl text-slate-900 focus:ring-4 focus:ring-indigo-500/10 focus:border-indigo-600 outline-none transition-all placeholder:text-slate-400">
                                </div>

                                <!-- Complainant Phone Number (Optional) -->
                                <div class="space-y-1.5">
                                    <label for="complainant_phone" class="block text-sm font-semibold text-slate-700">
                                        Complainant Phone Number
                                    </label>
                                    <input type="tel" name="complainants[0][phone]" id="complainant_phone"
                                        x-model="complainantPhone" value="{{ old('complainants.0.phone') }}" maxlength="10"
                                        inputmode="numeric"
                                        @input="complainantPhone = $event.target.value.replace(/\D/g, '').slice(0, 10); validateComplainantPhone()"
                                        @blur="validateComplainantPhone()" @keydown.enter.prevent="focusNextField($event)"
                                        placeholder="Enter 10-digit mobile number"
                                        class="block w-full px-4 py-2.5 text-sm bg-white border border-slate-200 rounded-xl text-slate-900 focus:ring-4 focus:ring-indigo-500/10 focus:border-indigo-600 outline-none transition-all placeholder:text-slate-400"
                                        :class="complainantPhoneError ? 'border-rose-500 ring-2 ring-rose-500/20' : 'border-slate-200'">
                                    <template x-if="complainantPhoneError">
                                        <p class="text-xs font-medium text-rose-500 flex items-center gap-1 mt-1"
                                            x-text="complainantPhoneError"></p>
                                    </template>
                                    @error('complainants.0.phone')
                                        <p class="text-xs font-semibold text-rose-500 mt-1">{{ $message }}</p>
                                    @enderror
                                </div>

                                <!-- Target Concerned Seat Dropdown -->
                                <div class="space-y-1.5"
                                    :class="(modeOfPetition && (modeOfPetition.toLowerCase() === 'unit' || modeOfPetition === 'others')) ? 'col-span-1' : 'col-span-1'">
                                    <label for="seat_id" class="block text-sm font-semibold text-slate-700">
                                        Concerned Seat <span class="required-mark text-red-600 font-bold ml-1"
                                            style="color: #dc2626 !important;">*</span>
                                    </label>
                                    <select name="seat_id" id="seat_id" x-model="selectedSeatId" required
                                        class="block w-full px-4 py-2.5 text-sm font-medium bg-white border border-slate-200 rounded-xl text-slate-900 focus:ring-4 focus:ring-indigo-500/10 focus:border-indigo-600 outline-none transition-all">
                                        <option value="">-- Select Concerned Seat --</option>
                                        @foreach($seatsList as $seatItem)
                                            @php
                                                $occupantName = $seatItem->activeAssignment?->user?->name;
                                            @endphp
                                            <option value="{{ $seatItem->seat_id }}" {{ old('seat_id') == $seatItem->seat_id ? 'selected' : '' }}>
                                                {{ $seatItem->seat_name }} {{ $occupantName ? "($occupantName)" : '(Vacant)' }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                            </div>
                        </div>

                        <!-- Card Action Footer -->
                        <div
                            class="px-6 py-4 bg-slate-50/80 border-t border-slate-200 flex flex-col sm:flex-row items-center justify-between gap-4">

                            <!-- Subtle Context Indicator (Left) -->
                            <div class="hidden sm:flex items-center gap-2 text-xs font-semibold text-slate-400">
                                <span class="w-2 h-2 rounded-full bg-indigo-500"></span>
                                <span>Inward Entry & Desk Transfer</span>
                            </div>

                            <!-- Action Buttons Cluster (Right) -->
                            <div class="flex flex-wrap sm:flex-nowrap items-center gap-3 w-full sm:w-auto justify-end">
                                <!-- Reset Button -->
                                <button type="reset"
                                    @click="receiptNo = ''; complainantName = ''; selectedSeatId = ''; selectedUnitId = ''; dateOfPetitionReceivedAtUnit = ''; receiptError = null; receiptAvailable = false; dateOfReceipt = '{{ now()->timezone(config('app.timezone', 'Asia/Kolkata'))->format('Y-m-d') }}'; printReceiptOnSave = false;"
                                    class="px-4 py-2.5 text-sm font-semibold text-slate-600 bg-white border border-slate-200 rounded-xl hover:bg-slate-100 hover:text-slate-800 transition-all flex items-center gap-2 shadow-sm cursor-pointer">
                                    <i data-lucide="rotate-ccw" class="w-4 h-4 text-slate-500"></i>
                                    <span>Reset</span>
                                </button>

                                <!-- Print Receipt Catchy Toggle Pill (Directly beside Submit) -->
                                <input type="hidden" name="print_receipt" :value="printReceiptOnSave ? '1' : '0'">
                                <label
                                    class="group relative inline-flex items-center gap-2.5 px-4 py-2.5 rounded-xl cursor-pointer select-none transition-all duration-300 shadow-sm border"
                                    :class="printReceiptOnSave 
                                                                ? 'bg-gradient-to-r from-emerald-600 to-teal-600 border-emerald-500 text-white shadow-md shadow-emerald-600/25 ring-2 ring-emerald-500/30' 
                                                                : 'bg-white border-slate-200 text-slate-700 hover:bg-slate-50 hover:border-slate-300'">

                                    <!-- Animated Switch Track -->
                                    <div class="relative w-8 h-4.5 rounded-full transition-colors duration-300 flex items-center p-0.5"
                                        :class="printReceiptOnSave ? 'bg-black/20' : 'bg-slate-200'">
                                        <div class="w-3.5 h-3.5 bg-white rounded-full shadow-md transform transition-transform duration-300 ease-out"
                                            :class="printReceiptOnSave ? 'translate-x-3.5' : 'translate-x-0'"></div>
                                    </div>

                                    <!-- Icon & Label -->
                                    <div class="flex items-center gap-1.5 text-sm font-bold tracking-tight">
                                        <i data-lucide="printer" class="w-4 h-4 transition-transform group-hover:scale-110"
                                            :class="printReceiptOnSave ? 'text-white' : 'text-slate-500'"></i>
                                        <span>Print Receipt</span>
                                    </div>

                                    <input type="checkbox" x-model="printReceiptOnSave"
                                        class="sr-only">
                                </label>

                                <!-- Submit & Transfer Petition Button -->
                                <button type="button" @click="openConfirmationModal()"
                                    :disabled="receiptError !== null || receiptChecking"
                                    class="px-6 py-2.5 text-sm font-bold text-white bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 disabled:cursor-not-allowed rounded-xl shadow-md shadow-indigo-600/20 transition-all flex items-center gap-2 cursor-pointer transform hover:-translate-y-0.5 active:translate-y-0 whitespace-nowrap">
                                    <i data-lucide="send" class="w-4 h-4"></i>
                                    <span>Submit & Transfer Petition</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        @endif

        <!-- Premium Header Section for View Inward Petitions -->
        <div id="view-inward-petitions"
            class="relative overflow-hidden rounded-2xl bg-gradient-to-r from-[#1e293b] to-[#0f172a] border border-slate-700/50 shadow-lg mb-6 mt-2 scroll-mt-24">
            <div class="absolute top-0 right-0 -translate-y-12 translate-x-1/3">
                <div class="w-72 h-72 bg-indigo-500/20 rounded-full blur-[60px]"></div>
            </div>
            <div class="absolute bottom-0 left-0 translate-y-1/3 -translate-x-1/3">
                <div class="w-72 h-72 bg-teal-500/20 rounded-full blur-[60px]"></div>
            </div>

            <div class="relative px-6 py-6 sm:px-8 flex flex-col sm:flex-row items-center justify-between gap-4 z-10">
                <div class="text-center sm:text-left z-10">
                    <div class="flex flex-wrap items-center justify-center sm:justify-start gap-2.5 mb-1">
                        <h1 class="text-2xl sm:text-3xl font-black text-white tracking-tight drop-shadow-sm">
                            View Inward Petitions
                        </h1>
                        @if($hasInwardRole && !($currentUser->canAccess('view all petitions') && !session('is_impersonating_seat')))
                            <span
                                class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-teal-500/20 text-teal-300 border border-teal-500/30">
                                <i data-lucide="user-check" class="w-3.5 h-3.5"></i> My Registrations
                            </span>
                        @elseif(isset($isSeatLocked) && $isSeatLocked && isset($currentSeatName))
                            <span
                                class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-indigo-500/20 text-indigo-300 border border-indigo-500/30">
                                <i data-lucide="shield" class="w-3.5 h-3.5"></i> {{ $currentSeatName }}
                            </span>
                        @endif
                    </div>
                    <p class="text-slate-300 font-medium max-w-2xl text-sm">
                        Track and manage petitions registered through the inward section.
                    </p>
                </div>
                @if($canRegisterInward)
                    <div class="z-10">
                        <button type="button" @click="setFormVisibility(!showRegistrationForm)"
                            class="px-5 py-2.5 text-xs font-bold rounded-xl transition-all flex items-center gap-2 shadow-md cursor-pointer"
                            :class="showRegistrationForm ? 'text-slate-300 bg-slate-800/80 hover:bg-slate-700 border border-slate-700/50' : 'text-white bg-indigo-600 hover:bg-indigo-700 shadow-indigo-600/30'">
                            <span x-show="!showRegistrationForm" class="flex items-center gap-1.5">
                                <i data-lucide="plus-circle" class="w-4 h-4"></i> Register Inward Petition
                            </span>
                            <span x-show="showRegistrationForm" class="flex items-center gap-1.5" style="display: none;">
                                <i data-lucide="chevron-up" class="w-4 h-4"></i> Hide Registration Form
                            </span>
                        </button>
                    </div>
                @endif
            </div>
        </div>

        <!-- Unified Tabs (Visible to users who can view all petitions) -->
        @if(!$isSuperAdmin && (Auth::user()->canAccess('view petitions') || Auth::user()->canAccess('view all petitions')))
            @php $tab = 'inward'; @endphp
            <div
                class="flex flex-wrap sm:flex-nowrap items-center gap-1.5 p-1.5 rounded-2xl mb-6 w-full bg-slate-900/60 backdrop-blur-xl border border-slate-700/50 shadow-[inset_0_1px_0_rgba(255,255,255,0.05)]">
                <a href="{{ route('inward.enter_petition') }}"
                    class="flex-1 text-center flex items-center justify-center gap-2 px-4 py-1.5 rounded-xl text-sm font-semibold whitespace-nowrap transition-all duration-300 bg-gradient-to-r from-blue-600 to-indigo-600 text-white shadow-[0_0_20px_rgba(79,70,229,0.3)] border border-indigo-400/30">
                    <span>Inward Petitions</span>
                    <span
                        class="inline-flex items-center justify-center min-w-[20px] h-[20px] rounded-full text-[11px] font-black px-1.5 transition-colors bg-white text-indigo-700">{{ $unifiedCounts['inward'] ?? 0 }}</span>
                </a>
                <a href="{{ route('petitions.index', ['tab' => 'all']) }}"
                    class="flex-1 text-center flex items-center justify-center gap-2 px-4 py-1.5 rounded-xl text-sm font-semibold whitespace-nowrap transition-all duration-300 text-slate-400 hover:text-white hover:bg-slate-800/80 border border-transparent">
                    <span>All Petitions</span>
                    <span
                        class="inline-flex items-center justify-center min-w-[20px] h-[20px] rounded-full text-[11px] font-black px-1.5 transition-colors bg-white/20 text-white">{{ $unifiedCounts['all'] ?? 0 }}</span>
                </a>
                <a href="{{ route('petitions.index', ['tab' => 'received']) }}"
                    class="flex-1 text-center flex items-center justify-center gap-2 px-4 py-1.5 rounded-xl text-sm font-semibold whitespace-nowrap transition-all duration-300 text-slate-400 hover:text-white hover:bg-slate-800/80 border border-transparent">
                    <span>Desk Petitions</span>
                    <span
                        class="inline-flex items-center justify-center min-w-[20px] h-[20px] rounded-full text-[11px] font-black px-1.5 transition-colors bg-white/20 text-white">{{ $unifiedCounts['received'] ?? 0 }}</span>
                </a>
                <a href="{{ route('petitions.index', ['tab' => 'forwarded']) }}"
                    class="flex-1 text-center flex items-center justify-center gap-2 px-4 py-1.5 rounded-xl text-sm font-semibold whitespace-nowrap transition-all duration-300 text-slate-400 hover:text-white hover:bg-slate-800/80 border border-transparent">
                    <span>Forwarded Petitions</span>
                    <span
                        class="inline-flex items-center justify-center min-w-[20px] h-[20px] rounded-full text-[11px] font-black px-1.5 transition-colors bg-white/20 text-white">{{ $unifiedCounts['forwarded'] ?? 0 }}</span>
                </a>
                <a href="{{ route('petitions.index', ['tab' => 'vrs']) }}"
                    class="flex-1 text-center flex items-center justify-center gap-2 px-4 py-1.5 rounded-xl text-sm font-semibold whitespace-nowrap transition-all duration-300 text-slate-400 hover:text-white hover:bg-slate-800/80 border border-transparent">
                    <span>Verification Reports Received</span>
                    <span
                        class="inline-flex items-center justify-center min-w-[20px] h-[20px] rounded-full text-[11px] font-black px-1.5 transition-colors bg-white/20 text-white">{{ $unifiedCounts['vrs'] ?? 0 }}</span>
                </a>
                <a href="{{ route('petitions.index', ['tab' => 'decisions']) }}"
                    class="flex-1 text-center flex items-center justify-center gap-2 px-4 py-1.5 rounded-xl text-sm font-semibold whitespace-nowrap transition-all duration-300 text-slate-400 hover:text-white hover:bg-slate-800/80 border border-transparent">
                    <span>Final Decisions</span>
                    <span
                        class="inline-flex items-center justify-center min-w-[20px] h-[20px] rounded-full text-[11px] font-black px-1.5 transition-colors bg-white/20 text-white">{{ $unifiedCounts['decisions'] ?? 0 }}</span>
                </a>
            </div>
        @endif

        <!-- Filter Section -->
        @php
            $currentUser = Auth::user();
            $canFilterTransfer = $currentUser && (
                $isSuperAdmin ||
                (
                    $currentUser->canAccess('filter transfer') &&
                    !$currentUser->canAccess('access admin dashboard')
                )
            );

            $filterButtons = [
                'all' => 'All Petitions',
                'transferred' => 'Transferred',
                'returned' => 'Returned from CPSP',
            ];
        @endphp

        <!-- Filter and Data Table Section -->
        <div class="bg-white border border-slate-200 shadow-sm rounded-2xl overflow-hidden mt-6">
            <div class="p-6 border-b border-slate-200 bg-slate-50">
                <div class="flex flex-col gap-4">
                    @if($canFilterTransfer)
                        <!-- Filter Pills: All Petitions, Transferred, Returned from CPSP -->
                        <nav id="inward-filter-nav"
                            class="flex flex-nowrap items-center gap-2 overflow-x-auto hide-scrollbar mb-2"
                            aria-label="Filter inward transactions">
                            @foreach($filterButtons as $filterKey => $filterLabel)
                                @php
                                    $linkParams = array_merge(request()->except(['page', 'filter']), ['filter' => $filterKey]);
                                    if ($hideRegistrationForm) {
                                        $linkParams['hide_form'] = 1;
                                        unset($linkParams['show_form']);
                                    }
                                @endphp
                                <a href="{{ route('inward.enter_petition', $linkParams) }}#view-inward-petitions"
                                    data-filter-key="{{ $filterKey }}" @click.prevent="switchFilterTab('{{ $filterKey }}')" @class([
                                        'filter-pill px-4 py-1.5 inline-flex items-center gap-2 text-xs font-bold rounded-full border transition-all shadow-sm cursor-pointer',
                                        'bg-teal-600 text-white border-teal-600 shadow-sm' => $filter === $filterKey,
                                        'bg-indigo-50/50 text-indigo-700 border-indigo-200 hover:bg-indigo-100' => $filter !== $filterKey,
                                    ])>
                                    <span>{{ $filterLabel }}</span>
                                    @if(isset($counts))
                                        <span id="badge-{{ $filterKey }}" @class([
                                            'inline-flex items-center justify-center min-w-[18px] h-[18px] rounded-full text-[10px] font-black px-1.5 transition-colors',
                                            'bg-white text-teal-700' => $filter === $filterKey,
                                            'bg-rose-600 text-white animate-pulse shadow-[0_0_8px_rgba(225,29,72,0.5)]' => $filter !== $filterKey && $filterKey === 'returned' && $counts['returned'] > 0,
                                            'bg-indigo-600 text-white' => $filter !== $filterKey && !($filterKey === 'returned' && $counts['returned'] > 0),
                                        ])>
                                            {{ $counts[$filterKey] ?? 0 }}
                                        </span>
                                    @endif
                                </a>
                            @endforeach
                        </nav>
                    @endif

                    <form id="search-form" method="GET" action="{{ route('inward.enter_petition') }}"
                        class="flex flex-wrap gap-4 items-end" x-data="{ searchTimer: null }">
                        <input type="hidden" name="filter" id="filter-input" value="{{ $filter }}">
                        <input type="hidden" name="hide_form" id="hide-form-input"
                            value="{{ $hideRegistrationForm ? '1' : '0' }}">

                        <div class="flex-1 min-w-[200px]">
                            <label class="block text-xs font-medium text-slate-700 mb-1">Search Petitions</label>
                            <div class="relative flex items-center">
                                <i data-lucide="search" class="w-4 h-4 absolute left-3 text-slate-400"></i>
                                <input type="text" name="search" value="{{ request('search') }}"
                                    @input="clearTimeout(searchTimer); searchTimer = setTimeout(() => performLiveSearch(), 500)"
                                    placeholder="Receipt no, Unit petition no, Complainant ..."
                                    class="w-full pl-9 pr-3 py-[9px] rounded-lg border-slate-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm text-black">
                            </div>
                        </div>

                        <div class="flex-1 min-w-[150px]">
                            <label class="block text-xs font-medium text-slate-700 mb-1">Date From</label>
                            <input type="date" name="date_from" id="date_from" value="{{ request('date_from') }}"
                                @change="performLiveSearch()"
                                max="{{ now()->timezone(config('app.timezone', 'Asia/Kolkata'))->format('Y-m-d') }}"
                                class="w-full rounded-lg border-slate-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm py-[9px] text-slate-800 font-semibold"
                                style="color: #1e40af !important;">
                        </div>

                        <div class="flex-1 min-w-[150px]">
                            <label class="block text-xs font-medium text-slate-700 mb-1">Date To</label>
                            <input type="date" name="date_to" id="date_to" value="{{ request('date_to') }}"
                                @change="performLiveSearch()"
                                max="{{ now()->timezone(config('app.timezone', 'Asia/Kolkata'))->format('Y-m-d') }}"
                                class="w-full rounded-lg border-slate-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm py-[9px] text-slate-800 font-semibold"
                                style="color: #1e40af !important;">
                            <p id="dateRangeError" class="text-xs text-rose-600 mt-1 hidden font-semibold"
                                aria-live="polite"></p>
                        </div>

                        @if(isset($seats) && $seats->count() > 0)
                            <div class="flex-1 min-w-[150px]">
                                <label class="block text-xs font-medium text-slate-700 mb-1">
                                    Concerned Seat
                                    @if(isset($isSeatLocked) && $isSeatLocked)
                                        <span class="text-[10px] font-normal text-slate-500">(Assigned)</span>
                                    @endif
                                </label>
                                @if(isset($isSeatLocked) && $isSeatLocked)
                                    <select disabled
                                        class="w-full rounded-lg border-slate-300 bg-slate-100 text-slate-600 shadow-sm text-sm py-[9px] font-semibold cursor-not-allowed">
                                        @foreach($seats as $seat)
                                            <option value="{{ $seat->seat_id }}" {{ (string) ($defaultSeatId ?? '') === (string) $seat->seat_id ? 'selected' : '' }}>
                                                {{ $seat->seat_name }}
                                            </option>
                                        @endforeach
                                    </select>
                                    @if(isset($defaultSeatId))
                                        <input type="hidden" name="seat_id" value="{{ $defaultSeatId }}">
                                    @endif
                                @else
                                    <select name="seat_id" @change="performLiveSearch()"
                                        class="w-full rounded-lg border-slate-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm py-[9px] text-slate-800 font-semibold">
                                        <option value="">All Concerned Seats</option>
                                        @foreach($seats as $seat)
                                            <option value="{{ $seat->seat_id }}" {{ (string) request('seat_id') === (string) $seat->seat_id ? 'selected' : '' }}>
                                                {{ $seat->seat_name }}
                                            </option>
                                        @endforeach
                                    </select>
                                @endif
                            </div>
                        @endif

                        <div class="flex-none flex items-center gap-2">
                            <label class="block text-xs font-medium text-transparent mb-1">&nbsp;</label>
                            @if(request()->hasAny(['search', 'date_from', 'date_to']) || (!isset($isSeatLocked) || !$isSeatLocked) && request()->has('seat_id'))
                                @php
                                    $resetParams = ['filter' => $filter];
                                    if ($hideRegistrationForm) {
                                        $resetParams['hide_form'] = 1;
                                    }
                                    if (isset($isSeatLocked) && $isSeatLocked && isset($defaultSeatId)) {
                                        $resetParams['seat_id'] = $defaultSeatId;
                                    }
                                @endphp
                                <a href="{{ route('inward.enter_petition', $resetParams) }}#view-inward-petitions"
                                    class="bg-rose-50 hover:bg-rose-100 text-rose-600 border border-rose-200 font-semibold px-4 py-[9px] rounded-lg text-sm flex items-center gap-2 shadow-sm transition-all whitespace-nowrap"
                                    title="Clear all filters">
                                    <i data-lucide="rotate-ccw" class="w-4 h-4"></i>
                                    Reset
                                </a>
                            @endif

                            <button type="button" @click="performLiveSearch()"
                                class="bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 font-semibold px-4 py-[9px] rounded-lg text-sm flex items-center gap-2 shadow-sm transition-all whitespace-nowrap">
                                <i data-lucide="filter" class="w-4 h-4"></i>
                                Filter
                            </button>

                            @if(Auth::user()->canAccess('export petitions'))
                                <button type="submit" formaction="{{ route('inward.export') }}"
                                    class="bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 font-semibold px-4 py-[9px] rounded-lg text-sm flex items-center gap-2 shadow-sm transition-all whitespace-nowrap">
                                    <i data-lucide="file-spreadsheet" class="w-4 h-4"></i>
                                    Export
                                </button>
                            @endif
                        </div>
                    </form>
                </div>
            </div>

            <!-- Inward Transactions Table -->
            <div id="inward-table-container">
                @include('inward.partials.inward_table')
            </div>
        </div>

        <!-- SUGGESTION 3: CONFIRMATION MODAL (കൺഫർമേഷൻ പോപ്പ്-അപ്പ്) -->
        <div x-show="showConfirmModal" x-cloak x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100"
            x-transition:leave="transition ease-in duration-150" x-transition:leave-start="opacity-100 scale-100"
            x-transition:leave-end="opacity-0 scale-95"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-sm">

            <div
                class="bg-white rounded-2xl shadow-2xl border border-slate-200 max-w-lg w-full overflow-hidden p-6 sm:p-8 space-y-6">
                <div class="flex items-center gap-4">
                    <div
                        class="w-12 h-12 rounded-xl bg-indigo-50 border border-indigo-100 flex items-center justify-center text-indigo-600 shrink-0">
                        <i data-lucide="help-circle" class="w-6 h-6"></i>
                    </div>
                    <div>
                        <h3 class="text-lg font-bold text-slate-900">Confirm Petition Transfer</h3>
                        <p class="text-xs text-slate-500 mt-0.5">Please verify inward details before submitting</p>
                    </div>
                </div>

                <!-- Confirmation Summary Box -->
                <div class="bg-slate-50 p-5 rounded-xl border border-slate-200 space-y-3.5 text-sm">
                    <div class="flex justify-between items-center border-b border-slate-200/60 pb-3">
                        <span class="text-slate-500 font-medium">Receipt No:</span>
                        <span class="font-bold text-slate-900" x-text="receiptNo || 'Not specified'"></span>
                    </div>
                    <div class="flex justify-between items-center border-b border-slate-200/60 pb-3">
                        <span class="text-slate-500 font-medium">Date of Receipt:</span>
                        <span class="font-bold text-slate-900" x-text="formatDate(dateOfReceipt)"></span>
                    </div>
                    <div class="flex justify-between items-center border-b border-slate-200/60 pb-3">
                        <span class="text-slate-500 font-medium">Complainant:</span>
                        <span class="font-bold text-slate-900" x-text="complainantName || 'Not specified'"></span>
                    </div>
                    <template x-if="complainantPhone">
                        <div class="flex justify-between items-center border-b border-slate-200/60 pb-3">
                            <span class="text-slate-500 font-medium">Complainant Phone:</span>
                            <span class="font-bold text-slate-900 font-mono" x-text="complainantPhone"></span>
                        </div>
                    </template>
                    <div class="flex justify-between items-center border-b border-slate-200/60 pb-3">
                        <span class="text-slate-500 font-medium">Mode of Receipt:</span>
                        <span
                            class="font-semibold text-indigo-700 bg-indigo-50 px-2 py-0.5 rounded border border-indigo-100"
                            x-text="modeOfPetition && modeOfPetition.toLowerCase() === 'unit' && getSelectedUnitName() ? 'Unit (' + getSelectedUnitName() + ')' : (modeOfPetition || 'Direct')"></span>
                    </div>
                    <template
                        x-if="modeOfPetition && modeOfPetition.toLowerCase() === 'unit' && dateOfPetitionReceivedAtUnit">
                        <div class="flex justify-between items-center border-b border-slate-200/60 pb-3">
                            <span class="text-slate-500 font-medium">Received at Unit Date:</span>
                            <span class="font-bold text-slate-900" x-text="formatDate(dateOfPetitionReceivedAtUnit)"></span>
                        </div>
                    </template>
                    <div class="flex justify-between items-center border-b border-slate-200/60 pb-3">
                        <span class="text-slate-500 font-medium">Concerned Seat:</span>
                        <span class="font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded border border-emerald-200"
                            x-text="getSelectedSeatName()"></span>
                    </div>
                    <div class="flex justify-between items-center pt-1">
                        <span class="text-slate-500 font-medium">Print Receipt:</span>
                        <span class="font-bold text-xs px-2 py-0.5 rounded border"
                            :class="printReceiptOnSave ? 'text-indigo-700 bg-indigo-50 border-indigo-200' : 'text-slate-600 bg-slate-100 border-slate-200'"
                            x-text="printReceiptOnSave ? 'Yes (Print on Save)' : 'No (Skip print)'"></span>
                    </div>
                </div>

                <!-- Modal Action Buttons -->
                <div class="flex items-center justify-end gap-3 pt-4">
                    <button type="button" @click="showConfirmModal = false"
                        class="px-5 py-2.5 text-sm font-semibold text-slate-700 bg-slate-100 rounded-xl hover:bg-slate-200 transition-all">
                        Cancel & Edit
                    </button>
                    <button type="button" @click="submitFormNow()"
                        class="px-6 py-2.5 text-sm font-bold text-white bg-indigo-600 rounded-xl hover:bg-indigo-700 shadow-md shadow-indigo-600/20 transition-all flex items-center gap-2">
                        <i data-lucide="check-circle" class="w-4 h-4"></i>
                        Yes, Submit & Transfer
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script>
        function inwardPetitionForm() {
            let initialHidden = {{ $hideRegistrationForm ? 'true' : 'false' }};
            @if(!$errors->any() && !session('success'))
                try {
                    const urlParams = new URLSearchParams(window.location.search);
                    if (urlParams.has('show_form')) {
                        initialHidden = urlParams.get('show_form') !== '1';
                        if (!initialHidden) {
                            try { localStorage.setItem('inward_form_hidden', '0'); } catch (e) { }
                            document.cookie = "inward_form_hidden=0; path=/; max-age=31536000; SameSite=Lax";
                        }
                    } else if (urlParams.has('hide_form')) {
                        initialHidden = urlParams.get('hide_form') === '1';
                        if (initialHidden) {
                            try { localStorage.setItem('inward_form_hidden', '1'); } catch (e) { }
                            document.cookie = "inward_form_hidden=1; path=/; max-age=31536000; SameSite=Lax";
                        }
                    } else {
                        const stored = localStorage.getItem('inward_form_hidden');
                        if (stored !== null) {
                            initialHidden = stored === '1';
                        }
                    }
                } catch (e) { }
            @endif

                                return {
                showRegistrationForm: !initialHidden,
                receiptNo: '{{ old('receipt_no') }}',
                dateOfReceipt: '{{ now()->timezone(config('app.timezone', 'Asia/Kolkata'))->format('Y-m-d') }}',
                complainantName: '{{ old('complainants.0.name') }}',
                complainantPhone: '{{ old('complainants.0.phone') }}',
                complainantPhoneError: null,
                receiptError: null,
                receiptAvailable: false,
                receiptChecking: false,
                modeOfPetition: '{{ old('mode_of_petition_received', '') }}',
                selectedSeatId: '{{ old('seat_id', '') }}',
                selectedUnitId: '{{ old('unit_id', '') }}',
                petitionNumberAtUnit: '{{ old('petition_number_at_unit', '') }}',
                dateOfPetitionReceivedAtUnit: '{{ old('date_of_petition_received_at_unit', '') }}',
                showConfirmModal: false,
                printReceiptOnSave: {{ old('print_receipt') ? 'true' : (old('mode_of_petition_received') && in_array(strtolower(old('mode_of_petition_received')), ['direct', 'by hand']) ? 'true' : 'false') }},

                init() {
                    window.inwardFormState = this;
                    syncFilterLinks(!initialHidden);

                    this.$watch('modeOfPetition', (val) => {
                        if (val && (val.toLowerCase() === 'direct' || val.toLowerCase() === 'by hand')) {
                            this.printReceiptOnSave = true;
                        } else {
                            this.printReceiptOnSave = false;
                        }
                    });
                },

                setFormVisibility(visible) {
                    this.showRegistrationForm = visible;
                    const hiddenVal = visible ? '0' : '1';
                    try {
                        localStorage.setItem('inward_form_hidden', hiddenVal);
                    } catch (e) { }
                    document.cookie = "inward_form_hidden=" + hiddenVal + "; path=/; max-age=31536000; SameSite=Lax";

                    const hideInput = document.getElementById('hide-form-input');
                    if (hideInput) {
                        hideInput.value = hiddenVal;
                    }

                    try {
                        const currentUrl = new URL(window.location.href);
                        if (visible) {
                            currentUrl.searchParams.set('show_form', '1');
                            currentUrl.searchParams.delete('hide_form');
                        } else {
                            currentUrl.searchParams.set('hide_form', '1');
                            currentUrl.searchParams.delete('show_form');
                        }
                        window.history.replaceState({}, '', currentUrl.toString());
                    } catch (e) { }

                    syncFilterLinks(visible);

                    this.$nextTick(() => {
                        if (window.lucide) {
                            lucide.createIcons();
                        }
                    });
                },

                formatDate(val) {
                    if (!val) return 'Not specified';
                    try {
                        const parts = val.split('-');
                        if (parts.length === 3) {
                            return `${parts[2]}-${parts[1]}-${parts[0]}`;
                        }
                        return val;
                    } catch (e) {
                        return val;
                    }
                },

                getSelectedSeatName() {
                    // Reading this.selectedSeatId registers reactivity dependency in Alpine
                    const id = this.selectedSeatId;
                    const select = document.getElementById('seat_id');
                    if (select && select.selectedIndex >= 0) {
                        const selectedOpt = select.options[select.selectedIndex];
                        if (selectedOpt && selectedOpt.value !== "") {
                            return selectedOpt.text;
                        }
                    }
                    return 'Not specified';
                },

                getSelectedUnitName() {
                    // Reading this.selectedUnitId registers reactivity dependency in Alpine
                    const id = this.selectedUnitId;
                    const select = document.getElementById('unit_id');
                    if (select && select.selectedIndex >= 0) {
                        const selectedOpt = select.options[select.selectedIndex];
                        if (selectedOpt && selectedOpt.value !== "") {
                            return selectedOpt.text;
                        }
                    }
                    return '';
                },

                validateComplainantPhone() {
                    const val = (this.complainantPhone || '').trim();
                    if (val !== '' && !/^\d{10}$/.test(val)) {
                        this.complainantPhoneError = 'Complainant phone number must be a valid 10-digit mobile number.';
                        return false;
                    }
                    this.complainantPhoneError = null;
                    return true;
                },

                openConfirmationModal() {
                    this.formatReceiptNo();
                    const phoneValid = this.validateComplainantPhone();
                    const form = document.getElementById('inwardPetitionForm');
                    if (form && form.checkValidity() && phoneValid) {
                        this.showConfirmModal = true;
                    } else if (form) {
                        form.reportValidity();
                    }
                },

                submitFormNow() {
                    const form = document.getElementById('inwardPetitionForm');
                    if (form) {
                        form.submit();
                    }
                },

                formatReceiptNo() {
                    if (!this.receiptNo || typeof this.receiptNo !== 'string') return;
                    let val = this.receiptNo.trim();
                    if (!val) return;

                    const currentYear = new Date().getFullYear();

                    // If no slash is present, automatically append the current year
                    if (!val.includes('/')) {
                        this.receiptNo = `${val}/${currentYear}`;
                    } else if (val.endsWith('/')) {
                        this.receiptNo = `${val}${currentYear}`;
                    }
                },

                handleReceiptBlur() {
                    this.formatReceiptNo();
                    this.checkReceiptUniqueness();
                },

                focusNextField(event) {
                    if (event.target && event.target.id === 'receipt_no') {
                        this.formatReceiptNo();
                        this.checkReceiptUniqueness();
                    }
                    const formElements = Array.from(document.querySelectorAll('#inwardPetitionForm input, #inwardPetitionForm select, #inwardPetitionForm button'));
                    const currentIndex = formElements.indexOf(event.target);
                    if (currentIndex >= 0 && currentIndex < formElements.length - 1) {
                        formElements[currentIndex + 1].focus();
                    }
                },

                checkReceiptUniqueness() {
                    this.formatReceiptNo();

                    if (!this.receiptNo || this.receiptNo.trim() === '') {
                        this.receiptError = null;
                        this.receiptAvailable = false;
                        return;
                    }

                    this.receiptChecking = true;
                    this.receiptError = null;
                    this.receiptAvailable = false;

                    fetch('{{ route('petitions.checkPetitionNo') }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        },
                        body: JSON.stringify({ receipt_no: this.receiptNo.trim() })
                    })
                        .then(res => res.json())
                        .then(data => {
                            this.receiptChecking = false;
                            if (data.exists) {
                                this.receiptError = data.message || 'Receipt number already exists in database!';
                                this.receiptAvailable = false;
                            } else {
                                this.receiptError = null;
                                this.receiptAvailable = true;
                            }
                        })
                        .catch(err => {
                            this.receiptChecking = false;
                        });
                }
            };
        }
    </script>
    <script>
        window.triggerHiddenIframePrint = function (url) {
            try {
                const existing = document.getElementById('inwardAutoPrintFrame');
                if (existing) {
                    existing.remove();
                }

                const cleanUrl = new URL(url, window.location.origin);
                cleanUrl.searchParams.delete('autoprint');

                const iframe = document.createElement('iframe');
                iframe.id = 'inwardAutoPrintFrame';
                iframe.setAttribute('aria-hidden', 'true');
                iframe.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0;opacity:0;pointer-events:none;';

                iframe.onload = function () {
                    setTimeout(function () {
                        try {
                            if (iframe.contentWindow) {
                                iframe.contentWindow.focus();
                                iframe.contentWindow.print();
                            }
                        } catch (err) {
                            console.error('Hidden iframe receipt print failed:', err);
                        }
                    }, 250);
                };

                iframe.src = cleanUrl.toString();
                document.body.appendChild(iframe);
            } catch (e) {
                console.error('Failed to trigger hidden iframe print:', e);
            }
        };

        window.printInwardReceipt = function (url, autoPrint = false) {
            let targetUrl = url;
            if (autoPrint) {
                try {
                    const parsed = new URL(url, window.location.origin);
                    parsed.searchParams.set('autoprint', '1');
                    targetUrl = parsed.toString();
                } catch (e) { }
            }

            const w = 920;
            const h = 800;
            const left = Math.max(0, (window.screen.width - w) / 2);
            const top = Math.max(0, (window.screen.height - h) / 2);
            const printWin = window.open(targetUrl, 'ReceiptWindow', `width=${w},height=${h},top=${top},left=${left},scrollbars=yes,status=no,toolbar=no,menubar=no,location=no`);

            let popupOpened = false;
            try {
                if (printWin && !printWin.closed) {
                    printWin.focus();
                    popupOpened = true;
                }
            } catch (e) {
                popupOpened = false;
            }

            // Fallback when browsers block window.open() on DOMContentLoaded redirect
            if (!popupOpened && autoPrint) {
                window.triggerHiddenIframePrint(url);
            }
        };

        function syncFilterLinks(isFormVisible) {
            const pills = document.querySelectorAll('#inward-filter-nav [data-filter-key]');
            pills.forEach(pill => {
                try {
                    const url = new URL(pill.href, window.location.origin);
                    if (isFormVisible) {
                        url.searchParams.set('show_form', '1');
                        url.searchParams.delete('hide_form');
                    } else {
                        url.searchParams.set('hide_form', '1');
                        url.searchParams.delete('show_form');
                    }
                    pill.href = url.toString();
                } catch (e) { }
            });

            const resetLink = document.querySelector('a[title="Clear all filters"]');
            if (resetLink) {
                try {
                    const url = new URL(resetLink.href, window.location.origin);
                    if (isFormVisible) {
                        url.searchParams.set('show_form', '1');
                        url.searchParams.delete('hide_form');
                    } else {
                        url.searchParams.set('hide_form', '1');
                        url.searchParams.delete('show_form');
                    }
                    resetLink.href = url.toString();
                } catch (e) { }
            }
        }

        function switchFilterTab(filterKey) {
            const filterInput = document.getElementById('filter-input');
            if (filterInput) {
                filterInput.value = filterKey;
            }

            updateFilterPillsUI(filterKey);

            try {
                const url = new URL(window.location.href);
                url.searchParams.set('filter', filterKey);
                url.searchParams.delete('page');

                const isFormHidden = (window.inwardFormState && !window.inwardFormState.showRegistrationForm) ||
                    localStorage.getItem('inward_form_hidden') === '1' ||
                    url.searchParams.get('hide_form') === '1';

                if (isFormHidden) {
                    url.searchParams.set('hide_form', '1');
                    url.searchParams.delete('show_form');
                } else {
                    url.searchParams.set('show_form', '1');
                    url.searchParams.delete('hide_form');
                }
                url.hash = 'view-inward-petitions';
                window.history.pushState({ filter: filterKey }, '', url.toString());
            } catch (e) { }

            performLiveSearch();
        }

        function updateFilterPillsUI(activeKey) {
            const pills = document.querySelectorAll('#inward-filter-nav [data-filter-key]');
            pills.forEach(pill => {
                const key = pill.getAttribute('data-filter-key');
                const badge = pill.querySelector('#badge-' + key);
                if (key === activeKey) {
                    pill.className = 'filter-pill px-4 py-1.5 inline-flex items-center gap-2 text-xs font-bold rounded-full border transition-all shadow-sm cursor-pointer bg-teal-600 text-white border-teal-600 shadow-sm';
                    if (badge) {
                        badge.className = 'inline-flex items-center justify-center min-w-[18px] h-[18px] rounded-full text-[10px] font-black px-1.5 transition-colors bg-white text-teal-700';
                    }
                } else {
                    pill.className = 'filter-pill px-4 py-1.5 inline-flex items-center gap-2 text-xs font-bold rounded-full border transition-all shadow-sm cursor-pointer bg-indigo-50/50 text-indigo-700 border-indigo-200 hover:bg-indigo-100';
                    if (badge) {
                        const count = parseInt(badge.innerText.trim()) || 0;
                        if (key === 'returned' && count > 0) {
                            badge.className = 'inline-flex items-center justify-center min-w-[18px] h-[18px] rounded-full text-[10px] font-black px-1.5 transition-colors bg-rose-600 text-white animate-pulse shadow-[0_0_8px_rgba(225,29,72,0.5)]';
                        } else {
                            badge.className = 'inline-flex items-center justify-center min-w-[18px] h-[18px] rounded-full text-[10px] font-black px-1.5 transition-colors bg-indigo-600 text-white';
                        }
                    }
                }
            });
        }

        function performLiveSearch(customUrl) {
            const form = document.getElementById('search-form');
            if (!form) return;
            if (window.validateDateRange && !window.validateDateRange(form)) {
                return;
            }
            let url;
            if (customUrl) {
                url = new URL(customUrl, window.location.origin);
            } else {
                url = new URL(form.action);
                const formData = new FormData(form);
                const params = new URLSearchParams(formData);
                url.search = params.toString();

                try {
                    const currentUrl = new URL(window.location.href);
                    currentUrl.search = params.toString();
                    currentUrl.hash = 'view-inward-petitions';
                    window.history.replaceState({}, '', currentUrl.toString());
                } catch (e) { }
            }

            const tableContainer = document.getElementById('inward-table-container');
            if (tableContainer) {
                tableContainer.style.opacity = '0.6';
            }

            fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(res => {
                    if (!res.ok) throw new Error('Request failed with status ' + res.status);
                    return res.text();
                })
                .then(html => {
                    if (tableContainer) {
                        tableContainer.innerHTML = html;
                        tableContainer.style.opacity = '1';
                    }
                    if (window.lucide) {
                        lucide.createIcons();
                    }

                    const countsData = document.getElementById('counts-data');
                    if (countsData) {
                        const counts = {
                            all: parseInt(countsData.getAttribute('data-all')) || 0,
                            transferred: parseInt(countsData.getAttribute('data-transferred')) || 0,
                            returned: parseInt(countsData.getAttribute('data-returned')) || 0
                        };

                        const currentFilter = document.getElementById('filter-input')?.value || 'all';

                        ['all', 'transferred', 'returned'].forEach(key => {
                            const badge = document.getElementById('badge-' + key);
                            if (badge) {
                                badge.innerText = counts[key];
                                if (key !== currentFilter) {
                                    if (key === 'returned' && counts[key] > 0) {
                                        badge.className = 'inline-flex items-center justify-center min-w-[18px] h-[18px] rounded-full text-[10px] font-black px-1.5 transition-colors bg-rose-600 text-white animate-pulse shadow-[0_0_8px_rgba(225,29,72,0.5)]';
                                    } else {
                                        badge.className = 'inline-flex items-center justify-center min-w-[18px] h-[18px] rounded-full text-[10px] font-black px-1.5 transition-colors bg-indigo-600 text-white';
                                    }
                                }
                            }
                        });
                    }
                })
                .catch(() => {
                    if (tableContainer) tableContainer.style.opacity = '1';
                });
        }

        document.addEventListener('DOMContentLoaded', function () {
            const tableContainer = document.getElementById('inward-table-container');
            if (tableContainer) {
                tableContainer.addEventListener('click', function (e) {
                    const link = e.target.closest('a');
                    if (link && link.href && link.closest('.pagination, nav[role="navigation"]')) {
                        e.preventDefault();
                        try {
                            const pageUrl = new URL(link.href, window.location.origin);
                            const newUrl = new URL(window.location.href);
                            if (pageUrl.searchParams.has('page')) {
                                newUrl.searchParams.set('page', pageUrl.searchParams.get('page'));
                            }
                            window.history.pushState({}, '', newUrl.toString());
                        } catch (e) { }
                        performLiveSearch(link.href);
                    }
                });
            }

            window.addEventListener('popstate', function () {
                try {
                    const urlParams = new URLSearchParams(window.location.search);
                    const filter = urlParams.get('filter') || 'all';
                    const filterInput = document.getElementById('filter-input');
                    if (filterInput) filterInput.value = filter;
                    updateFilterPillsUI(filter);
                    performLiveSearch();
                } catch (e) { }
            });
        });
    </script>

    <!-- Reassign to CPSP Modal -->
    <div x-data="{ open: false, petitionId: null, receiptNo: '', returnReason: '', returnedBy: '', returnedAt: '', returnedSeat: '' }"
        @open-reassign-modal.window="open = true; petitionId = $event.detail.id; receiptNo = $event.detail.receipt; returnReason = $event.detail.reason || ''; returnedBy = $event.detail.by || ''; returnedAt = $event.detail.at || ''; returnedSeat = $event.detail.seat || ''; $nextTick(() => { if (window.lucide) { lucide.createIcons(); } });"
        class="relative z-[100]" aria-labelledby="modal-title" role="dialog" aria-modal="true" x-cloak x-show="open">
        <div class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm transition-opacity" x-show="open"
            x-transition:enter="ease-out duration-300" x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100" x-transition:leave="ease-in duration-200"
            x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"></div>

        <div class="fixed inset-0 z-10 w-screen overflow-y-auto">
            <div class="flex min-h-full items-end justify-center p-4 text-center sm:items-center sm:p-0">
                <div x-show="open" x-transition:enter="ease-out duration-300"
                    x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                    x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
                    x-transition:leave="ease-in duration-200"
                    x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
                    x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95" @click.away="open = false"
                    class="relative transform overflow-visible rounded-2xl bg-white text-left shadow-[0_20px_60px_-15px_rgba(0,0,0,0.2)] transition-all sm:my-8 sm:w-full sm:max-w-lg border border-slate-100">

                    <form :action="'{{ url('inward/petitions') }}/' + petitionId + '/reassign'" method="POST">
                        @csrf
                        <div
                            class="px-6 py-5 border-b border-slate-100 flex items-center justify-between rounded-t-2xl relative overflow-hidden bg-white">
                            <div class="flex items-center gap-4 relative z-10">
                                <div
                                    class="w-12 h-12 rounded-2xl bg-white shadow-sm border border-rose-100 text-rose-600 flex items-center justify-center">
                                    <i data-lucide="rotate-ccw" class="w-6 h-6"></i>
                                </div>
                                <div>
                                    <h3 class="text-xl font-bold text-indigo-900 tracking-tight" id="modal-title">
                                        Re-transfer Petition to CPSP
                                    </h3>
                                    <p class="text-[13px] text-blue-600 font-medium mt-0.5">
                                        Select a new seat to re-transfer petition <strong x-text="receiptNo"
                                            class="text-teal-600 font-bold ml-0.5 font-mono"></strong>
                                    </p>
                                </div>
                            </div>
                            <button type="button" @click="open = false"
                                class="text-blue-400 hover:text-blue-600 p-2 rounded-xl hover:bg-blue-50 transition-all relative z-10 focus:outline-none">
                                <i data-lucide="x" class="w-5 h-5"></i>
                            </button>
                        </div>

                        <div class="p-6 space-y-6 bg-white">
                            <!-- Reason for Return Banner -->
                            <div x-show="returnReason"
                                class="rounded-2xl bg-rose-50 border border-rose-200/80 p-4 space-y-2.5">
                                <div
                                    class="flex items-center gap-2 text-rose-800 text-xs font-bold uppercase tracking-wider">
                                    <i data-lucide="alert-circle" class="w-4 h-4 text-rose-500"></i>
                                    <span>Reason for Return</span>
                                </div>
                                <div class="bg-white/90 rounded-xl p-3 border border-rose-100 shadow-sm">
                                    <p class="text-sm text-rose-950 font-semibold leading-relaxed break-words"
                                        x-text="returnReason"></p>
                                </div>
                                <div
                                    class="flex flex-wrap items-center justify-between gap-2 text-[11px] text-rose-700/80 pt-0.5">
                                    <span x-show="returnedBy" class="font-medium text-slate-700 flex items-center gap-1">
                                        <i data-lucide="user" class="w-3.5 h-3.5 text-rose-400"></i>
                                        <span>Returned by: <strong x-text="returnedBy"></strong></span>
                                        <span x-show="returnedSeat" class="text-slate-500 font-normal">(<span
                                                x-text="returnedSeat"></span>)</span>
                                    </span>
                                    <span x-show="returnedAt" class="text-slate-400 flex items-center gap-1">
                                        <i data-lucide="clock" class="w-3.5 h-3.5"></i>
                                        <span x-text="returnedAt"></span>
                                    </span>
                                </div>
                            </div>

                            <div class="space-y-2.5">
                                <label class="block text-[15px] font-bold text-indigo-900 mb-1">
                                    Select Seat <span class="required-mark text-red-600 font-bold ml-1"
                                        style="color: #dc2626 !important;">*</span>
                                </label>
                                <div class="relative">
                                    <select name="seat_id" required
                                        class="appearance-none block w-full px-4 py-3 text-sm bg-blue-50 border border-blue-200 rounded-xl text-blue-900 focus:bg-white focus:ring-4 focus:ring-blue-500/10 focus:border-blue-500 outline-none transition-all shadow-inner">
                                        <option value="">Select a seat...</option>
                                        @foreach($seats as $seat)
                                            <option value="{{ $seat->seat_id }}">{{ $seat->seat_name }}
                                                {{ $seat->activeAssignment && $seat->activeAssignment->user ? '(' . $seat->activeAssignment->user->name . ')' : '' }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <div
                                        class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-4 text-blue-500">
                                        <i data-lucide="chevron-down" class="w-4 h-4"></i>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div
                            class="px-6 py-5 bg-slate-50/80 border-t border-slate-100 flex flex-col-reverse sm:flex-row items-center gap-3 rounded-b-2xl">
                            <button type="submit"
                                class="w-full sm:w-auto px-7 py-2.5 text-sm font-bold text-white bg-teal-600 hover:bg-teal-700 rounded-xl shadow-lg shadow-teal-600/20 transition-all flex items-center justify-center gap-2 focus:ring-4 focus:ring-teal-500/20 outline-none hover:-translate-y-0.5 active:translate-y-0">
                                Confirm Transfer
                            </button>
                            <button type="button" @click="open = false"
                                class="w-full sm:w-auto px-6 py-2.5 text-sm font-bold text-blue-600 bg-white border border-blue-200 rounded-xl hover:bg-blue-50 hover:text-blue-700 transition-all focus:ring-4 focus:ring-blue-100 outline-none">
                                Cancel
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Delete Returned Petition Confirmation Modal -->
    @php
        $canUnlinkOnDelete = $currentUser && (
            $currentUser->canAccess('access admin dashboard')
            || $currentUser->hasRole(['super admin', 'Super Admin', 'developer', 'Developer', 'admin', 'Admin'])
            || $currentUser->canAccess('link petitions')
            || $currentUser->canLinkRelatedPetitions()
        );
    @endphp
    <div x-data="{ open: false, petitionId: null, receiptNo: '', returnReason: '', deletionReason: '', isLinked: false, linkedSummary: '', unlinkUrl: '', unlinkAndDelete: false }"
        @open-delete-modal.window="open = true; petitionId = $event.detail.id; receiptNo = $event.detail.receipt; returnReason = $event.detail.reason || ''; deletionReason = ''; isLinked = Boolean($event.detail.isLinked); linkedSummary = $event.detail.linkedSummary || ''; unlinkUrl = $event.detail.unlinkUrl || ''; unlinkAndDelete = false; $nextTick(() => { if (window.lucide) { lucide.createIcons(); } });"
        class="relative z-[100]" aria-labelledby="delete-modal-title" role="dialog" aria-modal="true" x-cloak x-show="open">
        <div class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm transition-opacity" x-show="open"
            x-transition:enter="ease-out duration-300" x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100" x-transition:leave="ease-in duration-200"
            x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"></div>

        <div class="fixed inset-0 z-10 w-screen overflow-y-auto">
            <div class="flex min-h-full items-end justify-center p-4 text-center sm:items-center sm:p-0">
                <div x-show="open" x-transition:enter="ease-out duration-300"
                    x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                    x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
                    x-transition:leave="ease-in duration-200"
                    x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
                    x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95" @click.away="open = false"
                    class="relative transform overflow-visible rounded-2xl bg-white text-left shadow-[0_20px_60px_-15px_rgba(0,0,0,0.2)] transition-all sm:my-8 sm:w-full sm:max-w-md border border-slate-100">

                    <form :action="'{{ url('inward/petitions') }}/' + petitionId" method="POST">
                        @csrf
                        @method('DELETE')

                        <div
                            class="px-6 py-5 border-b border-slate-100 flex items-center justify-between rounded-t-2xl relative overflow-hidden bg-white">
                            <div class="flex items-center gap-4 relative z-10">
                                <div
                                    class="w-12 h-12 rounded-2xl bg-rose-50 shadow-sm border border-rose-100 text-rose-600 flex items-center justify-center shrink-0">
                                    <i data-lucide="trash-2" class="w-6 h-6"></i>
                                </div>
                                <div>
                                    <h3 class="text-xl font-bold text-slate-900 tracking-tight" id="delete-modal-title">
                                        Permanent Delete
                                    </h3>
                                    <p class="text-[13px] text-slate-500 font-medium mt-0.5">
                                        Receipt No: <strong x-text="receiptNo"
                                            class="text-rose-600 font-bold ml-0.5 font-mono"></strong>
                                    </p>
                                </div>
                            </div>
                            <button type="button" @click="open = false"
                                class="text-slate-400 hover:text-slate-600 p-2 rounded-xl hover:bg-slate-50 transition-all relative z-10 focus:outline-none">
                                <i data-lucide="x" class="w-5 h-5"></i>
                            </button>
                        </div>

                        <div class="p-6 space-y-4 bg-white">
                            <!-- Reason for Return Banner -->
                            <div x-show="returnReason"
                                class="rounded-2xl bg-rose-50 border border-rose-200/80 p-4 space-y-2">
                                <div
                                    class="flex items-center gap-2 text-rose-800 text-xs font-bold uppercase tracking-wider">
                                    <i data-lucide="alert-circle" class="w-4 h-4 text-rose-500"></i>
                                    <span>Desk Return Reason</span>
                                </div>
                                <div class="bg-white/90 rounded-xl p-3 border border-rose-100 shadow-sm">
                                    <p class="text-sm text-rose-950 font-semibold leading-relaxed break-words"
                                        x-text="returnReason"></p>
                                </div>
                            </div>

                            <!-- Linked Petition Warning -->
                            <div x-show="isLinked"
                                class="rounded-2xl bg-amber-50 border border-amber-200 p-4 space-y-2.5">
                                <div class="flex items-start gap-2.5">
                                    <i data-lucide="link-2" class="w-4 h-4 text-amber-600 shrink-0 mt-0.5"></i>
                                    <div class="space-y-1">
                                        <p class="text-xs font-extrabold text-amber-900 uppercase tracking-wider">
                                            Linked Duplicate Detected
                                        </p>
                                        <p class="text-xs text-amber-900 font-semibold leading-relaxed" x-text="linkedSummary"></p>
                                    </div>
                                </div>
                                <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                                    <a x-show="unlinkUrl" :href="unlinkUrl" target="_blank"
                                        class="inline-flex items-center gap-1.5 text-xs font-bold text-indigo-700 hover:text-indigo-900 underline">
                                        <span>Open Petition to Unlink</span>
                                        <i data-lucide="external-link" class="w-3.5 h-3.5"></i>
                                    </a>
                                    @if(!$canUnlinkOnDelete)
                                        <span class="text-[11px] font-semibold text-amber-800">
                                            Please unlink the linked reference(s) first (or contact Admin).
                                        </span>
                                    @endif
                                </div>
                                @if($canUnlinkOnDelete)
                                    <label class="flex items-start gap-2.5 pt-2 border-t border-amber-200/80 cursor-pointer">
                                        <input type="checkbox" name="unlink_and_delete" value="1" x-model="unlinkAndDelete"
                                            class="mt-0.5 rounded border-amber-400 text-rose-600 focus:ring-rose-500">
                                        <span class="text-xs font-bold text-amber-950">
                                            Unlink all linked references and permanently delete this petition
                                        </span>
                                    </label>
                                @endif
                            </div>

                            <!-- Permanent Deletion Warning -->
                            <div class="rounded-xl bg-rose-50 border border-rose-200 p-3.5 flex items-start gap-3">
                                <i data-lucide="alert-octagon" class="w-5 h-5 text-rose-600 shrink-0 mt-0.5"></i>
                                <p class="text-xs text-rose-900 leading-relaxed font-medium">
                                    <strong>Caution:</strong> This petition will be <strong>permanently deleted</strong>.
                                    Attached files and records will be purged immediately without moving to the Recycle Bin.
                                </p>
                            </div>

                            <!-- Mandatory Reason for Deletion -->
                            <div class="space-y-1.5">
                                <label for="deletion_reason"
                                    class="block text-xs font-bold text-slate-700 uppercase tracking-wider">
                                    Deletion Reason <span class="text-rose-500">*</span>
                                </label>
                                <textarea name="deletion_reason" id="deletion_reason" rows="3" required
                                    x-model="deletionReason"
                                    placeholder="Enter the reason for deleting this petition (e.g., Wrong department, Entered in error)..."
                                    class="w-full text-sm rounded-xl border border-slate-200 focus:border-rose-500 focus:ring-2 focus:ring-rose-500/20 p-3 outline-none resize-none transition-all placeholder:text-slate-400 font-medium"></textarea>
                                <p class="text-[11px] text-slate-400 font-medium">This reason and action will be recorded in
                                    the audit log.</p>
                            </div>
                        </div>

                        <div
                            class="px-6 py-5 bg-slate-50/80 border-t border-slate-100 flex flex-col-reverse sm:flex-row items-center justify-end gap-3 rounded-b-2xl">
                            <button type="button" @click="open = false"
                                class="w-full sm:w-auto px-6 py-2.5 text-sm font-bold text-slate-600 bg-white border border-slate-200 rounded-xl hover:bg-slate-50 hover:text-slate-700 transition-all focus:ring-4 focus:ring-slate-100 outline-none">
                                Cancel
                            </button>
                            <button type="submit" :disabled="!deletionReason.trim() || (isLinked && !unlinkAndDelete)"
                                class="w-full sm:w-auto px-7 py-2.5 text-sm font-bold text-white bg-rose-600 hover:bg-rose-700 disabled:opacity-50 disabled:cursor-not-allowed rounded-xl shadow-lg shadow-rose-600/20 transition-all flex items-center justify-center gap-2 focus:ring-4 focus:ring-rose-500/20 outline-none hover:-translate-y-0.5 active:translate-y-0">
                                <i data-lucide="trash-2" class="w-4 h-4"></i>
                                <span>Permanently Delete</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    @if(session('receipt_petition_hashid') && $currentUser && $currentUser->canAccess('print inward receipt'))
        <!-- Direct Auto-Print on Successful Inward Registration when Print Receipt is checked -->
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                try {
                    window.printInwardReceipt('{{ route('inward.receipt', session('receipt_petition_hashid')) }}', true);
                } catch (e) {
                    console.error('Direct print error:', e);
                }
            });
        </script>
    @endif

    <!-- Edit Inward Petition Modal -->
    <div x-data="{
                            open: false,
                            petitionId: null,
                            receiptNo: '',
                            dateOfReceipt: '',
                            modeOfPetition: '',
                            unitId: '',
                            petitionNumberAtUnit: '',
                            dateAtUnit: '',
                            dateAtUnitError: '',
                            modeOthers: '',
                            complainantName: '',
                            complainantPhone: '',
                            complainantPhoneError: '',
                            selectedSeatId: '',
                            receiptError: null,
                            receiptChecking: false,
                            printReceiptOnUpdate: false,

                            formatReceiptNo() {
                                if (!this.receiptNo || typeof this.receiptNo !== 'string') return;
                                let val = this.receiptNo.trim();
                                if (!val) return;
                                const currentYear = new Date().getFullYear();
                                if (!val.includes('/')) {
                                    this.receiptNo = `${val}/${currentYear}`;
                                } else if (val.endsWith('/')) {
                                    this.receiptNo = `${val}${currentYear}`;
                                }
                            },

                            checkReceiptUniqueness() {
                                this.formatReceiptNo();
                                if (!this.receiptNo || this.receiptNo.trim() === '') {
                                    this.receiptError = null;
                                    return;
                                }
                                this.receiptChecking = true;
                                this.receiptError = null;

                                fetch('{{ route('petitions.checkPetitionNo') }}', {
                                    method: 'POST',
                                    headers: {
                                        'Content-Type': 'application/json',
                                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                                    },
                                    body: JSON.stringify({ 
                                        receipt_no: this.receiptNo.trim(),
                                        petition_id: this.petitionId
                                    })
                                })
                                .then(res => res.json())
                                .then(data => {
                                    this.receiptChecking = false;
                                    if (data.exists) {
                                        this.receiptError = data.message || 'Receipt number already exists in database!';
                                    } else {
                                        this.receiptError = null;
                                    }
                                })
                                .catch(() => {
                                    this.receiptChecking = false;
                                });
                            }
                        }" @open-edit-inward-modal.window="
                            open = true;
                            petitionId = $event.detail.hashid;
                            receiptNo = $event.detail.receipt_no || '';
                            dateOfReceipt = $event.detail.date_of_petition_received || '';
                            modeOfPetition = ($event.detail.mode || '');
                            unitId = $event.detail.unit_id || '';
                            petitionNumberAtUnit = $event.detail.petition_number_at_unit || '';
                            dateAtUnit = $event.detail.date_at_unit || '';
                            dateAtUnitError = '';
                            modeOthers = $event.detail.mode_others || '';
                            complainantName = $event.detail.complainant_name || '';
                            complainantPhone = $event.detail.complainant_phone || '';
                            complainantPhoneError = '';
                            selectedSeatId = $event.detail.seat_id || '';
                            receiptError = null;
                            receiptChecking = false;
                            printReceiptOnUpdate = false;
                            $nextTick(() => { if (window.lucide) { lucide.createIcons(); } });
                        " class="relative z-[100]" aria-labelledby="edit-inward-modal-title" role="dialog"
        aria-modal="true" x-cloak x-show="open">
        <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm transition-opacity" x-show="open"
            x-transition:enter="ease-out duration-300" x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100" x-transition:leave="ease-in duration-200"
            x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"></div>

        <div class="fixed inset-0 z-10 w-screen overflow-y-auto">
            <div class="flex min-h-full items-end justify-center p-4 text-center sm:items-center sm:p-0">
                <div x-show="open" x-transition:enter="ease-out duration-300"
                    x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                    x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
                    x-transition:leave="ease-in duration-200"
                    x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
                    x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95" @click.away="open = false"
                    class="relative transform overflow-visible rounded-2xl bg-white text-left shadow-[0_25px_70px_-15px_rgba(0,0,0,0.3)] transition-all sm:my-8 sm:w-full sm:max-w-2xl border border-slate-100">

                    <form :action="'{{ url('inward/petitions') }}/' + petitionId" method="POST">
                        @csrf
                        @method('PUT')

                        <!-- Modal Header -->
                        <div
                            class="px-6 py-5 border-b border-slate-100 flex items-center justify-between rounded-t-2xl relative overflow-hidden bg-slate-900 text-white">
                            <div class="flex items-center gap-3.5 relative z-10">
                                <div
                                    class="w-10 h-10 rounded-xl bg-amber-500/20 border border-amber-400/30 text-amber-300 flex items-center justify-center shrink-0">
                                    <i data-lucide="edit-3" class="w-5 h-5"></i>
                                </div>
                                <div>
                                    <h3 class="text-lg font-bold text-white tracking-tight" id="edit-inward-modal-title">
                                        Edit Inward Petition
                                    </h3>
                                    <p class="text-xs text-slate-300 font-medium">
                                        Receipt No: <span x-text="receiptNo"
                                            class="font-mono font-bold text-amber-300 ml-1"></span>
                                    </p>
                                </div>
                            </div>
                            <button type="button" @click="open = false"
                                class="text-slate-400 hover:text-white p-2 rounded-xl hover:bg-slate-800 transition-all relative z-10 focus:outline-none cursor-pointer">
                                <i data-lucide="x" class="w-5 h-5"></i>
                            </button>
                        </div>

                        <!-- Modal Body -->
                        <div class="p-6 space-y-4 max-h-[75vh] overflow-y-auto bg-white">
                            <!-- Receipt No & Date -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div class="space-y-1.5">
                                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">
                                        Receipt Number <span class="text-red-500">*</span>
                                    </label>
                                    <input type="text" name="receipt_no" x-model="receiptNo"
                                        @blur="checkReceiptUniqueness()" required
                                        class="block w-full px-3.5 py-2.5 text-sm bg-white border border-slate-200 rounded-xl text-slate-900 focus:ring-4 focus:ring-indigo-500/10 focus:border-indigo-600 outline-none transition-all font-mono font-bold">
                                    <p x-show="receiptChecking" class="text-xs text-indigo-600 font-medium animate-pulse">
                                        Checking receipt
                                        number...</p>
                                    <p x-show="receiptError" x-text="receiptError"
                                        class="text-xs text-rose-600 font-semibold"></p>
                                </div>

                                <div class="space-y-1.5">
                                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">
                                        Date of Receipt <span class="text-red-500">*</span>
                                    </label>
                                    <input type="date" name="date_of_petition_received" x-model="dateOfReceipt" required
                                        max="{{ now()->timezone(config('app.timezone', 'Asia/Kolkata'))->format('Y-m-d') }}"
                                        class="block w-full px-3.5 py-2.5 text-sm bg-white border border-slate-200 rounded-xl text-slate-900 focus:ring-4 focus:ring-indigo-500/10 focus:border-indigo-600 outline-none transition-all">
                                </div>
                            </div>

                            <!-- Mode of Receipt -->
                            <div class="space-y-1.5">
                                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">
                                    Mode of Receipt <span class="text-red-500">*</span>
                                </label>
                                <select name="mode_of_petition_received" x-model="modeOfPetition" required
                                    @change="dateAtUnitError = ''; $refs.dateAtUnit.setCustomValidity('')"
                                    class="block w-full px-3.5 py-2.5 text-sm font-semibold bg-white border border-slate-200 rounded-xl text-slate-900 focus:ring-4 focus:ring-indigo-500/10 focus:border-indigo-600 outline-none transition-all">
                                    <option value="">Select Mode</option>
                                    <option value="Tapal">Tapal</option>
                                    <option value="Email">Email</option>
                                    <option value="Direct">Direct</option>
                                    <option value="Whatsapp">Whatsapp</option>
                                    <option value="Tollfree">Tollfree</option>
                                    <option value="Unit">Unit</option>
                                    <option value="iaps">iAPS</option>
                                    <option value="Government">Government</option>
                                    <option value="others">Others</option>
                                </select>
                            </div>

                            <!-- Unit Nested Fields -->
                            <div x-show="modeOfPetition && modeOfPetition.toLowerCase() === 'unit'"
                                x-transition:enter="transition ease-out duration-200"
                                class="bg-indigo-50/70 p-4 rounded-xl border border-indigo-100 grid grid-cols-1 md:grid-cols-3 gap-3">
                                <div class="space-y-1.5">
                                    <label class="block text-xs font-bold text-indigo-900 uppercase tracking-wider">
                                        Concerned Unit <span class="text-red-500">*</span>
                                    </label>
                                    <select name="unit_id" x-model="unitId"
                                        :required="modeOfPetition && modeOfPetition.toLowerCase() === 'unit'"
                                        class="block w-full px-3.5 py-2 text-sm bg-white border border-indigo-200 rounded-xl text-slate-900 focus:ring-4 focus:ring-indigo-500/10 focus:border-indigo-600 outline-none transition-all">
                                        <option value="">Select Unit</option>
                                        @foreach($units as $unit)
                                            <option value="{{ $unit->unit_id }}">{{ $unit->unit_name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="space-y-1.5">
                                    <label class="block text-xs font-bold text-indigo-900 uppercase tracking-wider">
                                        Petition No. at Unit
                                    </label>
                                    <input type="text" name="petition_number_at_unit" x-model="petitionNumberAtUnit"
                                        maxlength="30" placeholder="Optional..."
                                        class="block w-full px-3.5 py-2 text-sm bg-white border border-indigo-200 rounded-xl text-slate-900 focus:ring-4 focus:ring-indigo-500/10 focus:border-indigo-600 outline-none transition-all">
                                </div>
                                <div class="space-y-1.5">
                                    <label class="block text-xs font-bold text-indigo-900 uppercase tracking-wider">
                                        Date Received at Unit
                                        <span x-show="modeOfPetition && modeOfPetition.toLowerCase() === 'unit'"
                                            class="text-red-500">*</span>
                                    </label>
                                    <input type="date" name="date_of_petition_received_at_unit" x-model="dateAtUnit"
                                        x-ref="dateAtUnit"
                                        :required="modeOfPetition && modeOfPetition.toLowerCase() === 'unit'"
                                        @invalid="dateAtUnitError = 'Date of Petition Received at Unit is required when Mode of Petition is Unit.'; $event.target.setCustomValidity(dateAtUnitError)"
                                        @input="dateAtUnitError = ''; $event.target.setCustomValidity('')"
                                        max="{{ now()->timezone(config('app.timezone', 'Asia/Kolkata'))->format('Y-m-d') }}"
                                        class="block w-full px-3.5 py-2 text-sm bg-white border border-indigo-200 rounded-xl text-slate-900 focus:ring-4 focus:ring-indigo-500/10 focus:border-indigo-600 outline-none transition-all">
                                    <p x-show="dateAtUnitError" x-text="dateAtUnitError"
                                        class="text-xs font-semibold text-rose-600"></p>
                                </div>
                            </div>

                            <!-- Mode Others Field -->
                            <div x-show="modeOfPetition && modeOfPetition.toLowerCase() === 'others'"
                                x-transition:enter="transition ease-out duration-200"
                                class="bg-slate-50 p-3.5 rounded-xl border border-slate-200 space-y-1.5">
                                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">
                                    Specify Mode <span class="text-red-500">*</span>
                                </label>
                                <input type="text" name="mode_others" x-model="modeOthers"
                                    :required="modeOfPetition && modeOfPetition.toLowerCase() === 'others'"
                                    placeholder="Enter custom mode of receipt..."
                                    class="block w-full px-3.5 py-2 text-sm bg-white border border-slate-200 rounded-xl text-slate-900 focus:ring-4 focus:ring-indigo-500/10 focus:border-indigo-600 outline-none transition-all">
                            </div>

                            <!-- Complainant Name & Phone -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div class="space-y-1.5">
                                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">
                                        Complainant Name <span class="text-red-500">*</span>
                                    </label>
                                    <input type="text" name="complainant_name" x-model="complainantName" required
                                        placeholder="Enter full name of complainant..."
                                        class="block w-full px-3.5 py-2.5 text-sm bg-white border border-slate-200 rounded-xl text-slate-900 focus:ring-4 focus:ring-indigo-500/10 focus:border-indigo-600 outline-none transition-all">
                                </div>
                                <div class="space-y-1.5">
                                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">
                                        Complainant Phone Number
                                    </label>
                                    <input type="tel" name="complainant_phone" x-model="complainantPhone" maxlength="10"
                                        inputmode="numeric"
                                        @input="complainantPhone = $event.target.value.replace(/\D/g, '').slice(0, 10); if (complainantPhone && !/^\d{10}$/.test(complainantPhone)) { complainantPhoneError = 'Must be 10 digits.'; $event.target.setCustomValidity(complainantPhoneError); } else { complainantPhoneError = ''; $event.target.setCustomValidity(''); }"
                                        placeholder="Enter 10-digit mobile number..."
                                        class="block w-full px-3.5 py-2.5 text-sm bg-white border border-slate-200 rounded-xl text-slate-900 focus:ring-4 focus:ring-indigo-500/10 focus:border-indigo-600 outline-none transition-all">
                                    <p x-show="complainantPhoneError" x-text="complainantPhoneError"
                                        class="text-xs font-semibold text-rose-600"></p>
                                </div>
                            </div>

                            <!-- Concerned Seat -->
                            <div class="space-y-1.5">
                                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">
                                    Concerned Seat <span class="text-red-500">*</span>
                                </label>
                                <select name="seat_id" x-model="selectedSeatId" required
                                    class="block w-full px-3.5 py-2.5 text-sm font-semibold bg-white border border-slate-200 rounded-xl text-slate-900 focus:ring-4 focus:ring-indigo-500/10 focus:border-indigo-600 outline-none transition-all">
                                    <option value="">-- Select Concerned Seat --</option>
                                    @foreach($seats as $seatItem)
                                        @php
                                            $occupantName = $seatItem->activeAssignment?->user?->name;
                                        @endphp
                                        <option value="{{ $seatItem->seat_id }}">
                                            {{ $seatItem->seat_name }} {{ $occupantName ? "($occupantName)" : '(Vacant)' }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <!-- Modal Footer -->
                        <div
                            class="px-6 py-4 bg-slate-50 border-t border-slate-100 flex flex-col sm:flex-row items-center justify-between gap-3 rounded-b-2xl">

                            <!-- Catchy Print Receipt Toggle Switch (Left) -->
                            <div class="w-full sm:w-auto flex items-center justify-start">
                                <input type="hidden" name="print_receipt" :value="printReceiptOnUpdate ? '1' : '0'">
                                <label
                                    class="group relative inline-flex items-center gap-2.5 px-3.5 py-2 rounded-xl cursor-pointer select-none transition-all duration-300 shadow-sm border"
                                    :class="printReceiptOnUpdate 
                                                        ? 'bg-gradient-to-r from-emerald-600 to-teal-600 border-emerald-500 text-white shadow-md shadow-emerald-600/25 ring-2 ring-emerald-500/30' 
                                                        : 'bg-white border-slate-200 text-slate-700 hover:bg-slate-50 hover:border-slate-300'">

                                    <!-- Animated Switch Track -->
                                    <div class="relative w-8 h-4.5 rounded-full transition-colors duration-300 flex items-center p-0.5"
                                        :class="printReceiptOnUpdate ? 'bg-black/20' : 'bg-slate-200'">
                                        <div class="w-3.5 h-3.5 bg-white rounded-full shadow-md transform transition-transform duration-300 ease-out"
                                            :class="printReceiptOnUpdate ? 'translate-x-3.5' : 'translate-x-0'"></div>
                                    </div>

                                    <!-- Icon & Label -->
                                    <div class="flex items-center gap-1.5 text-xs sm:text-sm font-bold tracking-tight">
                                        <i data-lucide="printer"
                                            class="w-3.5 h-3.5 transition-transform group-hover:scale-110"
                                            :class="printReceiptOnUpdate ? 'text-white' : 'text-slate-500'"></i>
                                        <span>Print Receipt</span>
                                    </div>

                                    <input type="checkbox" x-model="printReceiptOnUpdate"
                                        class="sr-only">
                                </label>
                            </div>

                            <div class="w-full sm:w-auto flex items-center justify-end gap-2.5">
                                <button type="button" @click="open = false"
                                    class="w-full sm:w-auto px-5 py-2.5 text-sm font-bold text-slate-600 bg-white border border-slate-200 rounded-xl hover:bg-slate-100 transition-all cursor-pointer shadow-xs">
                                    Cancel
                                </button>
                                <button type="submit" :disabled="receiptError !== null || receiptChecking"
                                    class="w-full sm:w-auto px-6 py-2.5 text-sm font-bold text-white bg-gradient-to-r from-amber-500 to-amber-600 hover:from-amber-600 hover:to-amber-700 disabled:opacity-50 disabled:cursor-not-allowed rounded-xl shadow-md shadow-amber-500/25 transition-all flex items-center justify-center gap-2 cursor-pointer whitespace-nowrap transform hover:-translate-y-0.5 active:translate-y-0">
                                    <i data-lucide="check" class="w-4 h-4"></i>
                                    <span>Save Changes</span>
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection