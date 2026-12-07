{{-- The specialist referral letter (A4), the same page the reception workbench builds in the browser.
     Fed by SpecialistReferralController@getReferralDetail: $referral and $hospital. --}}
@php
    $internal = ($referral['referral_type'] ?? '') === 'internal';
    $today = now()->format('j F Y');
    $refNo = 'REF-' . str_pad((string) ($referral['id'] ?? ''), 5, '0', STR_PAD_LEFT);
    $title = $internal ? 'Specialist Referral Slip / Order' : 'Specialist Referral Letter';
    $urgency = $referral['urgency'] ?? 'routine';
    $contacts = array_filter([$hospital['phones'] ?? '', $hospital['email'] ?? '']);
    $dash = fn ($v) => ($v === null || $v === '') ? '—' : $v;
@endphp
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>{{ $title }} - {{ $referral['patient_name'] ?? 'Patient' }}</title>
<style>
@page { size: A4 portrait; margin: 15mm; }
* { box-sizing: border-box; }
body { font-family: "Times New Roman", Times, serif; color: #111; background: #fff; margin: 0; padding: 0; font-size: 11pt; line-height: 1.5; }
.referral-letter { max-width: 100%; margin: 0 auto; }
.letter-header { text-align: center; border-bottom: 2px solid #222; padding-bottom: 8px; margin-bottom: 16px; }
.letter-header img { max-height: 55px; margin-bottom: 4px; }
.letter-header h2 { margin: 0; font-size: 16pt; font-weight: bold; text-transform: uppercase; color: #111; }
.letter-header p { margin: 2px 0; font-size: 9.5pt; color: #444; }
.letter-title { text-align: center; font-size: 13pt; font-weight: bold; text-decoration: underline; margin: 12px 0; text-transform: uppercase; letter-spacing: 0.5px; }
.letter-meta { display: flex; justify-content: space-between; margin-bottom: 12px; font-size: 9.5pt; }
.urgency-stamp { display: inline-block; padding: 2px 10px; font-weight: bold; font-size: 10pt; border: 2px solid; border-radius: 4px; text-transform: uppercase; }
.urgency-emergency { color: #dc3545; border-color: #dc3545; }
.urgency-urgent { color: #d97706; border-color: #d97706; }
.urgency-routine { color: #4b5563; border-color: #4b5563; }
.patient-info-table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
.patient-info-table td { padding: 4px 8px; border: 1px solid #999; font-size: 10pt; }
.patient-info-table td.label-cell { font-weight: bold; width: 25%; background: #f3f4f6; }
.letter-body { margin-bottom: 16px; }
.letter-body p { margin: 0 0 8px 0; text-align: justify; }
.letter-signature { margin-top: 30px; }
.letter-signature .sig-line { border-top: 1px solid #333; width: 220px; margin-top: 35px; padding-top: 5px; font-size: 9.5pt; }
.letter-footer { margin-top: 25px; padding-top: 8px; border-top: 1px solid #bbb; font-size: 8pt; color: #666; text-align: center; }
</style>
</head>
<body>
<div class="referral-letter">
    <div class="letter-header">
        @if(!empty($hospital['logo']))<img src="{{ $hospital['logo'] }}" alt="Logo"><br>@endif
        <h2>{{ $hospital['name'] ?? 'Hospital' }}</h2>
        @if(!empty($hospital['address']))<p>{{ $hospital['address'] }}</p>@endif
        @if(count($contacts))<p>{{ implode(' | ', $contacts) }}</p>@endif
    </div>

    <div class="letter-title">{{ $title }}</div>

    <div class="letter-meta">
        <div><strong>Date:</strong> {{ $today }}</div>
        <div><strong>Type:</strong> {{ $internal ? 'Internal Referral' : 'External Referral' }}</div>
        <div><strong>Ref #:</strong> {{ $refNo }}</div>
    </div>

    @if($urgency && $urgency !== 'routine')
        <div style="text-align:right; margin-bottom:10px;"><span class="urgency-stamp urgency-{{ $urgency }}">{{ $urgency }}</span></div>
    @endif

    <div class="letter-body">
        <p><strong>To:</strong><br>
        @if($internal)
            @if(!empty($referral['target_doctor']))Dr. {{ $referral['target_doctor'] }}<br>@endif
            @if(!empty($referral['target_clinic'])){{ $referral['target_clinic'] }} (Specialty Clinic)<br>@endif
            {{ $hospital['name'] ?? 'This Facility' }}
        @else
            @if(!empty($referral['external_doctor_name'])){{ $referral['external_doctor_name'] }}<br>@endif
            {{ $referral['external_facility_name'] ?: 'The Receiving Doctor / Facility' }}<br>
            @if(!empty($referral['external_facility_address'])){{ $referral['external_facility_address'] }}<br>@endif
            @if(!empty($referral['external_facility_phone']))Tel: {{ $referral['external_facility_phone'] }}@endif
        @endif
        </p>

        <table class="patient-info-table">
            <tr><td class="label-cell">Patient Name</td><td>{{ $dash($referral['patient_name'] ?? null) }}</td><td class="label-cell">File No</td><td>{{ $dash($referral['patient_file_no'] ?? null) }}</td></tr>
            <tr><td class="label-cell">Gender</td><td>{{ $dash($referral['patient_gender'] ?? null) }}</td><td class="label-cell">Date of Birth</td><td>{{ $dash($referral['patient_dob'] ?? null) }}</td></tr>
            <tr><td class="label-cell">HMO / Insurance</td><td colspan="3">{{ $dash($referral['patient_hmo'] ?? null) }}</td></tr>
        </table>

        <p>Dear Colleague,</p>
        @if($internal)
            <p>I am referring the above-named patient to your specialty clinic for further evaluation and specialist management.</p>
        @else
            <p>I am writing to refer the above-named patient to your facility for specialist evaluation and management.</p>
        @endif

        @if(!empty($referral['provisional_diagnosis']))<p><strong>Provisional Diagnosis:</strong> {{ $referral['provisional_diagnosis'] }}</p>@endif
        @if(!empty($referral['clinical_summary']))<p><strong>Clinical Summary:</strong><br>{{ $referral['clinical_summary'] }}</p>@endif
        <p><strong>Reason for Referral:</strong><br>{{ $referral['reason'] ?: 'N/A' }}</p>

        <p>Kindly evaluate and manage as appropriate. I would appreciate feedback on the patient's progress and management plan.</p>
        <p>Thank you for your kind attention.</p>
    </div>

    <div class="letter-signature">
        <p>Yours faithfully,</p>
        <div class="sig-line">
            <strong>{{ $referral['referring_doctor'] ?: 'Referring Doctor' }}</strong><br>
            {{ $referral['referring_clinic'] ?? '' }}<br>
            {{ $hospital['name'] ?? '' }}
        </div>
    </div>

    <div class="letter-footer">This referral document was generated electronically by {{ $hospital['name'] ?? 'the hospital' }} on {{ $today }}. Ref #{{ $refNo }}</div>
</div>
</body>
</html>
