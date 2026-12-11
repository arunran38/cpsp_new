@extends(auth()->user()->canAccess('access admin dashboard') && !session('is_impersonating_seat') ? 'layouts.admin' : 'layouts.user')
@section('container_width', 'max-w-full')

@section('content')
    @php
        $authUser = Auth::user();
        $activeSeat = $authUser?->currentSeatUser()?->seat;
        $isTSectionSeat = $activeSeat && $activeSeat->isTSection();
        $isTSectionUser = $isTSectionSeat || $authUser->isTSectionRole();
        $isCpspReadOnlyForTSection = !$petition->isTSection() && $isTSectionUser && !$authUser->canAccessCpspSection() && !$authUser->canAccess('access admin dashboard');
        $canViewWorkflow = $petition->canViewWorkflowDetails($authUser);
        $isInwardUser = $authUser && ($authUser->hasRole(['inward', 'Inward']) || ($activeSeat && ($activeSeat->hasRole(['inward', 'Inward']) || stripos($activeSeat->seat_name, 'Inward') !== false)));
    @endphp
    <div class="space-y-6"
        x-data="{ showLinkModal: false, showReturnModal: false, returnPetitionId: {{ $petition->petition_id }}, returnReceiptNo: '{{ $petition->receipt_no }}' }">
        <!-- Page Header -->
        <div
            class="relative overflow-hidden rounded-2xl bg-gradient-to-r from-[#1e293b] to-[#0f172a] border border-slate-700/60 shadow-xl px-6 py-6 sm:px-8">
            <div class="absolute top-0 left-0 w-full h-1 bg-gradient-to-r from-indigo-500 via-teal-400 to-emerald-400"></div>
            <div class="absolute top-0 right-0 -translate-y-12 translate-x-1/3 pointer-events-none">
                <div class="w-72 h-72 bg-indigo-500/20 rounded-full blur-[60px]"></div>
            </div>
            <div class="absolute bottom-0 left-0 translate-y-1/3 -translate-x-1/3 pointer-events-none">
                <div class="w-72 h-72 bg-teal-500/20 rounded-full blur-[60px]"></div>
            </div>

            <div class="relative z-10 flex flex-col gap-5 xl:flex-row xl:items-center xl:justify-between">
                <div class="flex items-start gap-4 min-w-0">
                    <div
                        class="w-12 h-12 rounded-2xl bg-gradient-to-br from-teal-500/20 to-indigo-500/20 border border-teal-400/30 text-teal-300 shadow-lg flex items-center justify-center shrink-0 mt-0.5">
                        <i data-lucide="scroll-text" class="w-6 h-6"></i>
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2.5">
                            <h1 class="text-xl sm:text-2xl font-black tracking-tight text-white">
                                Petition Details: <span class="text-teal-300 font-mono">{{ $petition->receipt_no }}</span>
                            </h1>
                            @if($isCpspReadOnlyForTSection)
                                <span
                                    class="inline-flex items-center gap-1.5 px-2.5 py-1 bg-amber-500/15 border border-amber-400/30 rounded-lg text-amber-200 text-xs font-semibold">
                                    <i data-lucide="eye" class="w-3.5 h-3.5 text-amber-300"></i>
                                    <span>CPSP Reference (Read-Only)</span>
                                </span>
                            @endif
                        </div>

                        <div class="mt-2.5 flex flex-wrap items-center gap-2 text-xs">
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-white/5 border border-white/10 text-slate-300 font-medium">
                                <i data-lucide="calendar" class="w-3.5 h-3.5 text-slate-400"></i>
                                <span>Submitted: <strong class="text-white font-semibold">{{ \Carbon\Carbon::parse($petition->date_of_petition_received)->format('d M, Y') }}</strong></span>
                            </span>
                            @if(strtolower($petition->mode_of_petition_received) === 'unit' && $petition->date_of_petition_received_at_unit)
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-white/5 border border-white/10 text-slate-300 font-medium">
                                    <i data-lucide="calendar-check" class="w-3.5 h-3.5 text-indigo-300"></i>
                                    <span>Unit Date: <strong class="text-white font-semibold">{{ \Carbon\Carbon::parse($petition->date_of_petition_received_at_unit)->format('d M, Y') }}</strong></span>
                                </span>
                            @endif
                            @if(strtolower($petition->mode_of_petition_received) === 'unit' && $petition->unit)
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-teal-500/10 border border-teal-400/20 text-teal-200 font-medium">
                                    <i data-lucide="building-2" class="w-3.5 h-3.5 text-teal-300"></i>
                                    <span>Unit: <strong class="text-white font-semibold">{{ $petition->unit->unit_name }}</strong></span>
                                </span>
                            @endif
                            @if(strtolower($petition->mode_of_petition_received) === 'unit' && $petition->petition_number_at_unit)
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-white/5 border border-white/10 text-slate-300 font-medium">
                                    <i data-lucide="clipboard-list" class="w-3.5 h-3.5 text-cyan-300"></i>
                                    <span>Unit Petition No: <strong class="text-white font-semibold">{{ $petition->petition_number_at_unit }}</strong></span>
                                </span>
                            @endif
                            @if($petition->concernedDistrict)
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-rose-500/10 border border-rose-400/20 text-rose-200 font-medium">
                                    <i data-lucide="map-pin" class="w-3.5 h-3.5 text-rose-300"></i>
                                    <span>District: <strong class="text-white font-semibold">{{ $petition->concernedDistrict->district_name }}</strong></span>
                                </span>
                            @endif
                            @if($petition->user)
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-white/5 border border-white/10 text-slate-300 font-medium">
                                    <i data-lucide="user" class="w-3.5 h-3.5 text-indigo-300"></i>
                                    <span>Created By: <strong class="text-white font-semibold">{{ $petition->user->name }}</strong></span>
                                </span>
                            @endif
                        </div>

                        @if($petition->file_no)
                            <div class="mt-2.5">
                                <div
                                    class="inline-flex items-center gap-2 px-3 py-1.5 bg-amber-500/15 border border-amber-400/30 rounded-xl">
                                    <i data-lucide="folder-open" class="w-4 h-4 text-amber-300"></i>
                                    <span class="text-xs font-bold text-amber-200">File No: {{ $petition->file_no }}</span>
                                    @if($petition->file_created_date)
                                        <span class="text-xs text-amber-300/90 font-medium ml-1 border-l border-amber-400/30 pl-2">Created on
                                            {{ \Carbon\Carbon::parse($petition->file_created_date)->format('d M, Y') }}</span>
                                    @endif
                                </div>
                            </div>
                        @endif

                        @if($petition->isFromInward())
                            <div class="mt-2.5 flex flex-wrap items-center gap-2">
                                {{-- Updated / Processed by CPSP Seat Badge --}}
                                @if($petition->is_returned_to_inward)
                                    <div
                                        class="inline-flex items-center gap-2 px-3 py-1.5 rounded-xl border text-xs font-semibold bg-rose-500/15 border-rose-400/30 text-rose-200">
                                        <i data-lucide="corner-up-left" class="w-4 h-4 text-rose-300"></i>
                                        <span>Status: Returned to Inward</span>
                                    </div>
                                @elseif($petition->processed_at || $petition->updated_by_user_id)
                                    <div
                                        class="inline-flex items-center gap-2 px-3 py-1.5 rounded-xl border text-xs font-semibold bg-emerald-500/15 border-emerald-400/30 text-emerald-200">
                                        <i data-lucide="check-circle-2" class="w-4 h-4 text-emerald-300"></i>
                                        <span>
                                            Updated by : <strong
                                                class="font-bold text-white">{{ $petition->processedBySeat->seat_name ?? $petition->updatedBySeat->seat_name ?? $petition->seat->seat_name ?? 'CPSP Seat' }}</strong>
                                            ({{ $petition->processedByUser->name ?? $petition->updatedByUser->name ?? 'User' }}) on
                                            {{ ($petition->processed_at ?? $petition->updated_at)->format('d-m-Y h:i A') }}
                                        </span>
                                    </div>
                                @elseif($petition->is_cpsp_processed)
                                    <div
                                        class="inline-flex items-center gap-2 px-3 py-1.5 rounded-xl border text-xs font-semibold bg-emerald-500/15 border-emerald-400/30 text-emerald-200">
                                        <i data-lucide="check-circle-2" class="w-4 h-4 text-emerald-300"></i>
                                        <span>Status: Updated by CPSP</span>
                                    </div>
                                @else
                                    <div
                                        class="inline-flex items-center gap-2 px-3 py-1.5 rounded-xl border text-xs font-semibold bg-amber-500/15 border-amber-400/30 text-amber-200">
                                        <i data-lucide="clock" class="w-4 h-4 text-amber-300"></i>
                                        <span>Status: Transferred to {{ $petition->seat->seat_name ?? 'CPSP Seat' }} (Pending Updation)</span>
                                    </div>
                                @endif

                                {{-- Last Edited Badge (if updated after initial processing by different user/seat) --}}
                                @if($petition->updatedByUser && $petition->processed_by_user_id && ($petition->updated_by_user_id !== $petition->processed_by_user_id || ($petition->updated_by_seat_id && $petition->updated_by_seat_id !== $petition->processed_by_seat_id)))
                                    <div
                                        class="inline-flex items-center gap-2 px-3 py-1.5 rounded-xl border text-xs font-semibold bg-sky-500/15 border-sky-400/30 text-sky-200">
                                        <i data-lucide="file-edit" class="w-4 h-4 text-sky-300"></i>
                                        <span>
                                            Last Edited: <strong
                                                class="font-bold text-white">{{ $petition->updatedBySeat->seat_name ?? 'Seat' }}</strong>
                                            ({{ $petition->updatedByUser->name ?? 'User' }}) on
                                            {{ $petition->updated_at->format('d-m-Y h:i A') }}
                                        </span>
                                    </div>
                                @endif
                            </div>
                        @else
                            @if($petition->processed_at || $petition->updatedByUser)
                                <div class="mt-2.5 flex flex-wrap items-center gap-2">
                                    <div
                                        class="inline-flex items-center gap-2 px-3 py-1.5 rounded-xl border text-xs font-semibold bg-emerald-500/15 border-emerald-400/30 text-emerald-200">
                                        <i data-lucide="check-circle-2" class="w-4 h-4 text-emerald-300"></i>
                                        <span>
                                            Updated by: <strong
                                                class="font-bold text-white">{{ $petition->processedBySeat->seat_name ?? $petition->updatedBySeat->seat_name ?? $petition->seat->seat_name ?? 'Seat' }}</strong>
                                            ({{ $petition->processedByUser->name ?? $petition->updatedByUser->name ?? 'User' }}) on
                                            {{ ($petition->processed_at ?? $petition->updated_at)->format('d-m-Y h:i A') }}
                                        </span>
                                    </div>
                                    @if($petition->updatedByUser && $petition->processed_by_user_id && ($petition->updated_by_user_id !== $petition->processed_by_user_id || ($petition->updated_by_seat_id && $petition->updated_by_seat_id !== $petition->processed_by_seat_id)))
                                        <div
                                            class="inline-flex items-center gap-2 px-3 py-1.5 rounded-xl border text-xs font-semibold bg-sky-500/15 border-sky-400/30 text-sky-200">
                                            <i data-lucide="file-edit" class="w-4 h-4 text-sky-300"></i>
                                            <span>
                                                Last Edited: <strong
                                                    class="font-bold text-white">{{ $petition->updatedBySeat->seat_name ?? 'Seat' }}</strong>
                                                ({{ $petition->updatedByUser->name ?? 'User' }}) on
                                                {{ $petition->updated_at->format('d-m-Y h:i A') }}
                                            </span>
                                        </div>
                                    @endif
                                </div>
                            @endif
                        @endif
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                    @if(Auth::user()->can('update', $petition) && (Auth::user()->canAccess('access admin dashboard') || !in_array($petition->status, ['Closed', 'Sent_to_Govt', 'Sent_to_SPC', 'Internal_Vigilance'])))
                        @if(!$petition->is_cpsp_processed && !$petition->is_returned_to_inward)
                            <a href="{{ route('petitions.edit', $petition->hashid) }}"
                                class="px-4 py-2.5 text-sm font-bold text-slate-950 bg-gradient-to-r from-teal-400 to-emerald-400 hover:from-teal-300 hover:to-emerald-300 rounded-xl transition-all shadow-lg shadow-teal-500/20 flex items-center gap-2 whitespace-nowrap">
                                <i data-lucide="edit-3" class="w-4 h-4"></i> Add Further Details
                            </a>
                        @else
                            <a href="{{ route('petitions.edit', $petition->hashid) }}"
                                class="px-4 py-2.5 text-sm font-semibold text-white bg-white/10 hover:bg-white/20 border border-white/20 rounded-xl transition-all shadow-sm flex items-center gap-2 whitespace-nowrap">
                                <i data-lucide="edit" class="w-4 h-4 text-slate-200"></i> Edit Details
                            </a>
                        @endif
                        @if((Auth::user()->canAccess('link petitions') || Auth::user()->canLinkRelatedPetitions()) && !$petition->linked_petition_id && !in_array($petition->status, ['Closed', 'Sent_to_Govt', 'Sent_to_SPC', 'Internal_Vigilance', 'Duplicate']))
                            <button type="button" @click="showLinkModal = true"
                                class="px-4 py-2.5 text-sm font-semibold text-indigo-200 bg-indigo-500/20 hover:bg-indigo-500/30 border border-indigo-400/30 rounded-xl transition-all shadow-sm flex items-center gap-2 whitespace-nowrap cursor-pointer">
                                <i data-lucide="link" class="w-4 h-4 text-indigo-300"></i> Link Petition
                            </button>
                        @endif
                        @if(!$petition->is_cpsp_processed && !$petition->is_returned_to_inward && $petition->isFromInward())
                            <button type="button"
                                onclick="window.openReturnModal('{{ $petition->hashid }}', '{{ addslashes($petition->receipt_no) }}')"
                                @click="showReturnModal = true; returnPetitionId = '{{ $petition->hashid }}'; returnReceiptNo = '{{ addslashes($petition->receipt_no) }}'; $dispatch('open-return-modal', { id: '{{ $petition->hashid }}', receipt: '{{ addslashes($petition->receipt_no) }}' })"
                                class="px-4 py-2.5 text-sm font-semibold text-rose-200 bg-rose-500/20 hover:bg-rose-500/30 border border-rose-400/30 rounded-xl transition-all shadow-sm flex items-center gap-2 whitespace-nowrap cursor-pointer">
                                <i data-lucide="corner-up-left" class="w-4 h-4 text-rose-300"></i> Return to Inward
                            </button>
                        @endif
                        @if($petition->linked_petition_id && (Auth::user()->canAccess('link petitions') || Auth::user()->canLinkRelatedPetitions()))
                            <form action="{{ route('petitions.unlinkDuplicate', $petition->hashid) }}" method="POST"
                                class="inline unlink-form" data-message="Are you sure you want to unlink this petition?">
                                @csrf
                                <button type="submit"
                                    class="px-4 py-2.5 text-sm font-semibold text-rose-200 bg-rose-500/20 hover:bg-rose-500/30 border border-rose-400/30 rounded-xl transition-all shadow-sm flex items-center gap-2 whitespace-nowrap cursor-pointer">
                                    <i data-lucide="unlink" class="w-4 h-4 text-rose-300"></i> Unlink Petition
                                </button>
                            </form>
                        @endif
                    @endif
                    @if($petition->is_returned_to_inward && $isInwardUser)
                        <a href="{{ route('inward.enter_petition', ['filter' => 'returned', 'hide_form' => 1]) . '#view-inward-petitions' }}"
                            class="px-4 py-2.5 text-sm font-semibold text-rose-200 bg-rose-500/20 hover:bg-rose-500/30 border border-rose-400/30 rounded-xl transition-all shadow-sm flex items-center gap-2 whitespace-nowrap">
                            <i data-lucide="rotate-ccw" class="w-4 h-4 text-rose-300"></i> Re-transfer to CPSP
                        </a>
                    @endif
                    @if(!$petition->is_cpsp_processed && !$petition->is_returned_to_inward && $isInwardUser && !$petition->linked_petition_id && !in_array($petition->status, ['Closed', 'Sent_to_Govt', 'Sent_to_SPC', 'Internal_Vigilance', 'Duplicate']))
                        <a href="{{ route('inward.enter_petition', ['search' => $petition->receipt_no, 'hide_form' => 1]) . '#view-inward-petitions' }}"
                            class="px-4 py-2.5 text-sm font-semibold text-amber-200 bg-amber-500/20 hover:bg-amber-500/30 border border-amber-400/30 rounded-xl transition-all shadow-sm flex items-center gap-2 whitespace-nowrap">
                            <i data-lucide="edit-3" class="w-4 h-4 text-amber-300"></i> Edit in Inward
                        </a>
                    @endif
                    @php
                        $prevUrl = url()->previous();
                        $prevPath = $prevUrl ? parse_url($prevUrl, PHP_URL_PATH) : null;
                        $isSelfOrAction = !$prevUrl
                            || $prevUrl === url()->current()
                            || str_contains((string) $prevPath, '/petitions/' . $petition->hashid);
                        $backToListUrl = $isSelfOrAction ? route('petitions.index', ['tab' => 'all']) : $prevUrl;

                        $hasVisibleOriginal = $petition->originalPetition && (
                            !$petition->originalPetition->isTSection()
                            || Auth::user()->canAccessTSection()
                            || Auth::user()->canAccess('access admin dashboard')
                        );
                        $canViewOriginal = $hasVisibleOriginal && Auth::user()->can('view', $petition->originalPetition);
                    @endphp
                    <a href="{{ $backToListUrl }}"
                        class="px-4 py-2.5 text-sm font-bold text-slate-950 bg-teal-400 hover:bg-teal-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-teal-400/50 shadow-lg shadow-teal-500/20 flex items-center gap-2 transition-all whitespace-nowrap">
                        <i data-lucide="arrow-left" class="w-4 h-4"></i> Back to List
                    </a>
                </div>
            </div>
        </div>

        @if($hasVisibleOriginal && $petition->linked_petition_id)
            @php
                $isCrossSectionBanner = $petition->isCrossSectionLinked();
            @endphp
            <div class="rounded-2xl p-4 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 text-xs border shadow-sm {{ $isCrossSectionBanner ? 'bg-indigo-50 border-indigo-200' : 'bg-amber-50 border-amber-200' }}">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-xl flex items-center justify-center shrink-0 {{ $isCrossSectionBanner ? 'bg-indigo-100 text-indigo-700' : 'bg-amber-100 text-amber-700' }}">
                        <i data-lucide="link-2" class="w-4 h-4"></i>
                    </div>
                    <div>
                        <span class="font-extrabold text-sm {{ $isCrossSectionBanner ? 'text-indigo-950' : 'text-amber-950' }}">
                            {{ $isCrossSectionBanner ? 'Linked Cross-Section Reference' : 'Linked Duplicate Petition' }}
                        </span>
                        <p class="mt-0.5 {{ $isCrossSectionBanner ? 'text-indigo-800' : 'text-amber-800' }}">
                            {{ $isCrossSectionBanner ? 'This petition is cross-linked with Receipt No:' : 'This petition is marked as a duplicate of Original Receipt No:' }}
                            <strong class="font-mono font-bold">{{ $petition->originalPetition->receipt_no }}</strong>
                        </p>
                    </div>
                </div>
                @if($canViewOriginal)
                    <a href="{{ route('petitions.show', $petition->originalPetition->hashid) }}"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl font-bold text-white shadow-sm transition-colors shrink-0 {{ $isCrossSectionBanner ? 'bg-indigo-600 hover:bg-indigo-700' : 'bg-amber-600 hover:bg-amber-700' }}">
                        <span>{{ $isCrossSectionBanner ? 'Open Reference' : 'Open Original' }} ({{ $petition->originalPetition->receipt_no }})</span>
                        <i data-lucide="arrow-up-right" class="w-3.5 h-3.5"></i>
                    </a>
                @elseif($petition->originalPetition->seat)
                    <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl font-bold bg-white/80 text-slate-700 border border-slate-200 shrink-0">
                        Handled by: {{ $petition->originalPetition->seat->seat_name }}
                    </span>
                @endif
            </div>
        @endif

        @if($petition->is_returned_to_inward)
            <div
                class="bg-rose-50 border border-rose-200 rounded-2xl p-4 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 text-xs">
                <div class="flex items-center gap-3">
                    <i data-lucide="alert-circle" class="w-5 h-5 text-rose-600 shrink-0"></i>
                    <div>
                        <span class="font-bold text-rose-900 text-sm">Returned to Inward</span>
                        <p class="text-rose-700 mt-0.5">
                            Returned on {{ $petition->returned_at?->format('d-m-Y h:i A') }} by
                            {{ $petition->returnedByUser?->name ?? 'CPSP User' }}.
                            Reason: <strong class="font-semibold">{{ $petition->return_reason }}</strong>
                        </p>
                    </div>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <span
                        class="px-3 py-1 rounded-full text-xs font-bold bg-rose-100 text-rose-800 border border-rose-200 uppercase tracking-wider">Returned
                        to Inward</span>
                    @if($isInwardUser)
                        <a href="{{ route('inward.enter_petition', ['filter' => 'returned', 'hide_form' => 1]) . '#view-inward-petitions' }}"
                            class="inline-flex items-center gap-1.5 px-3 py-1 bg-rose-600 hover:bg-rose-700 text-white rounded-lg font-bold transition-colors shadow-sm text-xs">
                            <i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i>
                            <span>Re-transfer</span>
                        </a>
                    @endif
                </div>
            </div>
        @endif


        <!-- Data Layout -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden text-sm">
            <div class="p-8 space-y-10">
                <!-- Section 1: Petition Variables -->
                <div>
                    <div class="flex items-center justify-between border-b border-slate-200/80 pb-3 mb-5">
                        <h3 class="text-base font-bold text-slate-900 flex items-center gap-2.5">
                            <span class="w-7 h-7 rounded-lg bg-indigo-50 text-indigo-600 flex items-center justify-center shrink-0">
                                <i data-lucide="info" class="w-4 h-4"></i>
                            </span>
                            <span>General Information</span>
                        </h3>
                    </div>

                    @php
                        $wf = $petition->workflow_status;
                        $isUnitMode = strtolower((string) $petition->mode_of_petition_received) === 'unit';
                        $modeDisplay = $petition->mode_of_petition_received === 'others'
                            ? 'Others (' . $petition->mode_of_petition_received_others . ')'
                            : $petition->mode_of_petition_received;
                    @endphp

                    <!-- Primary Metadata Strip -->
                    <div class="rounded-xl border border-slate-200/90 bg-slate-50/50 grid grid-cols-1 sm:grid-cols-2 {{ $petition->concernedDistrict ? 'lg:grid-cols-4' : 'lg:grid-cols-3' }} divide-y sm:divide-y-0 sm:divide-x divide-slate-200/80">
                        <!-- Status -->
                        <div class="px-5 py-4">
                            <span class="flex items-center gap-1.5 text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-2">
                                <i data-lucide="activity" class="w-3.5 h-3.5 text-emerald-500"></i>
                                <span>Status</span>
                            </span>
                            <span class="inline-flex items-center px-2.5 py-1 rounded-lg text-xs font-bold uppercase tracking-wider {{ $wf['pill_class'] }}">
                                @if($petition->decision && $canViewWorkflow)
                                    Final : {{ \App\Models\Decision::getDecisionLabel($petition->decision->final_decision) }}
                                @else
                                    {{ $wf['label'] }}
                                @endif
                            </span>
                        </div>

                        <!-- Nature of Petition -->
                        <div class="px-5 py-4">
                            <span class="flex items-center gap-1.5 text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-2">
                                <i data-lucide="tag" class="w-3.5 h-3.5 text-indigo-500"></i>
                                <span>Nature of Petition</span>
                            </span>
                            <span class="block text-sm font-bold text-slate-900 leading-snug break-words">
                                {{ $petition->nature_of_petition }}
                            </span>
                        </div>

                        <!-- Concerned District -->
                        @if($petition->concernedDistrict)
                            <div class="px-5 py-4">
                                <span class="flex items-center gap-1.5 text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-2">
                                    <i data-lucide="map-pin" class="w-3.5 h-3.5 text-rose-500"></i>
                                    <span>Concerned District</span>
                                </span>
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="text-sm font-bold text-slate-900 leading-snug">{{ $petition->concernedDistrict->district_name }}</span>
                                    @if($petition->concernedDistrict->district_code)
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[11px] font-bold bg-rose-50 text-rose-600 border border-rose-200/70">
                                            ({{ $petition->concernedDistrict->district_code }})
                                        </span>
                                    @endif
                                </div>
                            </div>
                        @endif

                        <!-- Mode Received -->
                        <div class="px-5 py-4">
                            <span class="flex items-center gap-1.5 text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-2">
                                <i data-lucide="inbox" class="w-3.5 h-3.5 text-sky-500"></i>
                                <span>Mode Received</span>
                            </span>
                            <span class="block text-sm font-bold text-slate-900 leading-snug break-words">
                                {{ $modeDisplay }}
                            </span>
                        </div>
                    </div>

                    @if($isUnitMode)
                        <!-- Unit Referral Strip -->
                        <div class="mt-3.5 rounded-xl border border-teal-200/80 bg-teal-50/35 grid grid-cols-1 md:grid-cols-3 divide-y md:divide-y-0 md:divide-x divide-teal-200/70">
                            <!-- Concerned Unit Name -->
                            <div class="px-5 py-4">
                                <span class="flex items-center gap-1.5 text-[11px] font-bold text-teal-700/90 uppercase tracking-wider mb-1.5">
                                    <i data-lucide="building-2" class="w-3.5 h-3.5 text-teal-600"></i>
                                    <span>Concerned Unit Name</span>
                                </span>
                                <span class="block text-sm font-bold text-slate-900 leading-snug break-words">
                                    {{ $petition->unit ? $petition->unit->unit_name . ($petition->unit->unit_code ? ' (' . $petition->unit->unit_code . ')' : '') : 'N/A' }}
                                </span>
                            </div>

                            <!-- Petition Number at Unit -->
                            <div class="px-5 py-4">
                                <span class="flex items-center gap-1.5 text-[11px] font-bold text-teal-700/90 uppercase tracking-wider mb-1.5">
                                    <i data-lucide="clipboard-list" class="w-3.5 h-3.5 text-teal-600"></i>
                                    <span>Petition Number at Unit</span>
                                </span>
                                @if($petition->petition_number_at_unit)
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-xs font-bold bg-white text-slate-900 border border-teal-200/80 shadow-sm">
                                        {{ $petition->petition_number_at_unit }}
                                    </span>
                                @else
                                    <span class="text-sm font-semibold text-slate-400 italic">N/A</span>
                                @endif
                            </div>

                            <!-- Date of Petition Received at Unit -->
                            <div class="px-5 py-4">
                                <span class="flex items-center gap-1.5 text-[11px] font-bold text-teal-700/90 uppercase tracking-wider mb-1.5">
                                    <i data-lucide="calendar" class="w-3.5 h-3.5 text-teal-600"></i>
                                    <span>Date of Petition Received at Unit</span>
                                </span>
                                <span class="block text-sm font-bold {{ $petition->date_of_petition_received_at_unit ? 'text-slate-900' : 'text-slate-400 italic' }}">
                                    {{ $petition->date_of_petition_received_at_unit ? \Carbon\Carbon::parse($petition->date_of_petition_received_at_unit)->format('d M, Y') : 'N/A' }}
                                </span>
                            </div>
                        </div>
                    @endif

                    <!-- Detailed Description -->
                    <div class="mt-4 rounded-xl border border-slate-200/90 border-l-4 border-l-indigo-500 bg-white p-5">
                        <span class="flex items-center gap-2 text-xs font-bold text-slate-600 uppercase tracking-wider mb-2">
                            <i data-lucide="file-text" class="w-3.5 h-3.5 text-indigo-500"></i>
                            <span>Detailed Description</span>
                        </span>
                        <p class="text-base sm:text-[16.5px] font-normal text-slate-800 leading-relaxed sm:leading-loose whitespace-pre-line tracking-normal"
                            style="text-align: justify;">
                            @php
                                $showDesc = trim(str_ireplace(['Inward petition entry', 'Inward petition'], '', $petition->description ?? ''));
                            @endphp
                            {{ $showDesc ?: 'No description provided.' }}
                        </p>
                    </div>
                </div>

                <!-- Section 2: Associated Parties -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
                    <!-- Complainants -->
                    <div>
                        <h3
                            class="text-base font-bold text-gray-900 border-b-2 border-slate-200 pb-2 mb-4 flex items-center gap-2 w-max">
                            <i data-lucide="users" class="w-5 h-5 text-blue-600"></i> Complainants
                        </h3>
                        <div class="space-y-4">
                            @php
                                $displayAddresses = $petition->displayAddresses();
                                // Fix 2: Group by lowercase-trimmed person_name so that
                                // "Abhijith" and "ABHIJITH" are treated as the same person card.
                                $complainants = $displayAddresses->where('person_type', 'Complainant')->groupBy(function ($addr) {
                                    if (in_array(mb_strtolower(trim($addr->person_name)), ['unknown', 'anonymous / unknown', 'unknown suspect'])) {
                                        return $addr->person_name . '_' . ($addr->phone ?? '') . '_' . ($addr->email ?? '');
                                    }
                                    return mb_strtolower(trim($addr->person_name));
                                });
                            @endphp

                            @forelse($complainants as $groupKey => $addresses)
                                @php 
                                                                                                                                                                                                                                                                                                                                                                    $first = $addresses->first();
                                    $rawName = $first->person_name;
                                    $displayName = in_array($rawName, ['Unknown', 'Anonymous / Unknown']) ? 'Anonymous / Unknown' : $rawName;
                                @endphp
                                <div class="bg-white border border-slate-200 rounded-lg p-5">
                                    <h4 class="font-bold text-gray-900 mb-4">{{ $displayName }}</h4>
                                    <div class="grid grid-cols-2 gap-2 mb-4">
                                        <div class="text-xs"><span class="text-gray-600 block mb-0.5">Phone:</span> <span
                                                class="font-semibold text-gray-900">{{ $first->phone ?? 'N/A' }}</span></div>
                                        <div class="text-xs"><span class="text-gray-600 block mb-0.5">Email:</span> <span
                                                class="font-semibold text-gray-900">{{ $first->email ?? 'N/A' }}</span></div>
                                    </div>

                                    <div class="space-y-3 pt-3 border-t border-slate-100">
                                        <h5 class="text-[10px] uppercase font-bold text-gray-500 tracking-wider">Addresses</h5>
                                        @foreach($addresses as $addr)
                                            <div
                                                class="flex items-center gap-3 bg-slate-50 p-2.5 rounded-lg border border-slate-100">
                                                <span
                                                    class="inline-flex items-center justify-center bg-blue-100 text-blue-800 text-[10px] font-bold uppercase px-2 py-0.5 rounded tracking-wider w-20 text-center shrink-0 leading-normal">{{ $addr->address_type }}</span>
                                                <span class="text-xs font-medium text-gray-800 leading-normal">
                                                    {{ $addr->formatted_address }}
                                                </span>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @empty
                                <p class="text-gray-600 italic text-sm p-4 bg-slate-50 rounded-lg">No Complainants recorded.
                                </p>
                            @endforelse
                        </div>
                    </div>

                    <!-- Accused -->
                    <div>
                        <h3
                            class="text-base font-bold text-gray-900 border-b-2 border-slate-200 pb-2 mb-4 flex items-center gap-2 w-max">
                            <i data-lucide="user-x" class="w-5 h-5 text-rose-600"></i> Suspects (Accused)
                        </h3>
                        <div class="space-y-4">
                            @php
                                $accused = $displayAddresses->where('person_type', 'Accused')->groupBy(function ($addr) {
                                    if (in_array(mb_strtolower(trim($addr->person_name)), ['unknown', 'unknown suspect', 'anonymous / unknown'])) {
                                        return $addr->person_name . '_' . ($addr->department_id ?? '') . '_' . ($addr->designation_id ?? '') . '_' . ($addr->phone ?? '') . '_' . ($addr->pen_number ?? '') . '_' . ($addr->entity_type ?? '');
                                    }
                                    return mb_strtolower(trim($addr->person_name));
                                });
                            @endphp

                            @forelse($accused as $groupKey => $addresses)
                                @php 
                                                                                                                                                                                                                                                                                                                                                                    $first = $addresses->first();
                                    $rawName = $first->person_name;
                                    $displayName = in_array($rawName, ['Unknown', 'Unknown Suspect', 'Anonymous / Unknown']) ? 'Unknown Suspect' : $rawName;
                                @endphp
                                <div class="bg-white border border-slate-200 rounded-lg p-5">
                                    @if(isset($first->entity_type) && $first->entity_type === 'Firm')
                                        <div class="mb-4">
                                            <span
                                                class="inline-block px-2 py-0.5 bg-slate-100 text-slate-600 text-[10px] font-bold tracking-widest uppercase rounded mb-1">Firm
                                                / Project</span>
                                            <h4 class="font-bold text-gray-900">{{ $displayName }}</h4>
                                        </div>
                                        <div class="grid grid-cols-1 md:grid-cols-2 gap-2 mb-4">
                                            @if($first->designation)
                                                <div class="text-xs"><span class="text-gray-600 block mb-0.5">Designation:</span> <span
                                                        class="font-semibold text-gray-900">{{ $first->designation->designation_name }}</span>
                                                </div>
                                            @endif
                                            @if($first->department)
                                                <div class="text-xs"><span class="text-gray-600 block mb-0.5">Department:</span> <span
                                                        class="font-semibold text-gray-900">{{ $first->department->department_name }}</span>
                                                </div>
                                            @endif
                                            <div class="text-xs"><span class="text-gray-600 block mb-0.5">Phone:</span> <span
                                                    class="font-semibold text-gray-900">{{ $first->phone ?? 'N/A' }}</span></div>
                                        </div>
                                    @else
                                        <div class="mb-4">
                                            <span
                                                class="inline-block px-2 py-0.5 bg-slate-100 text-slate-600 text-[10px] font-bold tracking-widest uppercase rounded mb-1">Person</span>
                                            <h4 class="font-bold text-gray-900">{{ $displayName }}</h4>
                                        </div>
                                        <div class="grid grid-cols-1 md:grid-cols-2 gap-2 mb-4">
                                            @if($first->designation)
                                                <div class="text-xs"><span class="text-gray-600 block mb-0.5">Designation:</span> <span
                                                        class="font-semibold text-gray-900">{{ $first->designation->designation_name }}</span>
                                                </div>
                                            @endif
                                            @if($first->department)
                                                <div class="text-xs"><span class="text-gray-600 block mb-0.5">Department:</span> <span
                                                        class="font-semibold text-gray-900">{{ $first->department->department_name }}</span>
                                                </div>
                                            @endif
                                            <div class="text-xs"><span class="text-gray-600 block mb-0.5">Phone:</span> <span
                                                    class="font-semibold text-gray-900">{{ $first->phone ?? 'N/A' }}</span></div>
                                            @if(!empty($first->pen_number))
                                                <div class="text-xs"><span class="text-gray-600 block mb-0.5">PEN Number:</span> <span
                                                        class="font-semibold text-gray-900">{{ $first->pen_number }}</span></div>
                                            @endif
                                        </div>
                                    @endif

                                    <div class="space-y-3 pt-3 border-t border-slate-100">
                                        <h5 class="text-[10px] uppercase font-bold text-gray-500 tracking-wider">Addresses</h5>
                                        @foreach($addresses as $addr)
                                            <div
                                                class="flex items-center gap-3 bg-slate-50 p-2.5 rounded-lg border border-slate-100">
                                                <span
                                                    class="inline-flex items-center justify-center bg-rose-100 text-rose-800 text-[10px] font-bold uppercase px-2 py-0.5 rounded tracking-wider w-20 text-center shrink-0 leading-normal">{{ $addr->address_type }}</span>
                                                <span class="text-xs font-medium text-gray-800 leading-normal">
                                                    {{ $addr->formatted_address }}
                                                </span>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @empty
                                <p class="text-gray-600 italic text-sm p-4 bg-slate-50 rounded-lg">No Suspects recorded.</p>
                            @endforelse
                        </div>
                    </div>
                </div>

                <!-- Section 3: Proposed Action & Documents -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
                    <div>
                        <h3
                            class="text-base font-bold text-gray-900 border-b-2 border-slate-200 pb-2 mb-4 flex items-center gap-2 w-max">
                            <i data-lucide="clipboard-check" class="w-5 h-5 text-emerald-600"></i> Proposed Action
                        </h3>
                        <div class="bg-emerald-50/50 p-5 rounded-xl border border-emerald-100 shadow-sm">
                            @if($petition->proposed_action)
                                <p class="font-medium text-gray-800 leading-relaxed">{{ $petition->proposed_action }}</p>
                            @else
                                <p class="italic text-gray-500">No proposed action recorded.</p>
                            @endif
                        </div>
                    </div>

                    <div>
                        <h3
                            class="text-base font-bold text-gray-900 border-b-2 border-slate-200 pb-2 mb-4 flex items-center gap-2 w-max">
                            <i data-lucide="paperclip" class="w-5 h-5 text-indigo-600"></i> Attached Evidence
                        </h3>
                        <div class="space-y-3">
                            @forelse($petition->uploads as $upload)
                                <a href="{{ route('petitions.download', $upload->hashid) }}" target="_blank"
                                    class="flex items-center gap-3 p-3 bg-white border border-slate-200 hover:border-indigo-300 hover:bg-indigo-50 transition-colors rounded-xl shadow-sm text-sm group">
                                    <div
                                        class="bg-slate-100 text-gray-600 p-2 rounded-lg group-hover:bg-indigo-100 group-hover:text-indigo-600 transition-colors shrink-0">
                                        <i data-lucide="file" class="w-4 h-4"></i>
                                    </div>
                                    <div class="flex-1 min-w-0">
                                        <p class="font-bold text-gray-900 truncate">{{ $upload->original_filename }}</p>
                                        <p class="text-[10px] uppercase font-bold text-gray-500 mt-0.5 tracking-wider">
                                            {{ $upload->category }}
                                        </p>
                                    </div>
                                    <i data-lucide="download"
                                        class="w-4 h-4 text-gray-500 group-hover:text-indigo-500 mx-2"></i>
                                </a>
                            @empty
                                <div class="p-6 bg-slate-50 rounded-xl text-center border border-slate-200 border-dashed">
                                    <i data-lucide="file-x-2" class="w-8 h-8 text-gray-400 mx-auto mb-2"></i>
                                    <span class="text-gray-600 text-sm font-medium">No files uploaded.</span>
                                </div>
                            @endforelse
                        </div>
                    </div>
                </div>

                @if($canViewWorkflow)
                    <!-- Section 4: Petition Workflow Actions -->
                    <div class="mt-8 border-t border-slate-200 pt-8">
                        <h3 class="text-base font-bold text-gray-900 pb-2 mb-4 flex items-center gap-2 w-max">
                            <i data-lucide="git-merge" class="w-5 h-5 text-indigo-600"></i> Petition Workflow Actions
                        </h3>

                        @if($petition->status === 'Received' && Auth::user()->canAccess('update petitions'))
                            <!-- Director Forwarding Form -->
                            <div class="bg-indigo-50 border border-indigo-100 rounded-xl p-6 mb-6">
                                <h4 class="font-bold text-indigo-900 mb-4">Initial Decision / Forwarding</h4>
                                <form action="{{ route('forwardings.store') }}" method="POST" enctype="multipart/form-data"
                                    class="space-y-4"
                                    onsubmit="if(document.getElementById('fwd_action_select').value === 'Sent_to_Govt' && !document.getElementById('fwd_govt_rec_type').value) { document.getElementById('fwd-govt-rec-error').style.display = 'block'; return false; }">
                                    @csrf
                                    <input type="hidden" name="petition_id" value="{{ $petition->petition_id }}">

                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-1">File Number <span
                                                    class="text-red-500">*</span></label>
                                            <input type="text" name="file_no" required
                                                class="w-full rounded-lg border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm text-gray-900"
                                                placeholder="Enter File Number">
                                        </div>
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-1">File Date</label>
                                            <input type="date" name="file_created_date" id="fwd_file_created_date"
                                                max="{{ date('Y-m-d') }}" placeholder="DD-MM-YYYY"
                                                class="w-full rounded-lg border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm text-slate-800 font-semibold"
                                                style="color: #1e40af !important;">
                                        </div>
                                    </div>

                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Action</label>
                                        <div class="relative flex items-center">
                                            <select name="action" id="fwd_action_select"
                                                class="w-full rounded-lg border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 appearance-none pr-10 py-2 text-sm text-gray-900"
                                                style="background-image: none !important;" required onchange="
                                                                                                                        document.getElementById('unit-select-div').style.display = this.value === 'Forward_To_Unit' ? 'block' : 'none';
                                                                                                                        document.getElementById('final-doc-div-fwd').style.display = (this.value === 'Close' || this.value === 'Sent_to_Govt' || this.value === 'Sent_to_SPC' || this.value === 'Internal_Vigilance') ? 'block' : 'none';
                                                                                                                        document.getElementById('govt-rec-div-fwd').style.display = this.value === 'Sent_to_Govt' ? 'block' : 'none';
                                                                                                                        if (this.value !== 'Sent_to_Govt') {
                                                                                                                            document.getElementById('fwd_govt_rec_type').value = '';
                                                                                                                            document.getElementById('fwd-govt-rec-error').style.display = 'none';
                                                                                                                        }
                                                                                                                    ">
                                                <option value="">Select Action...</option>
                                                <option value="Forward_To_Unit">Forward to Unit</option>
                                                <option value="Sent_to_Govt">Send to Govt (Decision)</option>
                                                <option value="Sent_to_SPC">Send to SPC (Decision)</option>
                                                <option value="Internal_Vigilance">Send to Internal Vigilance (Decision)</option>
                                                <option value="Close">Close Petition (Decision)</option>
                                            </select>
                                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24"
                                                fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"
                                                stroke-linejoin="round"
                                                class="w-4 h-4 text-gray-500 absolute right-3 pointer-events-none">
                                                <path d="m6 9 6 6 6-6" />
                                            </svg>
                                        </div>
                                    </div>

                                    <div id="govt-rec-div-fwd" style="display: none;">
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Recommendation Type <span
                                                class="text-red-500">*</span></label>
                                        <div class="relative flex items-center">
                                            <select name="govt_recommendation_type" id="fwd_govt_rec_type"
                                                onchange="if(this.value) document.getElementById('fwd-govt-rec-error').style.display = 'none';"
                                                class="w-full rounded-lg border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 appearance-none pr-10 py-2 text-sm text-gray-900"
                                                style="background-image: none !important;">
                                                <option value="">Select Recommendation Type...</option>
                                                <option value="17 A Sanction">17 A Sanction</option>
                                                <option value="Report with Recommendations">Report with Recommendations</option>
                                                <option value="No Recommendations">No Recommendations</option>
                                            </select>
                                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24"
                                                fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"
                                                stroke-linejoin="round"
                                                class="w-4 h-4 text-gray-500 absolute right-3 pointer-events-none">
                                                <path d="m6 9 6 6 6-6" />
                                            </svg>
                                        </div>
                                        <p id="fwd-govt-rec-error" class="text-xs font-semibold text-rose-600 mt-1"
                                            style="display: none;">Recommendation Type is required.</p>
                                    </div>

                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Action Date <span
                                                class="required-mark text-red-600 font-bold ml-1"
                                                style="color: #dc2626 !important;">*</span></label>
                                        <input type="date" name="forwarded_date" id="fwd_action_date" max="{{ date('Y-m-d') }}"
                                            placeholder="DD-MM-YYYY"
                                            class="w-full rounded-lg border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm py-[9px] text-slate-800 font-semibold"
                                            style="color: #1e40af !important;" required>
                                    </div>

                                    <div id="unit-select-div" style="display: none;">
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Select Unit</label>
                                        <div class="relative flex items-center">
                                            <select name="to_unit_id"
                                                class="w-full rounded-lg border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 appearance-none pr-10 py-2 text-sm text-gray-900"
                                                style="background-image: none !important;">
                                                <option value="">Select Unit...</option>
                                                @foreach(\App\Models\Unit::all() as $unit)
                                                    <option value="{{ $unit->unit_id }}">{{ $unit->unit_name }}</option>
                                                @endforeach
                                            </select>
                                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24"
                                                fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"
                                                stroke-linejoin="round"
                                                class="w-4 h-4 text-gray-500 absolute right-3 pointer-events-none">
                                                <path d="m6 9 6 6 6-6" />
                                            </svg>
                                        </div>
                                    </div>

                                    <div id="final-doc-div-fwd" style="display: none;">
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Upload Final Order
                                            Document</label>
                                        <input type="file" name="final_order_file" accept=".pdf,.jpg,.jpeg,.png"
                                            class="w-full text-sm text-gray-600 file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-sm file:font-semibold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100">
                                    </div>

                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Remarks</label>
                                        <textarea name="director_remarks" rows="3"
                                            class="w-full rounded-lg border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm text-gray-900"
                                            placeholder="Enter instructions or remarks..."></textarea>
                                    </div>
                                    <button type="submit"
                                        class="px-4 py-2 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 font-semibold shadow-sm">Submit
                                        Decision</button>
                                </form>
                            </div>
                        @endif

                        <!-- Show Previous Workflow Details in a Grid -->
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mt-8 items-start">
                            <!-- Show Previous Forwarding Details if exists -->
                            @if($petition->latestForwarding)
                                <div class="bg-slate-50 border border-slate-200 rounded-xl p-6">
                                    <h4 class="font-bold text-gray-800 mb-4 border-b border-slate-200 pb-2">Forwarding History</h4>
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
                                        <div>
                                            <span class="text-gray-600 font-semibold">Forwarded To:</span>
                                            <span
                                                class="text-gray-900 block mt-1">{{ $petition->latestForwarding->toUnit->unit_name ?? 'N/A' }}</span>
                                        </div>
                                        <div>
                                            <span class="text-gray-600 font-semibold">Date:</span>
                                            <span
                                                class="text-gray-900 block mt-1">{{ \Carbon\Carbon::parse($petition->latestForwarding->forwarded_date)->format('d M, Y') }}</span>
                                        </div>
                                        @if($petition->latestForwarding->processedBy)
                                            <div>
                                                <span class="text-gray-600 font-semibold">Forwarded By:</span>
                                                <span
                                                    class="text-indigo-700 font-bold uppercase text-[11px] block mt-1">{{ $petition->latestForwarding->processedBy->name }}</span>
                                            </div>
                                        @endif
                                        <div class="md:col-span-2">
                                            <span class="text-gray-600 font-semibold">Remarks:</span>
                                            <span
                                                class="text-gray-800 block mt-1">{{ $petition->latestForwarding->director_remarks }}</span>
                                        </div>
                                        @if(!$petition->latestForwarding->vr_ref_no && (auth()->user()->canAccess('access admin dashboard') || !$petition->decision))
                                            <div class="md:col-span-2 pt-2">
                                                <form
                                                    action="{{ route('forwardings.pullback', $petition->latestForwarding->petition_forwarding_id) }}"
                                                    method="POST" class="inline pullback-form"
                                                    data-message="Are you sure you want to pull back this forwarding?">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit"
                                                        class="px-3 py-1.5 text-xs font-bold text-rose-600 bg-rose-50 border border-rose-100 rounded-lg hover:bg-rose-100 transition-all flex items-center gap-1.5 shadow-sm">
                                                        <i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i> Pull Back Forwarding
                                                    </button>
                                                </form>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            @endif

                            <!-- Verification Report Details (Added) -->
                            @if($petition->latestForwarding && $petition->latestForwarding->vr_ref_no)
                                <div class="bg-amber-50 border border-amber-200 rounded-xl p-6">
                                    <h4
                                        class="font-bold text-amber-900 mb-4 border-b border-amber-200 pb-2 flex items-center gap-2">
                                        <i data-lucide="file-check" class="w-5 h-5 text-amber-600"></i> Verification Report Details
                                    </h4>
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
                                        <div>
                                            <span class="text-gray-600 font-semibold">VR Reference No:</span>
                                            <span
                                                class="text-gray-900 block mt-1">{{ $petition->latestForwarding->vr_ref_no }}</span>
                                        </div>
                                        <div>
                                            <span class="text-gray-600 font-semibold">VR Date:</span>
                                            <span
                                                class="text-gray-900 block mt-1">{{ \Carbon\Carbon::parse($petition->latestForwarding->vr_date)->format('d M, Y') }}</span>
                                        </div>
                                        @if($petition->latestForwarding->vr_received_at_cpsp_date)
                                            <div>
                                                <span class="text-gray-600 font-semibold">Received at CPSP:</span>
                                                <span
                                                    class="font-bold text-blue-700 block mt-1">{{ \Carbon\Carbon::parse($petition->latestForwarding->vr_received_at_cpsp_date)->format('d M, Y') }}</span>
                                            </div>
                                        @endif
                                        @if($petition->latestForwarding->processedBy)
                                            <div>
                                                <span class="text-gray-600 font-semibold">VR Updated By:</span>
                                                <span
                                                    class="text-amber-700 font-bold uppercase text-[11px] block mt-1">{{ $petition->latestForwarding->processedBy->name }}</span>
                                            </div>
                                        @endif
                                        <div class="md:col-span-2">
                                            <span class="text-gray-600 font-semibold">VR Recommendation:</span>
                                            <span
                                                class="text-gray-800 block mt-1">{{ \App\Models\Decision::getDecisionLabel($petition->latestForwarding->vr_remarks) ?? $petition->latestForwarding->vr_remarks }}</span>
                                        </div>

                                        @php
                                            $vrFile = $petition->uploads->where('category', 'Verification Report')->last();
                                        @endphp
                                        @if($vrFile)
                                            <div class="md:col-span-2 pt-2">
                                                <span class="text-gray-600 font-semibold block mb-2">Attached VR Document:</span>
                                                <a href="{{ route('petitions.download', $vrFile->hashid) }}" target="_blank"
                                                    class="inline-flex items-center gap-2 px-3 py-2 bg-white border border-amber-200 rounded-lg text-amber-800 hover:bg-amber-100 transition-colors shadow-sm">
                                                    <i data-lucide="file-text" class="w-4 h-4"></i>
                                                    <span class="font-medium italic text-xs">{{ $vrFile->original_filename }}</span>
                                                </a>
                                            </div>
                                        @endif

                                        @if(!$petition->decision || auth()->user()->canAccess('access admin dashboard'))
                                            <div class="md:col-span-2 pt-4 border-t border-amber-200/50">
                                                <form
                                                    action="{{ route('forwardings.pullbackVr', $petition->latestForwarding->petition_forwarding_id) }}"
                                                    method="POST" class="inline pullback-form"
                                                    data-message="Are you sure you want to pull back this VR Report?">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button type="submit"
                                                        class="px-3 py-1.5 text-xs font-bold text-rose-600 bg-white border border-rose-100 rounded-lg hover:bg-rose-50 transition-all flex items-center gap-1.5 shadow-sm">
                                                        <i data-lucide="undo-2" class="w-3.5 h-3.5"></i> Pull Back VR Report
                                                    </button>
                                                </form>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            @endif

                            <!-- Unit VR Submission (Only if Forwarded) -->
                            @if($petition->status === 'Forwarded' && Auth::user()->canAccess('update petitions'))
                                <div class="bg-amber-50 border border-amber-100 rounded-xl p-6 mb-6">
                                    <h4 class="font-bold text-amber-900 mb-4">Submit Verification Report (Unit Action)</h4>
                                    <form
                                        action="{{ route('forwardings.updateVr', $petition->latestForwarding->petition_forwarding_id) }}"
                                        method="POST" enctype="multipart/form-data" class="space-y-4">
                                        @csrf
                                        @method('PUT')
                                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                            <div>
                                                <label class="block text-sm font-medium text-gray-700 mb-1">VR Reference No</label>
                                                <input type="text" name="vr_ref_no"
                                                    class="w-full rounded-lg border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm text-gray-900"
                                                    required>
                                            </div>
                                            <div>
                                                <label class="block text-sm font-medium text-gray-700 mb-1">VR Date</label>
                                                <input type="date" placeholder="DD-MM-YYYY" name="vr_date"
                                                    class="w-full rounded-lg border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm text-slate-800 font-semibold"
                                                    style="color: #1e40af !important;" required
                                                    max="{{ now()->timezone(config('app.timezone', 'Asia/Kolkata'))->format('Y-m-d') }}">
                                            </div>
                                        </div>
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-1">VR Recommendation</label>
                                            <div class="relative flex items-center">
                                                <select name="vr_remarks"
                                                    class="w-full rounded-lg border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 appearance-none pr-10 py-2 text-sm text-gray-900"
                                                    style="background-image: none !important;" required>
                                                    <option value="">Select Recommendation...</option>
                                                    <option value="VC">Vigilance Case (VC)</option>
                                                    <option value="VE">Vigilance Enquiry (VE)</option>
                                                    <option value="PE">Preliminary Enquiry (PE)</option>
                                                    <option value="SC">Surprise Check (SC)</option>
                                                    <option value="CV">Confidential Verification (CV)</option>
                                                    <option value="IV">Internal Vigilance (IV)</option>
                                                    <option value="ICell">Intelligence Cell (I Cell)</option>
                                                    <option value="Closed">Closed</option>
                                                    <option value="Sent to Govt">Sent to Govt</option>
                                                    <option value="Sent to SPC">Sent to SPC</option>
                                                </select>
                                                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24"
                                                    fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"
                                                    stroke-linejoin="round"
                                                    class="w-4 h-4 text-gray-500 absolute right-3 pointer-events-none">
                                                    <path d="m6 9 6 6 6-6" />
                                                </svg>
                                            </div>
                                        </div>
                                        <div class="space-y-5">
                                            <div>
                                                <label class="block text-sm font-medium text-gray-700 mb-1">Upload verification
                                                    report</label>
                                                <input type="file" name="vr_file" accept=".pdf,.jpg,.jpeg,.png"
                                                    class="w-full text-sm text-gray-600 file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-sm file:font-semibold file:bg-amber-50 file:text-amber-700 hover:file:bg-amber-100 transition-all">
                                            </div>
                                            <div>
                                                <label
                                                    class="block text-sm font-medium text-gray-700 mb-1 mt-2 text-blue-700 font-bold tracking-wider text-[11px]">VR
                                                    received in CPSP</label>
                                                <input type="date" placeholder="DD-MM-YYYY" name="vr_received_at_cpsp_date"
                                                    class="w-full rounded-lg border-blue-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 text-sm text-slate-800 font-semibold bg-blue-50/20"
                                                    style="color: #1e40af !important;"
                                                    max="{{ now()->timezone(config('app.timezone', 'Asia/Kolkata'))->format('Y-m-d') }}">
                                            </div>
                                        </div>
                                        <button type="submit"
                                            class="px-4 py-2 bg-amber-600 text-white rounded-lg hover:bg-amber-700 font-semibold shadow-sm">Submit
                                            VR</button>
                                    </form>
                                </div>
                            @endif

                            <!-- CPSP Receive VR -->
                            @if($petition->status === 'VR_Received' && $petition->latestForwarding && !$petition->latestForwarding->vr_received_at_cpsp_date && Auth::user()->canAccess('update petitions'))
                                <div class="bg-blue-50 border border-blue-100 rounded-xl p-6 mb-6">
                                    <h4 class="font-bold text-blue-900 mb-4">Acknowledge VR Receipt (CPSP Action)</h4>
                                    <div class="mb-4 text-sm grid grid-cols-1 md:grid-cols-2 gap-4">
                                        <div>
                                            <span class="text-gray-600 font-semibold">VR Ref:</span>
                                            <span
                                                class="text-gray-900 block mt-1">{{ $petition->latestForwarding->vr_ref_no }}</span>
                                        </div>
                                        <div>
                                            <span class="text-gray-600 font-semibold">VR Date:</span>
                                            <span class="text-gray-900 block mt-1">{{ $petition->latestForwarding->vr_date }}</span>
                                        </div>
                                    </div>
                                    <form
                                        action="{{ $petition->latestForwarding ? route('forwardings.receiveVr', $petition->latestForwarding->petition_forwarding_id) : '#' }}"
                                        method="POST" class="space-y-4">
                                        @csrf
                                        @method('PATCH')
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-1">Verification report received
                                                in
                                                CPSP date</label>
                                            <input type="date" placeholder="DD-MM-YYYY" name="vr_received_at_cpsp_date"
                                                class="w-full rounded-lg border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 text-sm text-slate-800 font-semibold"
                                                style="color: #1e40af !important;" value="{{ old('vr_received_at_cpsp_date') }}"
                                                required
                                                max="{{ now()->timezone(config('app.timezone', 'Asia/Kolkata'))->format('Y-m-d') }}">
                                        </div>
                                        <button type="submit"
                                            class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-semibold shadow-sm w-full sm:w-auto">Acknowledge
                                            & Mark as Received</button>
                                    </form>
                                </div>
                            @endif

                            <!-- Final Decision -->
                            @if($petition->status === 'VR_Received' && $petition->latestForwarding && $petition->latestForwarding->vr_received_at_cpsp_date && Auth::user()->canAccess('update petitions'))
                                <div class="bg-rose-50 border border-rose-100 rounded-xl p-6 mb-6">
                                    <h4 class="font-bold text-rose-900 mb-4">Final Decision</h4>
                                    <form action="{{ route('decisions.store') }}" method="POST" enctype="multipart/form-data"
                                        class="space-y-4"
                                        onsubmit="if(document.getElementById('final_decision_select').value === 'Sent to Govt' && !document.getElementById('final_govt_rec_type').value) { document.getElementById('final-govt-rec-error').style.display = 'block'; return false; }">
                                        @csrf
                                        <input type="hidden" name="petition_id" value="{{ $petition->petition_id }}">

                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-1">Final Decision <span
                                                    class="required-mark text-red-600 font-bold ml-1"
                                                    style="color: #dc2626 !important;">*</span></label>
                                            <div class="relative flex items-center">
                                                <select name="final_decision" id="final_decision_select"
                                                    class="w-full rounded-lg border-gray-300 shadow-sm focus:border-rose-500 focus:ring-rose-500 appearance-none pr-10 py-2 text-sm text-gray-900"
                                                    style="background-image: none !important;" required onchange="
                                                                                                                            document.getElementById('final-govt-rec-div').style.display = this.value === 'Sent to Govt' ? 'block' : 'none';
                                                                                                                            if (this.value !== 'Sent to Govt') {
                                                                                                                                document.getElementById('final_govt_rec_type').value = '';
                                                                                                                                document.getElementById('final-govt-rec-error').style.display = 'none';
                                                                                                                            }
                                                                                                                            var showOrder = ['VC','VE','SC','CV','PE'].includes(this.value);
                                                                                                                            document.getElementById('final-order-number-div').style.display = showOrder ? 'block' : 'none';
                                                                                                                        ">
                                                    <option value="">Select...</option>
                                                    <option value="VC">Vigilance Case (VC)</option>
                                                    <option value="VE">Vigilance Enquiry (VE)</option>
                                                    <option value="PE">Preliminary Enquiry (PE)</option>
                                                    <option value="SC">Surprise Check (SC)</option>
                                                    <option value="CV">Confidential Verification (CV)</option>
                                                    <option value="IV">Internal Vigilance (IV)</option>
                                                    <option value="ICell">Intelligence Cell (I Cell)</option>
                                                    <option value="Closed">Closed</option>
                                                    <option value="Sent to Govt">Sent to Govt</option>
                                                    <option value="Sent to SPC">Sent to SPC</option>
                                                </select>
                                                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24"
                                                    fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"
                                                    stroke-linejoin="round"
                                                    class="w-4 h-4 text-gray-500 absolute right-3 pointer-events-none">
                                                    <path d="m6 9 6 6 6-6" />
                                                </svg>
                                            </div>
                                        </div>

                                        <div id="final-govt-rec-div" style="display: none;">
                                            <label class="block text-sm font-medium text-gray-700 mb-1">Recommendation Type <span
                                                    class="text-red-600">*</span></label>
                                            <div class="relative flex items-center">
                                                <select name="govt_recommendation_type" id="final_govt_rec_type"
                                                    onchange="if(this.value) document.getElementById('final-govt-rec-error').style.display = 'none';"
                                                    class="w-full rounded-lg border-gray-300 shadow-sm focus:border-rose-500 focus:ring-rose-500 appearance-none pr-10 py-2 text-sm text-gray-900"
                                                    style="background-image: none !important;">
                                                    <option value="">Select Recommendation Type...</option>
                                                    <option value="17 A Sanction">17 A Sanction</option>
                                                    <option value="Report with Recommendations">Report with Recommendations</option>
                                                    <option value="No Recommendations">No Recommendations</option>
                                                </select>
                                                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24"
                                                    fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"
                                                    stroke-linejoin="round"
                                                    class="w-4 h-4 text-gray-500 absolute right-3 pointer-events-none">
                                                    <path d="m6 9 6 6 6-6" />
                                                </svg>
                                            </div>
                                            <p id="final-govt-rec-error" class="text-xs font-semibold text-rose-600 mt-1"
                                                style="display: none;">Recommendation Type is required.</p>
                                        </div>
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-1">Decision Date <span
                                                    class="required-mark text-red-600 font-bold ml-1"
                                                    style="color: #dc2626 !important;">*</span></label>
                                            <input type="date" name="decision_date" max="{{ date('Y-m-d') }}"
                                                placeholder="DD-MM-YYYY"
                                                class="w-full rounded-lg border-gray-300 shadow-sm focus:border-rose-500 focus:ring-rose-500 text-sm py-[9px] text-slate-800 font-semibold"
                                                style="color: #1e40af !important;" required>
                                        </div>

                                        <div id="final-order-number-div" style="display: none;">
                                            <label class="block text-sm font-medium text-gray-700 mb-1">Directorate Order
                                                Number</label>
                                            <input type="text" name="directorate_order_number" placeholder="Enter Order Number"
                                                class="w-full rounded-lg border-gray-300 shadow-sm focus:border-rose-500 focus:ring-rose-500 text-sm py-[9px] text-slate-800">
                                        </div>

                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-1">Final Remarks</label>
                                            <textarea name="final_remarks" rows="3"
                                                class="w-full rounded-lg border-gray-300 shadow-sm focus:border-rose-500 focus:ring-rose-500 text-sm text-gray-900"></textarea>
                                        </div>

                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-1">Upload Final Order
                                                Document</label>
                                            <input type="file" name="final_order_file" accept=".pdf,.jpg,.jpeg,.png"
                                                class="w-full text-sm text-gray-600 file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-sm file:font-semibold file:bg-rose-50 file:text-rose-700 hover:file:bg-rose-100">
                                        </div>

                                        <button type="submit"
                                            class="px-4 py-2 bg-rose-600 text-white rounded-lg hover:bg-rose-700 font-semibold shadow-sm">Submit
                                            Final Decision</button>
                                    </form>
                                </div>
                            @endif

                            @if($petition->status === 'Closed' || $petition->status === 'Sent_to_Govt' || $petition->status === 'Sent_to_SPC' || $petition->status === 'Internal_Vigilance')
                                @if($petition->decision)
                                    <div class="bg-slate-50 border border-slate-200 rounded-xl p-6 lg:col-span-2">
                                        <h4 class="font-bold text-gray-800 mb-4 border-b border-slate-200 pb-2">Decision Details</h4>
                                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
                                            <div>
                                                <span class="text-gray-600 font-semibold">Final Decision:</span>
                                                <span
                                                    class="text-gray-900 block mt-1">{{ \App\Models\Decision::getDecisionLabel($petition->decision->final_decision) }}</span>
                                            </div>
                                            @if($petition->decision->govt_recommendation_type)
                                                <div>
                                                    <span class="text-gray-600 font-semibold">Recommendation :</span>
                                                    <span
                                                        class="text-rose-900 font-bold block mt-1">{{ $petition->decision->govt_recommendation_type }}</span>
                                                </div>
                                            @endif
                                            <div>
                                                <span class="text-gray-600 font-semibold">Decided On:</span>
                                                <span
                                                    class="text-gray-900 block mt-1">{{ \Carbon\Carbon::parse($petition->decision->decision_date)->format('d M, Y') }}</span>
                                            </div>
                                            <div>
                                                <span class="text-gray-600 font-semibold">Directorate Order Number:</span>
                                                <span
                                                    class="text-gray-900 block mt-1 font-mono text-xs">{{ $petition->decision->directorate_order_number ?? 'N/A' }}</span>
                                            </div>
                                            @if($petition->decision->processedBy)
                                                <div>
                                                    <span class="text-gray-600 font-semibold">Processed By:</span>
                                                    <span
                                                        class="text-rose-700 font-bold uppercase text-[11px] block mt-1">{{ $petition->decision->processedBy->name }}</span>
                                                </div>
                                            @endif
                                            <div class="md:col-span-2">
                                                <span class="text-gray-600 font-semibold">Final Remarks:</span>
                                                <span
                                                    class="text-gray-800 block mt-1">{{ $petition->decision->final_remarks ?? 'N/A' }}</span>
                                            </div>

                                            @php
                                                $finalOrderFile = $petition->uploads->where('category', \App\Models\Upload::CATEGORY_FINAL_ORDER)->last();
                                            @endphp
                                            @if($finalOrderFile)
                                                <div class="md:col-span-2 pt-2">
                                                    <span class="text-gray-600 font-semibold block mb-2">Attached Final Order:</span>
                                                    <a href="{{ route('petitions.download', $finalOrderFile->hashid) }}" target="_blank"
                                                        class="inline-flex items-center gap-2 px-3 py-2 bg-white border border-slate-200 rounded-lg text-gray-800 hover:bg-slate-50 transition-colors shadow-sm">
                                                        <i data-lucide="file-check" class="w-4 h-4 text-emerald-600"></i>
                                                        <span
                                                            class="font-medium italic text-xs">{{ $finalOrderFile->original_filename }}</span>
                                                    </a>
                                                </div>
                                            @endif

                                            @if(auth()->user()->canAccess('access admin dashboard'))
                                                <div class="md:col-span-2 pt-4 border-t border-slate-200/50">
                                                    <form action="{{ route('decisions.pullback', $petition->decision->decision_id) }}"
                                                        method="POST" class="inline pullback-form"
                                                        data-message="Are you sure you want to pull back this Final Decision?">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit"
                                                            class="px-3 py-1.5 text-xs font-bold text-rose-600 bg-white border border-rose-100 rounded-lg hover:bg-rose-50 transition-all flex items-center gap-1.5 shadow-sm">
                                                            <i data-lucide="x-circle" class="w-3.5 h-3.5"></i> Pull Back Final Decision
                                                        </button>
                                                    </form>
                                                </div>
                                            @endif
                                        </div>
                                    </div>

                                    @if($petition->compliance)
                                        <div class="mt-4 bg-emerald-50/50 border border-emerald-100 rounded-xl p-5 lg:col-span-2">
                                            <h4 class="font-bold text-emerald-900 mb-3 flex items-center gap-2">
                                                <i data-lucide="check-square" class="w-4 h-4 text-emerald-600"></i> Compliance Details
                                            </h4>
                                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-sm">
                                                <div>
                                                    <span
                                                        class="text-emerald-700/80 font-semibold block text-xs uppercase tracking-wider">Action
                                                        Taken</span>
                                                    <span
                                                        class="text-slate-900 font-bold mt-1 block">{{ $petition->compliance->action_number }}</span>
                                                </div>
                                                <div>
                                                    <span
                                                        class="text-emerald-700/80 font-semibold block text-xs uppercase tracking-wider">Date</span>
                                                    <span
                                                        class="text-slate-900 font-medium mt-1 block">{{ \Carbon\Carbon::parse($petition->compliance->action_date)->format('d M, Y') }}</span>
                                                </div>
                                                <div>
                                                    <span
                                                        class="text-emerald-700/80 font-semibold block text-xs uppercase tracking-wider">Unit</span>
                                                    <span
                                                        class="text-slate-900 font-medium mt-1 block">{{ $petition->compliance->unit->unit_name ?? 'N/A' }}</span>
                                                </div>
                                                @if($petition->compliance->remarks)
                                                    <div class="sm:col-span-3 pt-2">
                                                        <span
                                                            class="text-emerald-700/80 font-semibold block text-xs uppercase tracking-wider mb-1">Remarks</span>
                                                        <span class="text-slate-700 italic">{{ $petition->compliance->remarks }}</span>
                                                    </div>
                                                @endif
                                            </div>
                                        </div>
                                    @endif
                                @endif
                            @endif
                        </div> <!-- End of workflow details grid -->
                    </div>
                @else
                    <!-- Section 4: Workflow Details Restricted for Read-Only / Cross-Section Access -->
                    <div class="mt-8 border-t border-slate-200 pt-8">
                        <div class="p-6 bg-slate-50 border border-slate-200 rounded-xl flex items-center gap-3 text-slate-600">
                            <i data-lucide="shield-alert" class="w-6 h-6 text-slate-400 shrink-0"></i>
                            <div>
                                <h4 class="font-bold text-slate-800 text-sm">Workflow Details Restricted</h4>
                                <p class="text-xs text-slate-500 mt-0.5">Internal workflow processing, forwarding history,
                                    Verification Reports (VR), and decision records are confidential to the concerned processing
                                    section.</p>
                            </div>
                        </div>
                    </div>
                @endif

            </div>
        </div>

        @php
            $visibleDuplicates = $petition->duplicates ? $petition->duplicates->filter(function ($d) {
                return !$d->isTSection() || Auth::user()->canAccessTSection() || Auth::user()->canAccess('access admin dashboard');
            }) : collect();
        @endphp

        @if($hasVisibleOriginal || $visibleDuplicates->count() > 0)
            <!-- Linked Records Section -->
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden mt-6">
                <div class="px-8 py-6 border-b border-slate-200 bg-slate-50 flex items-center gap-3">
                    <div class="bg-indigo-100 text-indigo-600 p-2 rounded-lg">
                        <i data-lucide="link" class="w-5 h-5"></i>
                    </div>
                    <div>
                        <h3 class="text-base font-bold text-gray-900">Linked Records</h3>
                        <p class="text-sm text-slate-500 mt-0.5">Petitions that are linked to this entry.</p>
                    </div>
                </div>
                <div class="p-0 overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr
                                class="bg-slate-50 border-b border-slate-200 text-slate-500 text-xs uppercase tracking-wider font-bold">
                                <th class="px-6 py-4">Petition No</th>
                                <th class="px-6 py-4">Received On</th>
                                <th class="px-6 py-4">Mode</th>
                                <th class="px-6 py-4">Status</th>
                                <th class="px-6 py-4 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-sm">
                            @if($hasVisibleOriginal)
                                <tr class="hover:bg-slate-50/50 transition-colors">
                                    <td class="px-6 py-4 font-bold">
                                        <div class="flex items-center gap-2">
                                            @if($canViewOriginal)
                                                <a href="{{ route('petitions.show', $petition->originalPetition->hashid) }}"
                                                    class="text-indigo-600 hover:text-indigo-800 hover:underline flex items-center gap-1">
                                                    {{ $petition->originalPetition->receipt_no }}
                                                    <i data-lucide="external-link" class="w-3 h-3"></i>
                                                </a>
                                            @else
                                                <span class="text-slate-800 font-bold">
                                                    {{ $petition->originalPetition->receipt_no }}
                                                    @if($petition->originalPetition->seat)
                                                        <span class="text-xs font-medium text-slate-500">({{ $petition->originalPetition->seat->seat_name }})</span>
                                                    @endif
                                                </span>
                                            @endif
                                            @if($petition->isCrossSectionLinked())
                                                <span
                                                    class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-purple-100 text-purple-800 border border-purple-200">Cross-Section
                                                    Ref</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 text-slate-600">
                                        {{ \Carbon\Carbon::parse($petition->originalPetition->date_of_petition_received)->format('d M, Y') }}
                                    </td>
                                    <td class="px-6 py-4 text-slate-600">
                                        {{ $petition->originalPetition->mode_of_petition_received === 'others' ? $petition->originalPetition->mode_of_petition_received_others : $petition->originalPetition->mode_of_petition_received }}
                                        @if(strtolower($petition->originalPetition->mode_of_petition_received) === 'unit' && $petition->originalPetition->unit)
                                            <span
                                                class="block text-xs text-indigo-600 font-medium">({{ $petition->originalPetition->unit->unit_name }})</span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4">
                                        <span
                                            class="inline-flex items-center px-2 py-1 rounded-md text-xs font-bold uppercase tracking-widest {{ ($petition->originalPetition->status === 'Closed' || $petition->originalPetition->status === 'Sent_to_Govt' || $petition->originalPetition->status === 'Sent_to_SPC' || $petition->originalPetition->status === 'Internal_Vigilance') ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                                            @if($petition->originalPetition->decision && $petition->originalPetition->canViewWorkflowDetails(Auth::user()))
                                                Final :
                                                {{ \App\Models\Decision::getDecisionLabel($petition->originalPetition->decision->final_decision) }}
                                            @else
                                                {{ $petition->originalPetition->status === 'Received' ? 'Processed' : $petition->originalPetition->status }}
                                            @endif
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 text-right">
                                        @if(Auth::user()->can('update', $petition) && (Auth::user()->canAccess('link petitions') || Auth::user()->canLinkRelatedPetitions()))
                                            <form action="{{ route('petitions.unlinkDuplicate', $petition->hashid) }}" method="POST"
                                                class="inline-block unlink-form"
                                                data-message="Are you sure you want to unlink this petition?">
                                                @csrf
                                                <button type="submit"
                                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-rose-50 text-rose-600 hover:bg-rose-100 hover:text-rose-700 font-medium text-xs rounded-md transition-colors border border-rose-100">
                                                    <i data-lucide="unlink" class="w-3.5 h-3.5"></i> Unlink
                                                </button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endif

                            @foreach($visibleDuplicates as $dup)
                                <tr class="hover:bg-slate-50/50 transition-colors">
                                    <td class="px-6 py-4 font-bold">
                                        <div class="flex items-center gap-2">
                                            <a href="{{ route('petitions.show', $dup->hashid) }}"
                                                class="text-indigo-600 hover:text-indigo-800 hover:underline flex items-center gap-1">
                                                {{ $dup->receipt_no }}
                                                <i data-lucide="external-link" class="w-3 h-3"></i>
                                            </a>
                                            @if($dup->isCrossSectionLinked())
                                                <span
                                                    class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-purple-100 text-purple-800 border border-purple-200">Cross-Section
                                                    Ref</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 text-slate-600">
                                        {{ \Carbon\Carbon::parse($dup->date_of_petition_received)->format('d M, Y') }}
                                    </td>
                                    <td class="px-6 py-4 text-slate-600">
                                        {{ $dup->mode_of_petition_received === 'others' ? $dup->mode_of_petition_received_others : $dup->mode_of_petition_received }}
                                        @if(strtolower($dup->mode_of_petition_received) === 'unit' && $dup->unit)
                                            <span class="block text-xs text-indigo-600 font-medium">({{ $dup->unit->unit_name }})</span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4">
                                        <span
                                            class="inline-flex items-center px-2 py-1 rounded-md text-xs font-bold uppercase tracking-widest {{ ($dup->status === 'Closed' || $dup->status === 'Sent_to_Govt' || $dup->status === 'Sent_to_SPC' || $dup->status === 'Internal_Vigilance') ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                                            @if($dup->decision && $dup->canViewWorkflowDetails(Auth::user()))
                                                Final : {{ \App\Models\Decision::getDecisionLabel($dup->decision->final_decision) }}
                                            @else
                                                {{ $dup->status === 'Received' ? 'Processed' : $dup->status }}
                                            @endif
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 text-right">
                                        @if((Auth::user()->can('update', $dup) || Auth::user()->can('update', $petition)) && (Auth::user()->canAccess('link petitions') || Auth::user()->canLinkRelatedPetitions()))
                                            <form action="{{ route('petitions.unlinkDuplicate', $dup->hashid) }}" method="POST"
                                                class="inline-block unlink-form"
                                                data-message="Are you sure you want to unlink this duplicate petition?">
                                                @csrf
                                                <button type="submit"
                                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-rose-50 text-rose-600 hover:bg-rose-100 hover:text-rose-700 font-medium text-xs rounded-md transition-colors border border-rose-100">
                                                    <i data-lucide="unlink" class="w-3.5 h-3.5"></i> Unlink
                                                </button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        <!-- Link Petition Modal (Redesigned) -->
        <div x-show="showLinkModal" style="display: none;"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 sm:p-6 bg-slate-900/60 backdrop-blur-md"
            x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100" x-transition:leave="transition ease-in duration-200"
            x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0">

            <!-- Modal panel -->
            <div x-show="showLinkModal" @click.stop x-transition:enter="ease-out duration-300"
                x-transition:enter-start="opacity-0 scale-95 translate-y-4"
                x-transition:enter-end="opacity-100 scale-100 translate-y-0" x-transition:leave="ease-in duration-200"
                x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                x-transition:leave-end="opacity-0 scale-95 translate-y-4"
                class="bg-white/95 backdrop-blur-xl border border-white/20 shadow-[0_30px_60px_-15px_rgba(0,0,0,0.3)] w-full max-w-xl rounded-3xl overflow-visible flex flex-col relative">

                <div x-data="{
                                searchQuery: '',
                                results: [],
                                isOpen: false,
                                selectedPetition: '',
                                selectedRecord: null,
                                isLoading: false,
                                errorMessage: '',
                                fetchResults() {
                                    const q = (this.searchQuery || '').trim();
                                    if (q.length < 1) {
                                        this.results = [];
                                        this.isOpen = false;
                                        return;
                                    }

                                    this.isLoading = true;
                                    this.errorMessage = '';

                                    fetch(`{{ route('petitions.searchDuplicates') }}?q=${encodeURIComponent(q)}&exclude={{ $petition->hashid }}`)
                                        .then(response => {
                                            if (!response.ok) throw new Error('Network error');
                                            return response.json();
                                        })
                                        .then(data => {
                                            this.results = data || [];
                                            this.isOpen = true;
                                        })
                                        .catch(error => {
                                            console.error('Error fetching duplicates:', error);
                                            this.errorMessage = 'An error occurred while searching.';
                                            this.results = [];
                                            this.isOpen = true;
                                        })
                                        .finally(() => {
                                            this.isLoading = false;
                                        });
                                },
                                selectResult(result) {
                                    this.selectedPetition = result.receipt_no;
                                    this.selectedRecord = result;
                                    this.searchQuery = result.receipt_no;
                                    this.isOpen = false;
                                },
                                selectFirstExactOrTop() {
                                    if (!this.results || this.results.length === 0) return;
                                    const q = (this.searchQuery || '').trim().toLowerCase();
                                    const exact = this.results.find(r => 
                                        (r.receipt_no && r.receipt_no.toLowerCase() === q) || 
                                        (r.file_no && r.file_no.toLowerCase() === q)
                                    );
                                    if (exact) {
                                        this.selectResult(exact);
                                    } else if (this.results.length === 1) {
                                        this.selectResult(this.results[0]);
                                    }
                                },
                                resetSearch() {
                                    this.selectedPetition = '';
                                    this.selectedRecord = null;
                                    this.searchQuery = '';
                                    this.results = [];
                                    this.isOpen = false;
                                }
                            }" @click.away="isOpen = false" class="relative w-full text-left">
                    <form action="{{ route('petitions.linkDuplicate', $petition->hashid) }}" method="POST">
                        @csrf

                        <!-- Premium Header -->
                        <div
                            class="relative overflow-hidden bg-gradient-to-r from-teal-500 via-emerald-500 to-teal-600 px-8 py-7 rounded-t-3xl text-center">
                            <div
                                class="absolute top-0 right-0 -mt-10 -mr-10 w-40 h-40 bg-white/10 blur-2xl rounded-full pointer-events-none">
                            </div>
                            <div
                                class="absolute bottom-0 left-10 w-32 h-32 bg-emerald-400/20 blur-2xl rounded-full pointer-events-none">
                            </div>

                            <div
                                class="relative z-10 mx-auto flex items-center justify-center h-14 w-14 rounded-2xl bg-white/20 backdrop-blur-md shadow-inner border border-white/20 mb-3">
                                <i data-lucide="link" class="h-7 w-7 text-white"></i>
                            </div>

                            <h3 class="relative z-10 text-2xl font-black text-white tracking-tight" id="modal-title">
                                Link to Existing Petition
                            </h3>
                            <p class="relative z-10 text-teal-100 text-xs sm:text-sm mt-1 font-medium">Search and select the
                                original petition to merge.</p>

                            <!-- Close Button -->
                            <button type="button" @click="showLinkModal = false; resetSearch()"
                                class="absolute top-4 right-4 p-2 text-white/70 hover:text-white hover:bg-white/10 rounded-full transition-all focus:outline-none">
                                <i data-lucide="x" class="w-5 h-5"></i>
                            </button>
                        </div>

                        <div class="bg-white px-6 sm:px-8 py-6 text-center">
                            <style>
                                .petition-input::placeholder {
                                    color: #94a3b8 !important;
                                    font-weight: 500;
                                }
                            </style>
                            <div class="w-full relative group">
                                <label for="original_receipt_no"
                                    class="block text-sm font-bold text-slate-800 mb-2 text-left">
                                    Search Petition
                                </label>
                                <input type="hidden" name="original_receipt_no" x-model="selectedPetition">

                                <div class="relative">
                                    <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                                        <i data-lucide="search"
                                            class="w-5 h-5 text-slate-400 group-focus-within:text-teal-500 transition-colors"></i>
                                    </div>
                                    <input type="text" x-model="searchQuery"
                                        @input.debounce.250ms="selectedPetition = ''; selectedRecord = null; fetchResults()"
                                        @focus="if(searchQuery.trim().length >= 1 && !selectedPetition) fetchResults()"
                                        @keydown.enter.prevent="selectFirstExactOrTop()" required autocomplete="off"
                                        class="pl-11 pr-10 focus:ring-4 focus:ring-teal-500/20 focus:border-teal-500 block w-full sm:text-base border-slate-300 rounded-xl p-3.5 transition-all text-slate-900 font-semibold petition-input bg-slate-50 hover:bg-white focus:bg-white shadow-sm"
                                        placeholder="Enter Petition No, File No, or Name...">

                                    <!-- Loading Spinner -->
                                    <div x-show="isLoading" class="absolute right-4 top-3.5" style="display: none;">
                                        <svg class="animate-spin h-5 w-5 text-teal-500" xmlns="http://www.w3.org/2000/svg"
                                            fill="none" viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                                stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor"
                                                d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                                            </path>
                                        </svg>
                                    </div>

                                    <!-- Clear Button -->
                                    <button type="button" x-show="searchQuery || selectedPetition" @click="resetSearch()"
                                        class="absolute right-4 top-3.5 text-slate-400 hover:text-rose-500 transition-colors bg-white rounded-full"
                                        style="display: none;">
                                        <i data-lucide="x-circle" class="w-5 h-5"></i>
                                    </button>
                                </div>

                                <!-- Selected Target Petition Confirmation Card -->
                                <div x-show="selectedRecord"
                                    class="mt-3 p-3.5 bg-emerald-50 border border-emerald-200 rounded-2xl text-left shadow-sm"
                                    style="display: none;">
                                    <div class="flex items-start justify-between gap-3">
                                        <div class="space-y-1">
                                            <div class="flex items-center gap-2 flex-wrap">
                                                <span
                                                    class="inline-flex items-center gap-1 text-[11px] font-bold text-emerald-800 bg-emerald-100 px-2 py-0.5 rounded-md">
                                                    <i data-lucide="check" class="w-3.5 h-3.5 text-emerald-600"></i>
                                                    Selected
                                                </span>
                                                <span class="text-sm font-black text-slate-900"
                                                    x-text="'Receipt: ' + (selectedRecord ? selectedRecord.receipt_no : '')"></span>
                                                <template x-if="selectedRecord && selectedRecord.file_no">
                                                    <span
                                                        class="text-xs font-bold text-indigo-700 bg-indigo-50 border border-indigo-200 px-2 py-0.5 rounded-md"
                                                        x-text="'File: ' + selectedRecord.file_no"></span>
                                                </template>
                                            </div>
                                            <div class="text-xs text-slate-600 space-y-0.5 pt-0.5">
                                                <p><strong class="text-slate-800">Complainant:</strong> <span
                                                        x-text="selectedRecord ? selectedRecord.complainant : ''"></span>
                                                </p>
                                                <template
                                                    x-if="selectedRecord && selectedRecord.accused && selectedRecord.accused !== 'N/A'">
                                                    <p><strong class="text-slate-800">Accused:</strong> <span
                                                            x-text="selectedRecord.accused"></span></p>
                                                </template>
                                                <div
                                                    class="flex items-center gap-3 text-[11px] text-slate-500 pt-0.5 flex-wrap">
                                                    <template x-if="selectedRecord && selectedRecord.district">
                                                        <span><strong>District:</strong> <span
                                                                x-text="selectedRecord.district"></span></span>
                                                    </template>
                                                    <template x-if="selectedRecord && selectedRecord.seat_name">
                                                        <span><strong>Seat:</strong> <span
                                                                x-text="selectedRecord.seat_name + (selectedRecord.user_name ? ' (' + selectedRecord.user_name + ')' : '')"></span></span>
                                                    </template>
                                                    <template x-if="selectedRecord && selectedRecord.status">
                                                        <span><strong>Status:</strong> <span
                                                                x-text="selectedRecord.status"></span></span>
                                                    </template>
                                                </div>
                                            </div>
                                        </div>
                                        <button type="button" @click="resetSearch()"
                                            class="px-2 py-1 text-xs font-bold text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded-lg transition-colors shrink-0">
                                            Change
                                        </button>
                                    </div>
                                </div>

                                <!-- Dropdown Results -->
                                <div x-show="isOpen && !isLoading" x-transition:enter="transition ease-out duration-200"
                                    x-transition:enter-start="opacity-0 translate-y-1"
                                    x-transition:enter-end="opacity-100 translate-y-0"
                                    x-transition:leave="transition ease-in duration-150"
                                    x-transition:leave-start="opacity-100 translate-y-0"
                                    x-transition:leave-end="opacity-0 translate-y-1"
                                    class="absolute z-50 w-full bg-white border border-slate-200 rounded-xl mt-2 shadow-2xl max-h-64 overflow-y-auto custom-scrollbar text-left"
                                    style="display: none;">

                                    <ul x-show="results.length > 0" class="divide-y divide-slate-100 p-1">
                                        <template x-for="result in results" :key="result.id">
                                            <li @click="selectResult(result)"
                                                class="px-4 py-3 hover:bg-teal-50 rounded-lg cursor-pointer transition-colors group/item flex items-start gap-3 border-b border-slate-50 last:border-0">
                                                <div
                                                    class="bg-slate-100 group-hover/item:bg-teal-100 p-1.5 rounded-md text-slate-500 group-hover/item:text-teal-600 transition-colors shrink-0 mt-0.5">
                                                    <i data-lucide="file-text" class="w-4 h-4"></i>
                                                </div>
                                                <div class="flex-1 min-w-0">
                                                    <div class="flex flex-wrap items-center justify-between gap-1 mb-1">
                                                        <div class="flex items-center gap-2 flex-wrap">
                                                            <span
                                                                class="text-sm font-black text-slate-900 group-hover/item:text-teal-900"
                                                                x-text="result.receipt_no"></span>
                                                            <template x-if="result.file_no">
                                                                <span
                                                                    class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200"
                                                                    x-text="'File: ' + result.file_no"></span>
                                                            </template>
                                                            <template x-if="result.petition_number_at_unit">
                                                                <span
                                                                    class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-bold bg-teal-50 text-teal-700 border border-teal-200"
                                                                    x-text="'Unit No: ' + result.petition_number_at_unit"></span>
                                                            </template>
                                                            <template x-if="result.matched_via_duplicate">
                                                                <span
                                                                    class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold bg-sky-50 text-sky-700 border border-sky-200"
                                                                    x-text="'Main Petition (searched ' + result.matched_via_duplicate + ')'">
                                                                </span>
                                                            </template>
                                                            <template x-if="result.is_duplicate">
                                                                <span
                                                                    class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200"
                                                                    x-text="result.original_receipt_no ? 'Duplicate of ' + result.original_receipt_no : 'Duplicate'">
                                                                </span>
                                                            </template>
                                                        </div>
                                                        <span
                                                            class="text-xs font-medium text-slate-500 bg-slate-100 group-hover/item:bg-teal-100/50 px-2 py-0.5 rounded border border-slate-200/60"
                                                            x-text="result.date"></span>
                                                    </div>
                                                    <div class="text-[12px] text-slate-600 flex flex-col gap-0.5 mt-1">
                                                        <div class="flex items-start gap-2 truncate">
                                                            <span
                                                                class="font-bold text-indigo-700/80 text-[11px] uppercase tracking-wider w-24 shrink-0">Complainant</span>
                                                            <span class="font-medium text-slate-700 truncate"
                                                                x-text="result.complainant"></span>
                                                        </div>
                                                        <template x-if="result.accused && result.accused !== 'N/A'">
                                                            <div class="flex items-start gap-2 truncate">
                                                                <span
                                                                    class="font-bold text-rose-700/80 text-[11px] uppercase tracking-wider w-24 shrink-0">Accused</span>
                                                                <span class="font-medium text-slate-700 truncate"
                                                                    x-text="result.accused"></span>
                                                            </div>
                                                        </template>
                                                        <div
                                                            class="flex items-center gap-3 text-[11px] text-slate-500 mt-0.5 flex-wrap">
                                                            <template x-if="result.district">
                                                                <span><strong>District:</strong> <span
                                                                        x-text="result.district"></span></span>
                                                            </template>
                                                            <template x-if="result.seat_name">
                                                                <span><strong>Seat:</strong> <span
                                                                        x-text="result.seat_name + (result.user_name ? ' (' + result.user_name + ')' : '')"></span></span>
                                                            </template>
                                                            <template x-if="result.status">
                                                                <span><strong>Status:</strong> <span
                                                                        x-text="result.status"></span></span>
                                                            </template>
                                                        </div>
                                                    </div>
                                                </div>
                                            </li>
                                        </template>
                                    </ul>

                                    <div x-show="results.length === 0 && !errorMessage"
                                        class="p-6 text-sm text-slate-500 text-center flex flex-col items-center gap-2">
                                        <i data-lucide="search-x" class="w-6 h-6 text-slate-300"></i>
                                        No petitions found matching your search. Try Receipt No, File No, Unit Petition No, or Petitioner
                                        Name.
                                    </div>

                                    <div x-show="errorMessage"
                                        class="p-6 text-sm text-rose-500 text-center font-medium bg-rose-50">
                                        <span x-text="errorMessage"></span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div
                            class="bg-slate-50/80 px-8 py-5 flex flex-col-reverse sm:flex-row sm:justify-end gap-3 border-t border-slate-100 rounded-b-3xl">
                            <button type="button" @click="showLinkModal = false; resetSearch()"
                                class="w-full sm:w-auto inline-flex justify-center items-center rounded-xl border border-slate-200 shadow-sm px-6 py-2.5 bg-white text-sm font-bold text-slate-700 hover:bg-slate-50 focus:outline-none focus:ring-4 focus:ring-slate-200 transition-all">
                                Cancel
                            </button>
                            <button type="submit" :disabled="!selectedPetition"
                                class="w-full sm:w-auto inline-flex justify-center items-center gap-2 rounded-xl border border-transparent shadow-md px-6 py-2.5 text-sm font-bold text-white bg-gradient-to-r from-teal-500 to-emerald-500 hover:from-teal-600 hover:to-emerald-600 focus:outline-none focus:ring-4 focus:ring-teal-500/30 transition-all disabled:opacity-50 disabled:cursor-not-allowed disabled:hover:scale-100 hover:-translate-y-0.5 active:translate-y-0">
                                <i data-lucide="link" class="w-4 h-4"></i> Link Petition
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        @can('update', $petition)
            @include('user.partials.return_to_inward_modal')
        @endcan
    </div>
