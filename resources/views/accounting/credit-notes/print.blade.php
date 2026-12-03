<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Credit Note - {{ $creditNote->credit_note_number }}</title>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            color: #212529;
            margin: 0;
            padding: 24px;
            background: #f8f9fa;
        }
        .sheet {
            max-width: 780px;
            margin: 0 auto;
            background: #fff;
            padding: 32px;
            border: 1px solid #dee2e6;
            border-radius: 6px;
        }
        .header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            border-bottom: 2px solid #011b33;
            padding-bottom: 16px;
            margin-bottom: 24px;
        }
        .title {
            font-size: 22px;
            font-weight: 700;
            color: #011b33;
            margin: 0;
        }
        .meta {
            text-align: right;
            font-size: 13px;
        }
        .grid {
            display: flex;
            justify-content: space-between;
            gap: 24px;
            margin-bottom: 24px;
        }
        .box {
            flex: 1;
            background: #f8f9fa;
            padding: 14px;
            border-radius: 4px;
            font-size: 13px;
        }
        .box h4 {
            margin: 0 0 8px 0;
            font-size: 12px;
            text-transform: uppercase;
            color: #6c757d;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 24px;
        }
        th, td {
            padding: 10px 12px;
            border-bottom: 1px solid #dee2e6;
            text-align: left;
            font-size: 13px;
        }
        th {
            background: #f1f3f5;
            font-weight: 600;
        }
        .text-right {
            text-align: right;
        }
        .amount-total {
            font-size: 18px;
            font-weight: 700;
            color: #c92a2a;
        }
        .audit-trail {
            display: flex;
            justify-content: space-between;
            gap: 16px;
            margin-top: 32px;
            padding-top: 16px;
            border-top: 1px dashed #ced4da;
            font-size: 12px;
            color: #495057;
        }
        .actions {
            max-width: 780px;
            margin: 0 auto 16px auto;
            text-align: right;
        }
        .btn {
            display: inline-block;
            padding: 8px 16px;
            background: #011b33;
            color: #fff;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            text-decoration: none;
            font-size: 13px;
        }
        @media print {
            body {
                background: #fff;
                padding: 0;
            }
            .sheet {
                border: none;
                padding: 0;
            }
            .no-print {
                display: none;
            }
        }
    </style>
</head>
<body>
    @php
        $patientUser = $creditNote->patient?->user;
        $patientName = $patientUser
            ? trim($patientUser->surname . ' ' . $patientUser->firstname . ($patientUser->othername ? ' ' . $patientUser->othername : ''))
            : 'N/A';

        $formatStaff = function ($user) {
            if (!$user) {
                return 'N/A';
            }

            return trim($user->surname . ' ' . $user->firstname . ($user->othername ? ' ' . $user->othername : ''));
        };
    @endphp

    <div class="actions no-print">
        <button type="button" class="btn" onclick="window.print()">Print Credit Note</button>
    </div>

    <div class="sheet">
        <div class="header">
            <div>
                <h1 class="title">CREDIT NOTE</h1>
                <div style="font-size: 13px; color: #6c757d;">{{ appsettings('site_name') ?? config('app.name') }}</div>
            </div>
            <div class="meta">
                <div><strong>Number:</strong> {{ $creditNote->credit_note_number }}</div>
                <div><strong>Date:</strong> {{ $creditNote->created_at?->format('F d, Y') }}</div>
                <div><strong>Status:</strong> {{ $creditNote->status_label }}</div>
            </div>
        </div>

        <div class="grid">
            <div class="box">
                <h4>Patient Details</h4>
                <div><strong>{{ $patientName !== '' ? $patientName : 'N/A' }}</strong></div>
                <div>File No / MRN: {{ $creditNote->patient->file_no ?? 'N/A' }}</div>
                @if($creditNote->patient?->phone_no)
                    <div>Phone: {{ $creditNote->patient->phone_no }}</div>
                @endif
            </div>
            <div class="box">
                <h4>Payment & Refund Reference</h4>
                @if($creditNote->originalPayment)
                    <div><strong>Original Payment:</strong> {{ $creditNote->originalPayment->reference_no ?? 'PAY-' . $creditNote->originalPayment->id }}</div>
                    <div><strong>Original Amount:</strong> ₦{{ number_format((float) ($creditNote->originalPayment->total ?? 0), 2) }}</div>
                @else
                    <div><strong>Original Payment:</strong> N/A</div>
                @endif
                @if($creditNote->refund_method_label)
                    <div><strong>Refund Method:</strong> {{ $creditNote->refund_method_label }}</div>
                @endif
                @if($creditNote->bank)
                    <div><strong>Bank:</strong> {{ $creditNote->bank->name }}</div>
                @endif
            </div>
        </div>

        <table>
            <thead>
                <tr>
                    <th>Description / Reason</th>
                    <th class="text-right">Credit Amount</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>{{ $creditNote->reason }}</td>
                    <td class="text-right amount-total">₦{{ number_format((float) $creditNote->amount, 2) }}</td>
                </tr>
            </tbody>
        </table>

        @if($creditNote->status === 'void' && $creditNote->void_reason)
            <div class="box" style="background: #fff5f5; border: 1px solid #ffc9c9;">
                <h4>Void Reason</h4>
                <div>{{ $creditNote->void_reason }}</div>
            </div>
        @endif

        <div class="audit-trail">
            <div>
                <strong>Prepared By:</strong><br>
                {{ $formatStaff($creditNote->createdBy) }}
            </div>
            <div>
                <strong>Approved By:</strong><br>
                {{ $formatStaff($creditNote->approvedBy) }}
            </div>
            <div>
                <strong>Processed By:</strong><br>
                {{ $formatStaff($creditNote->processedBy) }}
            </div>
        </div>
    </div>
</body>
</html>
