<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">
<head>
    <meta http-equiv="Content-type" content="text/html;charset=utf-8" />
    <style>
        table { border-collapse: collapse; width: 100%; border: 1pt solid #000; }
        th { background-color: #cbd5e1; font-weight: bold; border: 1pt solid #000; padding: 10px 5px; font-size: 11pt; font-family: Arial, sans-serif; text-align: center; vertical-align: middle; }
        td { border: 1pt solid #cbd5e1; padding: 8px 5px; vertical-align: middle; font-size: 10pt; font-family: Arial, sans-serif; text-align: center; }
        .header-title { font-size: 16pt; font-weight: bold; text-align: center; font-family: Arial, sans-serif; }
        .sub-title { font-size: 10pt; font-style: italic; text-align: center; color: #475569; font-family: Arial, sans-serif; }
        .bold { font-weight: bold; }
        @page {
            margin: 0.5in;
            mso-header-margin: 0.5in;
            mso-footer-margin: 0.5in;
            mso-page-orientation: landscape;
        }
    </style>
</head>
<body>
    <table>
        <tr><td colspan="19" class="header-title" style="border:none;">{{ $mainHeading }}</td></tr>
        @if(!empty($subHeading))
            <tr><td colspan="19" class="sub-title" style="border:none;">{{ $subHeading }}</td></tr>
        @endif
        <tr><td colspan="19" style="border:none; height:10px;"></td></tr>
        
        <colgroup>
            <col style="width: 150pt;"> <!-- Seat -->
            <col style="width: 60pt;"> <!-- Total Petitions -->
            <col style="width: 60pt;"> <!-- Inward Pending -->
            <col style="width: 60pt;"> <!-- Processed Petitions -->
            <col style="width: 60pt;"> <!-- Under Process -->
            <col style="width: 60pt;"> <!-- Forwarded Petitions -->
            <col style="width: 60pt;"> <!-- VR Received -->
            <col style="width: 60pt;"> <!-- Total Decisions -->
            <col style="width: 40pt;"> <!-- VC -->
            <col style="width: 40pt;"> <!-- VE -->
            <col style="width: 40pt;"> <!-- PE -->
            <col style="width: 40pt;"> <!-- SC -->
            <col style="width: 40pt;"> <!-- CV -->
            <col style="width: 45pt;"> <!-- Internal Vigilance -->
            <col style="width: 40pt;"> <!-- ICell -->
            <col style="width: 50pt;"> <!-- Closed -->
            <col style="width: 60pt;"> <!-- Sent Govt -->
            <col style="width: 60pt;"> <!-- Sent to SPC -->
            <col style="width: 60pt;"> <!-- Linked / Duplicate -->
        </colgroup>
        <thead>
            <tr>
                <th rowspan="2">Seat</th>
                <th rowspan="2">Total Petitions</th>
                <th rowspan="2">Inward Pending</th>
                <th rowspan="2">Accepted / Processed</th>
                <th rowspan="2">Under Process</th>
                <th rowspan="2">Forwarded Petitions</th>
                <th rowspan="2">Verification Reports Received</th>
                <th colspan="11">Final Decisions</th>
                <th rowspan="2">Linked / Duplicate</th>
            </tr>
            <tr>
                <th>Total</th>
                <th>VC</th>
                <th>VE</th>
                <th>PE</th>
                <th>SC</th>
                <th>CV</th>
                <th>Internal Vigilance</th>
                <th>ICell</th>
                <th>Closed</th>
                <th>Sent Govt</th>
                <th>Sent to SPC</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($seats as $seat)
                <tr>
                    <td class="text-left"><span class="bold">{{ $seat->seat_name }}</span></td>
                    <td>{{ $seat->petitions_all_count }}</td>
                    <td>{{ $seat->inward_pending_count }}</td>
                    <td>{{ $seat->petitions_processed_count }}</td>
                    <td>{{ $seat->petitions_received_count ?? 0 }}</td>
                    <td>{{ $seat->forwardings_out_count }}</td>
                    <td>{{ $seat->vr_received_count }}</td>
                    <td class="bold">{{ $seat->decisions_made_count }}</td>
                    <td>{{ $seat->decisions_vc_count }}</td>
                    <td>{{ $seat->decisions_ve_count }}</td>
                    <td>{{ $seat->decisions_pe_count }}</td>
                    <td>{{ $seat->decisions_sc_count }}</td>
                    <td>{{ $seat->decisions_cv_count }}</td>
                    <td>{{ $seat->decisions_internal_vigilance_count }}</td>
                    <td>{{ $seat->decisions_icell_count }}</td>
                    <td>{{ $seat->decisions_closed_count }}</td>
                    <td>{{ $seat->decisions_sent_count }}</td>
                    <td>{{ $seat->decisions_sent_to_spc_count }}</td>
                    <td>{{ $seat->duplicates_count ?? 0 }}</td>
                </tr>
            @endforeach

            @if ($seats->isNotEmpty())
                <tr class="bold" style="background-color: #f1f5f9;">
                    <td class="text-left">TOTAL</td>
                    <td>{{ $seats->sum('petitions_all_count') }}</td>
                    <td>{{ $seats->sum('inward_pending_count') }}</td>
                    <td>{{ $seats->sum('petitions_processed_count') }}</td>
                    <td>{{ $seats->sum('petitions_received_count') }}</td>
                    <td>{{ $seats->sum('forwardings_out_count') }}</td>
                    <td>{{ $seats->sum('vr_received_count') }}</td>
                    <td>{{ $seats->sum('decisions_made_count') }}</td>
                    <td>{{ $seats->sum('decisions_vc_count') }}</td>
                    <td>{{ $seats->sum('decisions_ve_count') }}</td>
                    <td>{{ $seats->sum('decisions_pe_count') }}</td>
                    <td>{{ $seats->sum('decisions_sc_count') }}</td>
                    <td>{{ $seats->sum('decisions_cv_count') }}</td>
                    <td>{{ $seats->sum('decisions_internal_vigilance_count') }}</td>
                    <td>{{ $seats->sum('decisions_icell_count') }}</td>
                    <td>{{ $seats->sum('decisions_closed_count') }}</td>
                    <td>{{ $seats->sum('decisions_sent_count') }}</td>
                    <td>{{ $seats->sum('decisions_sent_to_spc_count') }}</td>
                    <td>{{ $seats->sum('duplicates_count') }}</td>
                </tr>
            @endif
        </tbody>
    </table>
    <div style="margin-top: 10px; font-size: 8.5pt; color: #334155; font-family: Arial, sans-serif;">
        <strong>Summary:</strong> Active Petitions: {{ $seats->sum('petitions_all_count') }} | Linked / Duplicates: {{ $seats->sum('duplicates_count') }} | Total Incl. Duplicates: {{ $seats->sum('petitions_all_count') + $seats->sum('duplicates_count') }}
        &nbsp;|&nbsp; <strong>Note:</strong> Total Petitions = Inward Pending + Accepted / Processed | Accepted / Processed = Under Process + Forwarded + VR Received + Final Decisions | Linked / Duplicate petitions are excluded from Active Total.
        &nbsp;|&nbsp; <strong>Abbreviations:</strong> VC: Vigilance Case, VE: Vigilance Enquiry, PE: Preliminary Enquiry, SC: Surprise Check, CV: Confidential Verification, ICell: Intelligence Cell, VR: Verification Report, SPC: State Police Chief.
    </div>
    <div style="margin-top: 8px; font-size: 8pt; text-align: right; font-family: Arial, sans-serif;">Generated by CPSP System on {{ now()->format('Y-m-d H:i:s') }}</div>
</body>
</html>