@endsection

@section('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const pullbackForms = document.querySelectorAll('.pullback-form');

            pullbackForms.forEach(form => {
                form.addEventListener('submit', function (e) {
                    e.preventDefault();
                    const message = this.getAttribute('data-message');

                    Swal.fire({
                        title: 'Confirm Pull Back',
                        text: message,
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonColor: '#e11d48', // rose-600
                        cancelButtonColor: '#64748b', // slate-500
                        confirmButtonText: 'Yes, Pull Back',
                        cancelButtonText: 'Cancel',
                        reverseButtons: true,
                        background: '#ffffff',
                        customClass: {
                            popup: 'rounded-2xl border-none shadow-2xl',
                            title: 'text-xl font-bold text-gray-900',
                            htmlContainer: 'text-gray-600',
                            confirmButton: 'rounded-xl px-5 py-2.5 text-sm font-bold order-2',
                            cancelButton: 'rounded-xl px-5 py-2.5 text-sm font-bold order-1'
                        },
                        buttonsStyling: true,
                        showClass: {
                            popup: 'animate__animated animate__fadeInUp animate__faster'
                        },
                        hideClass: {
                            popup: 'animate__animated animate__fadeOutDown animate__faster'
                        }
                    }).then((result) => {
                        if (result.isConfirmed) {
                            this.submit();
                        }
                    });
                });
            });

            const unlinkForms = document.querySelectorAll('.unlink-form');

            unlinkForms.forEach(form => {
                form.addEventListener('submit', function (e) {
                    e.preventDefault();
                    const message = this.getAttribute('data-message');

                    Swal.fire({
                        title: 'Confirm Unlink',
                        text: message,
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonColor: '#e11d48', // rose-600
                        cancelButtonColor: '#64748b', // slate-500
                        confirmButtonText: 'Yes, Unlink',
                        cancelButtonText: 'Cancel',
                        reverseButtons: true,
                        background: '#ffffff',
                        customClass: {
                            popup: 'rounded-2xl border-none shadow-2xl',
                            title: 'text-xl font-bold text-gray-900',
                            htmlContainer: 'text-gray-600',
                            confirmButton: 'rounded-xl px-5 py-2.5 text-sm font-bold order-2',
                            cancelButton: 'rounded-xl px-5 py-2.5 text-sm font-bold order-1'
                        },
                        buttonsStyling: true,
                        showClass: {
                            popup: 'animate__animated animate__fadeInUp animate__faster'
                        },
                        hideClass: {
                            popup: 'animate__animated animate__fadeOutDown animate__faster'
                        }
                    }).then((result) => {
                        if (result.isConfirmed) {
                            this.submit();
                        }
                    });
                });
            });
        });
    </script>
@endsection