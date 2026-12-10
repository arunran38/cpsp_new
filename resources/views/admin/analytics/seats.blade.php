@extends('layouts.admin')
@section('container_width', 'max-w-full')

@section('content')

    <div class="space-y-6">
        <!-- Premium Header Section -->
        <div class="relative overflow-hidden rounded-2xl bg-gradient-to-r from-[#1e293b] to-[#0f172a] border border-slate-700/50 shadow-lg mb-6 mt-2 print-hide">
            <div class="absolute top-0 right-0 -translate-y-12 translate-x-1/3">
                <div class="w-72 h-72 bg-indigo-500/20 rounded-full blur-[60px]"></div>
            </div>
            <div class="absolute bottom-0 left-0 translate-y-1/3 -translate-x-1/3">
                <div class="w-72 h-72 bg-teal-500/20 rounded-full blur-[60px]"></div>
            </div>
            
            <div class="relative px-6 py-6 sm:px-8 flex flex-col sm:flex-row items-center justify-between gap-4 z-10">
                <div class="text-center sm:text-left z-10">
                    <div class="flex flex-wrap justify-center sm:justify-start items-center gap-2.5 mb-1">
                        <h1 class="text-2xl sm:text-3xl font-black text-white tracking-tight drop-shadow-sm">
                            Diagnostics
                        </h1>
                        <span
                            class="px-2.5 py-0.5 rounded-md bg-indigo-500/20 text-indigo-300 text-[10px] font-bold uppercase tracking-wider border border-indigo-500/30">
                            @if(($section ?? '') === 'cpsp')
                                CPSP Seats
                            @elseif(($section ?? '') === 't_section')
                                T-Section
                            @else
                                Seat-wise
                            @endif
                        </span>
                    </div>
                    <p class="text-slate-300 font-medium max-w-2xl text-sm">
                        Filter and analyze petition data
                    </p>
                </div>
                <div class="flex items-center gap-3 z-10">
                    <a href="{{ route('admin.seats.statistics.export', ['date_from' => $dateFrom, 'date_to' => $dateTo, 'section' => $section ?? 'all']) }}"
                        class="flex items-center gap-2 px-4 py-2 bg-emerald-500/10 text-emerald-300 border border-emerald-500/30 rounded-xl hover:bg-emerald-500/20 transition-all font-semibold text-sm shadow-sm">
                        <i data-lucide="file-spreadsheet" class="w-4 h-4"></i>
                        Excel Export
                    </a>
                </div>
            </div>
        </div>

        <!-- Advanced Filters -->
        <div class="bg-white border border-slate-200/90 shadow-md shadow-slate-100/80 rounded-2xl overflow-hidden print-hide mb-6 border-t-2 border-t-teal-500">
            <div class="p-4 sm:p-5 bg-gradient-to-b from-slate-50/80 to-white">
                <div class="flex items-center justify-between gap-2 mb-3.5">
                    <div class="flex items-center gap-2">
                        <div class="w-6 h-6 rounded-lg bg-teal-500/10 border border-teal-500/20 flex items-center justify-center text-teal-600">
                            <i data-lucide="filter" class="w-3.5 h-3.5"></i>
                        </div>
                        <h3 class="text-xs font-black text-slate-800 uppercase tracking-wider">Filter Statistics</h3>
                    </div>
                    <span class="hidden sm:inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200/80">
                        <i data-lucide="layers" class="w-3 h-3 text-indigo-500"></i>
                        <span>All Origins (Inward &amp; Direct)</span>
                    </span>
                </div>

                <style>
                    @media (min-width: 1024px) {
                        .diagnostics-filter-row {
                            display: grid !important;
                            grid-template-columns: minmax(280px, 1.35fr) minmax(200px, 1fr) minmax(200px, 1fr) minmax(150px, auto) !important;
                            align-items: flex-end !important;
                            gap: 1rem !important;
                        }
                    }
                    .diagnostics-seat-col {
                        min-width: 155px;
                        width: 175px;
                        white-space: nowrap;
                    }
                </style>

                <form method="GET" action="{{ route('admin.seats.statistics') }}" class="w-full">
                    <div class="grid grid-cols-1 sm:grid-cols-2 diagnostics-filter-row gap-3.5 items-end w-full">
                        <!-- Section Filter (Segmented Control) -->
                        <div class="sm:col-span-2 lg:col-span-1 flex flex-col justify-end w-full">
                            <label class="text-[11px] font-bold text-blue-600 uppercase tracking-wider flex items-center gap-1.5 mb-1.5 h-4">
                                <i data-lucide="layers" class="h-3.5 w-3.5 text-blue-500"></i>
                                <span>Section</span>
                            </label>
                            <div class="flex items-center p-1 bg-blue-50/60 border border-blue-200/80 rounded-xl w-full h-11 shadow-inner">
                                @if(($canCpsp ?? true) && ($canViewTSection ?? false))
                                    <label class="flex-1 cursor-pointer h-full">
                                        <input type="radio" name="section" value="all" class="sr-only peer"
                                            {{ ($section ?? 'all') === 'all' ? 'checked' : '' }}
                                            onchange="this.form.submit()">
                                        <span class="w-full h-full text-xs font-bold text-blue-600 rounded-lg flex items-center justify-center whitespace-nowrap transition-all duration-150 select-none peer-checked:bg-white peer-checked:text-teal-700 peer-checked:shadow-sm hover:text-blue-900 px-3">
                                            All Sections
                                        </span>
                                    </label>
                                @endif

                                @if($canCpsp ?? true)
                                    <label class="flex-1 cursor-pointer h-full">
                                        <input type="radio" name="section" value="cpsp" class="sr-only peer"
                                            {{ ($section ?? '') === 'cpsp' || !($canViewTSection ?? false) ? 'checked' : '' }}
                                            onchange="this.form.submit()">
                                        <span class="w-full h-full text-xs font-bold text-blue-600 rounded-lg flex items-center justify-center whitespace-nowrap transition-all duration-150 select-none peer-checked:bg-white peer-checked:text-teal-700 peer-checked:shadow-sm hover:text-blue-900 px-3">
                                            CPSP
                                        </span>
                                    </label>
                                @endif

                                @if($canViewTSection ?? false)
                                    <label class="flex-1 cursor-pointer h-full">
                                        <input type="radio" name="section" value="t_section" class="sr-only peer"
                                            {{ ($section ?? '') === 't_section' ? 'checked' : '' }}
                                            onchange="this.form.submit()">
                                        <span class="w-full h-full text-xs font-bold text-blue-600 rounded-lg flex items-center justify-center whitespace-nowrap transition-all duration-150 select-none peer-checked:bg-white peer-checked:text-teal-700 peer-checked:shadow-sm hover:text-blue-900 px-3">
                                            T-Section
                                        </span>
                                    </label>
                                @endif
                            </div>
                        </div>

                        <!-- Date From -->
                        <div class="flex flex-col justify-end w-full">
                            <label class="text-[11px] font-bold text-blue-600 uppercase tracking-wider flex items-center gap-1.5 mb-1.5 h-4">
                                <i data-lucide="calendar" class="h-3.5 w-3.5 text-blue-500"></i>
                                <span>Date From</span>
                            </label>
                            <div class="relative w-full">
                                <input type="date" name="date_from" id="date_from" value="{{ $dateFrom }}" placeholder="DD-MM-YYYY"
                                    max="{{ now()->timezone(config('app.timezone', 'Asia/Kolkata'))->format('Y-m-d') }}"
                                    class="w-full px-3.5 h-11 bg-white border border-blue-200/80 rounded-xl focus:bg-white focus:ring-2 focus:ring-teal-500/20 focus:border-teal-500 text-sm font-semibold text-slate-700 shadow-sm transition-all hover:border-blue-300"
                                    style="color: #1e40af !important;">
                            </div>
                        </div>

                        <!-- Date To -->
                        <div class="flex flex-col justify-end w-full">
                            <label class="text-[11px] font-bold text-blue-600 uppercase tracking-wider flex items-center gap-1.5 mb-1.5 h-4">
                                <i data-lucide="calendar" class="h-3.5 w-3.5 text-blue-500"></i>
                                <span>Date To</span>
                            </label>
                            <div class="relative w-full">
                                <input type="date" name="date_to" id="date_to" value="{{ $dateTo }}" placeholder="DD-MM-YYYY"
                                    max="{{ now()->timezone(config('app.timezone', 'Asia/Kolkata'))->format('Y-m-d') }}"
                                    class="w-full px-3.5 h-11 bg-white border border-blue-200/80 rounded-xl focus:bg-white focus:ring-2 focus:ring-teal-500/20 focus:border-teal-500 text-sm font-semibold text-slate-700 shadow-sm transition-all hover:border-blue-300"
                                    style="color: #1e40af !important;">
                            </div>
                            <p id="dateRangeError" class="text-xs text-rose-600 mt-1 hidden font-semibold"></p>
                        </div>

                        <!-- Actions -->
                        <div class="sm:col-span-2 lg:col-span-1 flex flex-col justify-end w-full">
                            <div class="h-4 mb-1.5 hidden lg:block"></div>
                            <div class="flex items-center gap-2 w-full h-11">
                                <button type="submit"
                                    class="flex-1 h-11 px-5 text-sm font-bold text-white bg-gradient-to-r from-teal-600 to-emerald-600 border border-teal-600 rounded-xl hover:from-teal-700 hover:to-emerald-700 shadow-sm shadow-teal-500/25 flex items-center justify-center gap-2 transition-all cursor-pointer whitespace-nowrap">
                                    <i data-lucide="filter" class="w-4 h-4 text-white"></i>
                                    <span>Apply</span>
                                </button>

                                @if($dateFrom || $dateTo || (($section ?? 'all') !== 'all'))
                                    <a href="{{ route('admin.seats.statistics') }}" title="Clear Filters"
                                        class="w-11 h-11 shrink-0 text-sm font-bold text-slate-500 bg-white border border-slate-200 rounded-xl hover:bg-rose-50 hover:border-rose-200 hover:text-rose-600 shadow-sm flex items-center justify-center transition-all">
                                        <i data-lucide="x" class="w-4 h-4"></i>
                                    </a>
                                @endif
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Print Header -->
        <div class="hidden print-block mb-8 text-center border-b pb-6 border-slate-300">
            <h2 class="text-3xl font-black text-slate-900 mb-2">
                @if(($section ?? '') === 'cpsp')
                    CPSP Seats - Details of Petitions
                @elseif(($section ?? '') === 't_section')
                    T-Section - Details of Petitions
                @else
                    Seat Wise Details of Petitions
                @endif
            </h2>
            <p class="text-slate-600 font-medium text-lg">
                @if($dateFrom && $dateTo)
                    From: {{ \Carbon\Carbon::parse($dateFrom)->format('d/m/Y') }} &nbsp; To:
                    {{ \Carbon\Carbon::parse($dateTo)->format('d/m/Y') }}
                @elseif($dateFrom)
                    Since: {{ \Carbon\Carbon::parse($dateFrom)->format('d/m/Y') }}
                @elseif($dateTo)
                    Up To: {{ \Carbon\Carbon::parse($dateTo)->format('d/m/Y') }}
                @else
                    (All Time)
                @endif
            </p>

            <p class="text-slate-500 text-sm mt-1">
                Generated on {{ now()->format('M d, Y h:i A') }}
            </p>
        </div>

        <!-- Report Summary Banner -->
        @php
            $canDrillDown = auth()->user()->canAccess('view petitions')
                || auth()->user()->canAccess('view own petitions')
                || auth()->user()->canAccess('view all petitions');
            $commonFilterParams = array_filter([
                'date_from' => $dateFrom ?: null,
                'date_to' => $dateTo ?: null,
                'section' => ($section ?? 'all') !== 'all' ? $section : null,
            ]);
            $buildDrillUrl = fn(array $extra = []) => route('petitions.index', array_merge($commonFilterParams, $extra));

            $sectionLabel = match ($section ?? 'all') {
                'cpsp' => 'CPSP Section Only',
                't_section' => 'T-Section Only',
                default => 'All Sections (CPSP & T-Section)',
            };
            $periodLabel = match (true) {
                (bool)$dateFrom && (bool)$dateTo => \Carbon\Carbon::parse($dateFrom)->format('d/m/Y') . ' – ' . \Carbon\Carbon::parse($dateTo)->format('d/m/Y'),
                (bool)$dateFrom => 'From ' . \Carbon\Carbon::parse($dateFrom)->format('d/m/Y'),
                (bool)$dateTo => 'Up to ' . \Carbon\Carbon::parse($dateTo)->format('d/m/Y'),
                default => 'All Time',
            };

            $totalActivePetitions = (int) $seats->sum('petitions_all_count');
            $totalDuplicates = (int) $seats->sum('duplicates_count');
            $totalInclDuplicates = $totalActivePetitions + $totalDuplicates;

            $diagnosticColumns = [
                ['prop' => 'petitions_all_count', 'params' => ['tab' => 'all_active'], 'tdClass' => 'px-3 py-2.5 text-center font-bold text-slate-800 border-r border-slate-100 tabular-nums', 'tfootClass' => 'px-3 py-3 text-center font-extrabold text-slate-900 border-r border-indigo-200/70 tabular-nums', 'linkClass' => 'hover:bg-indigo-50 hover:text-indigo-700'],
                ['prop' => 'inward_pending_count', 'params' => ['tab' => 'inward'], 'tdClass' => 'px-3 py-2.5 text-center font-semibold text-amber-600 border-r border-slate-100 tabular-nums', 'tfootClass' => 'px-3 py-3 text-center font-bold text-amber-700 border-r border-indigo-200/70 tabular-nums', 'linkClass' => 'hover:bg-amber-50 hover:text-amber-800'],
                ['prop' => 'petitions_processed_count', 'params' => ['tab' => 'all'], 'tdClass' => 'px-3 py-2.5 text-center font-semibold text-emerald-600 border-r border-slate-100 tabular-nums', 'tfootClass' => 'px-3 py-3 text-center font-bold text-emerald-700 border-r border-indigo-200/70 tabular-nums', 'linkClass' => 'hover:bg-emerald-50 hover:text-emerald-800'],
                ['prop' => 'petitions_received_count', 'params' => ['tab' => 'received'], 'tdClass' => 'px-3 py-2.5 text-center font-semibold text-sky-600 border-r border-slate-100 tabular-nums', 'tfootClass' => 'px-3 py-3 text-center font-bold text-sky-700 border-r border-indigo-200/70 tabular-nums', 'linkClass' => 'hover:bg-sky-50 hover:text-sky-800'],
                ['prop' => 'forwardings_out_count', 'params' => ['tab' => 'forwarded'], 'tdClass' => 'px-3 py-2.5 text-center text-slate-700 border-r border-slate-100 tabular-nums', 'tfootClass' => 'px-3 py-3 text-center font-bold text-indigo-900 border-r border-indigo-200/70 tabular-nums', 'linkClass' => 'hover:bg-indigo-50 hover:text-indigo-700'],
                ['prop' => 'vr_received_count', 'params' => ['tab' => 'vrs'], 'tdClass' => 'px-3 py-2.5 text-center text-slate-700 border-r border-slate-200 tabular-nums', 'tfootClass' => 'px-3 py-3 text-center font-bold text-indigo-900 border-r border-indigo-200 tabular-nums', 'linkClass' => 'hover:bg-indigo-50 hover:text-indigo-700'],
                ['prop' => 'decisions_made_count', 'params' => ['tab' => 'decisions'], 'tdClass' => 'px-3 py-2.5 text-center font-bold text-indigo-900 bg-indigo-50/35 border-r border-slate-200 tabular-nums', 'tfootClass' => 'px-3 py-3 text-center font-extrabold text-indigo-950 bg-indigo-100/70 border-r border-indigo-200 tabular-nums', 'linkClass' => 'hover:bg-indigo-100/80 hover:text-indigo-800'],
                ['prop' => 'decisions_vc_count', 'params' => ['tab' => 'decisions', 'status' => 'VC'], 'tdClass' => 'px-2 py-2.5 text-center border-r border-slate-100 tabular-nums', 'tfootClass' => 'px-2 py-3 text-center border-r border-indigo-200/60 tabular-nums', 'linkClass' => 'font-semibold text-indigo-700 hover:bg-indigo-50'],
                ['prop' => 'decisions_ve_count', 'params' => ['tab' => 'decisions', 'status' => 'VE'], 'tdClass' => 'px-2 py-2.5 text-center border-r border-slate-100 tabular-nums', 'tfootClass' => 'px-2 py-3 text-center border-r border-indigo-200/60 tabular-nums', 'linkClass' => 'font-semibold text-indigo-700 hover:bg-indigo-50'],
                ['prop' => 'decisions_pe_count', 'params' => ['tab' => 'decisions', 'status' => 'PE'], 'tdClass' => 'px-2 py-2.5 text-center border-r border-slate-100 tabular-nums', 'tfootClass' => 'px-2 py-3 text-center border-r border-indigo-200/60 tabular-nums', 'linkClass' => 'font-semibold text-indigo-700 hover:bg-indigo-50'],
                ['prop' => 'decisions_sc_count', 'params' => ['tab' => 'decisions', 'status' => 'SC'], 'tdClass' => 'px-2 py-2.5 text-center border-r border-slate-100 tabular-nums', 'tfootClass' => 'px-2 py-3 text-center border-r border-indigo-200/60 tabular-nums', 'linkClass' => 'font-semibold text-indigo-700 hover:bg-indigo-50'],
                ['prop' => 'decisions_cv_count', 'params' => ['tab' => 'decisions', 'status' => 'CV'], 'tdClass' => 'px-2 py-2.5 text-center border-r border-slate-100 tabular-nums', 'tfootClass' => 'px-2 py-3 text-center border-r border-indigo-200/60 tabular-nums', 'linkClass' => 'font-semibold text-indigo-700 hover:bg-indigo-50'],
                ['prop' => 'decisions_internal_vigilance_count', 'params' => ['tab' => 'decisions', 'status' => 'IV'], 'tdClass' => 'px-2.5 py-2.5 text-center border-r border-slate-100 tabular-nums', 'tfootClass' => 'px-2.5 py-3 text-center border-r border-indigo-200/60 tabular-nums', 'linkClass' => 'font-semibold text-indigo-700 hover:bg-indigo-50'],
                ['prop' => 'decisions_icell_count', 'params' => ['tab' => 'decisions', 'status' => 'ICell'], 'tdClass' => 'px-2 py-2.5 text-center border-r border-slate-100 tabular-nums', 'tfootClass' => 'px-2 py-3 text-center border-r border-indigo-200/60 tabular-nums', 'linkClass' => 'font-semibold text-indigo-700 hover:bg-indigo-50'],
                ['prop' => 'decisions_closed_count', 'params' => ['tab' => 'decisions', 'status' => 'Closed'], 'tdClass' => 'px-2 py-2.5 text-center border-r border-slate-100 tabular-nums', 'tfootClass' => 'px-2 py-3 text-center border-r border-indigo-200/60 tabular-nums', 'linkClass' => 'font-semibold text-indigo-700 hover:bg-indigo-50'],
                ['prop' => 'decisions_sent_count', 'params' => ['tab' => 'decisions', 'status' => 'Sent to Govt'], 'tdClass' => 'px-2.5 py-2.5 text-center border-r border-slate-100 tabular-nums', 'tfootClass' => 'px-2.5 py-3 text-center border-r border-indigo-200/60 tabular-nums', 'linkClass' => 'font-semibold text-indigo-700 hover:bg-indigo-50'],
                ['prop' => 'decisions_sent_to_spc_count', 'params' => ['tab' => 'decisions', 'status' => 'Sent to SPC'], 'tdClass' => 'px-2.5 py-2.5 text-center tabular-nums', 'tfootClass' => 'px-2.5 py-3 text-center tabular-nums', 'linkClass' => 'font-semibold text-indigo-700 hover:bg-indigo-50'],
                ['prop' => 'duplicates_count', 'params' => ['tab' => 'duplicates'], 'tdClass' => 'px-3 py-2.5 text-center font-semibold text-slate-600 border-l-2 border-slate-200 bg-slate-50/60 tabular-nums', 'tfootClass' => 'px-3 py-3 text-center font-bold text-slate-700 border-l-2 border-indigo-200 bg-slate-100/80 tabular-nums', 'linkClass' => 'hover:bg-slate-200/70 hover:text-slate-900'],
            ];
        @endphp

        <!-- Table -->
        <div class="bg-white border border-slate-200/90 rounded-2xl overflow-hidden shadow-md shadow-slate-900/5">
            <div class="px-5 py-3 bg-gradient-to-r from-slate-50 via-white to-slate-50 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2.5 text-xs print-hide">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-white border border-slate-200 font-bold text-slate-700 shadow-xs">
                        <i data-lucide="layers" class="w-3.5 h-3.5 text-indigo-500"></i>
                        {{ $sectionLabel }}
                    </span>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-white border border-slate-200 font-bold text-slate-700 shadow-xs">
                        <i data-lucide="calendar" class="w-3.5 h-3.5 text-teal-600"></i>
                        Period: {{ $periodLabel }}
                    </span>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-indigo-50/80 border border-indigo-200/80 font-bold text-indigo-700">
                        All Origins (Inward &amp; Direct)
                    </span>
                </div>
                <div class="flex flex-wrap items-center gap-2.5 text-slate-600 font-semibold">
                    <span>Showing <strong class="text-slate-900">{{ $seats->count() }}</strong> {{ \Illuminate\Support\Str::plural('seat', $seats->count()) }}</span>
                    <span class="text-slate-300">|</span>
                    <span>Active Petitions: <strong class="text-slate-900">{{ $totalActivePetitions }}</strong></span>
                    <span class="text-slate-300">|</span>
                    <span>Duplicates: <strong class="text-slate-900">{{ $totalDuplicates }}</strong></span>
                    <span class="px-2.5 py-1 rounded-lg bg-slate-100 border border-slate-200 text-slate-800">Total Incl. Duplicates: <strong class="text-slate-950">{{ $totalInclDuplicates }}</strong></span>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-sm text-slate-600 border-collapse">
                    <thead class="bg-slate-50/90 border-b border-slate-200 text-[11px] font-extrabold text-slate-600 uppercase tracking-wide leading-tight text-center">
                        <tr>
                            <th class="px-4 py-3 text-left align-middle border-r border-slate-200 diagnostics-seat-col" rowspan="2">Seat</th>
                            <th class="px-3 py-3 align-middle border-r border-slate-200 whitespace-nowrap" rowspan="2"
                                title="Total Active Petitions = Inward Petitions Pending + Accepted / Processed (excludes Duplicates)">Total<br>Petitions</th>
                            <th class="px-3 py-3 align-middle border-r border-slate-200 whitespace-nowrap" rowspan="2"
                                title="Inward Petitions Pending acceptance at Seat">
                                Inward Petitions<br>Pending</th>
                            <th class="px-3 py-3 align-middle border-r border-slate-200 whitespace-nowrap" rowspan="2"
                                title="Accepted at Seat (Processed) = Under Process + Forwarded + VR Received + Final Decisions">
                                Accepted /<br>Processed</th>
                            <th class="px-3 py-3 align-middle border-r border-slate-200 text-sky-700 whitespace-nowrap" rowspan="2"
                                title="Accepted petitions currently in Received stage awaiting forwarding or final disposal">
                                Under<br>Process</th>
                            <th class="px-3 py-3 align-middle border-r border-slate-200 whitespace-nowrap" rowspan="2"
                                title="Petitions currently Forwarded for enquiry / verification">Forwarded<br>Petitions</th>
                            <th class="px-3 py-3 align-middle border-r border-slate-200 whitespace-nowrap" rowspan="2"
                                title="Verification Report (VR) Received at CPSP">VR<br>Received</th>
                            <th class="px-3 py-2 border-b border-slate-200 bg-indigo-50/50 text-indigo-900 whitespace-nowrap" colspan="11">Final Decisions
                            </th>
                            <th class="px-3 py-3 align-middle border-l-2 border-slate-300 bg-slate-100/80 text-slate-700 whitespace-nowrap" rowspan="2"
                                title="Duplicate / Linked Petitions (excluded from Active Total)">
                                Linked /<br>Duplicate</th>
                        </tr>
                        <tr class="bg-slate-50/90">
                            <th class="px-3 py-2 border-r border-slate-200 bg-indigo-50/40 text-indigo-900 whitespace-nowrap" title="Total Final Decisions Taken (Disposed)">
                                Final<br>Decisions</th>
                            <th class="min-w-[42px] px-2 py-2 border-r border-slate-200 whitespace-nowrap" title="VC — Vigilance Case">VC</th>
                            <th class="min-w-[42px] px-2 py-2 border-r border-slate-200 whitespace-nowrap" title="VE — Vigilance Enquiry">VE</th>
                            <th class="min-w-[42px] px-2 py-2 border-r border-slate-200 whitespace-nowrap" title="PE — Preliminary Enquiry">PE</th>
                            <th class="min-w-[42px] px-2 py-2 border-r border-slate-200 whitespace-nowrap" title="SC — Surprise Check">SC</th>
                            <th class="min-w-[42px] px-2 py-2 border-r border-slate-200 whitespace-nowrap" title="CV — Confidential Verification">CV</th>
                            <th class="min-w-[74px] px-2.5 py-2 border-r border-slate-200 whitespace-nowrap" title="Internal Vigilance Wing">Internal<br>Vigilance</th>
                            <th class="min-w-[50px] px-2 py-2 border-r border-slate-200 whitespace-nowrap" title="ICell — Intelligence Cell">ICell</th>
                            <th class="min-w-[58px] px-2 py-2 border-r border-slate-200 whitespace-nowrap" title="Closed (Petition Disposed)">Closed</th>
                            <th class="min-w-[66px] px-2.5 py-2 border-r border-slate-200 whitespace-nowrap" title="Sent to Government">Sent to<br>Govt</th>
                            <th class="min-w-[62px] px-2.5 py-2 whitespace-nowrap" title="Sent to SPC — State Police Chief">Sent to<br>SPC</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-slate-100">
                        @forelse($seats as $seat)
                            <tr class="hover:bg-indigo-50/25 transition-colors">
                                <td class="px-4 py-2.5 border-r border-slate-200 diagnostics-seat-col">
                                    <div class="font-bold text-slate-900 leading-snug">{{ $seat->seat_name }}</div>
                                    <div class="text-[11px] text-slate-500 leading-tight mt-0.5 truncate max-w-[170px]"
                                        title="{{ $seat->activeAssignment?->user?->name ?? 'Unassigned' }}">
                                        {{ $seat->activeAssignment?->user?->name ?? 'Unassigned' }}
                                    </div>
                                </td>

                                @foreach($diagnosticColumns as $col)
                                    @php $countVal = (int) ($seat->{$col['prop']} ?? 0); @endphp
                                    <td class="{{ $col['tdClass'] }}">
                                        @if($canDrillDown && $countVal > 0)
                                            <a href="{{ $buildDrillUrl(array_merge($col['params'], ['seat_id' => $seat->seat_id])) }}"
                                                class="inline-flex items-center justify-center min-w-[1.75rem] px-1.5 py-0.5 rounded-md transition-colors {{ $col['linkClass'] }}"
                                                title="View petitions ({{ $countVal }})">
                                                {{ $countVal }}
                                            </a>
                                        @else
                                            <span class="{{ $countVal === 0 ? 'text-slate-400 font-normal' : '' }}">{{ $countVal }}</span>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @empty
                            <tr>
                                <td colspan="19" class="text-center py-10 text-slate-500">
                                    No data found
                                </td>
                            </tr>
                        @endforelse
                    </tbody>

                    @if($seats->isNotEmpty())
                        <tfoot class="bg-indigo-50/90 border-t-2 border-indigo-200 font-bold text-indigo-950">
                            <tr>
                                <td class="px-4 py-3 text-right uppercase tracking-wider text-xs border-r border-indigo-200">Total</td>

                                @foreach($diagnosticColumns as $col)
                                    @php $totalVal = (int) $seats->sum($col['prop']); @endphp
                                    <td class="{{ $col['tfootClass'] }}">
                                        @if($canDrillDown && $totalVal > 0)
                                            <a href="{{ $buildDrillUrl($col['params']) }}"
                                                class="inline-flex items-center justify-center min-w-[1.75rem] px-1.5 py-0.5 rounded-md transition-colors {{ $col['linkClass'] }}"
                                                title="View all petitions ({{ $totalVal }})">
                                                {{ $totalVal }}
                                            </a>
                                        @else
                                            <span class="{{ $totalVal === 0 ? 'text-slate-400 font-semibold' : '' }}">{{ $totalVal }}</span>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        </tfoot>
                    @endif

                </table>
            </div>
        </div>

        <!-- Report Guide & Abbreviations Legend -->
        @php
            $abbreviations = [
                'VC' => 'Vigilance Case',
                'VE' => 'Vigilance Enquiry',
                'PE' => 'Preliminary Enquiry',
                'SC' => 'Surprise Check',
                'CV' => 'Confidential Verification',
                'ICell' => 'Intelligence Cell',
                'VR' => 'Verification Report',
                'SPC' => 'State Police Chief',
            ];
        @endphp
        <div class="bg-white border border-slate-200/90 rounded-2xl shadow-md overflow-hidden border-t-2 border-t-indigo-500">
            <div class="p-4 sm:p-5 space-y-4">
                <!-- Count Formula Section -->
                <div>
                    <div class="flex items-center gap-2 mb-2.5">
                        <div class="w-6 h-6 rounded-lg bg-indigo-50 border border-indigo-200/80 flex items-center justify-center text-indigo-600">
                            <i data-lucide="calculator" class="w-3.5 h-3.5"></i>
                        </div>
                        <h4 class="text-xs font-black text-slate-800 uppercase tracking-wider">Count Formula:</h4>
                    </div>
                    <div class="grid grid-cols-1 lg:grid-cols-3 gap-2.5 text-xs">
                        <div class="flex items-center gap-2.5 px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200/80 text-slate-700">
                            <span class="w-2 h-2 rounded-full bg-indigo-500 shrink-0"></span>
                            <span><strong class="text-slate-900">Total Petitions</strong> = Inward Petitions Pending + Accepted / Processed</span>
                        </div>
                        <div class="flex items-center gap-2.5 px-3.5 py-2.5 rounded-xl bg-sky-50/70 border border-sky-200/80 text-slate-700">
                            <span class="w-2 h-2 rounded-full bg-sky-500 shrink-0"></span>
                            <span><strong class="text-slate-900">Accepted / Processed</strong> = Under Process + Forwarded + VR Received + Final Decisions</span>
                        </div>
                        <div class="flex items-center gap-2.5 px-3.5 py-2.5 rounded-xl bg-amber-50/60 border border-amber-200/80 text-slate-700">
                            <span class="w-2 h-2 rounded-full bg-amber-500 shrink-0"></span>
                            <span><strong class="text-slate-900">Linked / Duplicate Petitions</strong> are excluded from Active Total and shown separately</span>
                        </div>
                    </div>
                </div>

                <!-- Abbreviations Section -->
                <div class="pt-3.5 border-t border-slate-200/80">
                    <div class="flex items-center gap-2 mb-2.5">
                        <div class="w-6 h-6 rounded-lg bg-teal-50 border border-teal-200/80 flex items-center justify-center text-teal-600">
                            <i data-lucide="book-open" class="w-3.5 h-3.5"></i>
                        </div>
                        <h4 class="text-xs font-black text-slate-800 uppercase tracking-wider">Abbreviations</h4>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        @foreach($abbreviations as $code => $fullLabel)
                            <div class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-xl bg-slate-50 border border-slate-200/80 text-xs">
                                <span class="px-1.5 py-0.5 rounded-md bg-indigo-50 text-indigo-700 font-extrabold text-[11px] tracking-wide border border-indigo-200/60">{{ $code }}</span>
                                <span class="font-medium text-slate-700">{{ $fullLabel }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>


    </div>

    <style>
        @media print {
            body {
                visibility: hidden;
            }

            main,
            .space-y-6 {
                visibility: visible;
                position: absolute;
                width: 100%;
                top: 0;
                left: 0;
            }

            .print-hide {
                display: none !important;
            }

            .print-block {
                display: block !important;
            }

            table,
            th,
            td {
                border: 1px solid #ccc;
                border-collapse: collapse;
            }
        }
    </style>

@endsection