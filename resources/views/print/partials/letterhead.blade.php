{{-- The hospital's letterhead for printed pages: only what Hospital Config holds, nothing invented.
     Laid out with a table so that both Chromium and the PHP PDF writer draw it the same. --}}
@php $site = appsettings(); @endphp
<table class="letterhead">
    <tr>
        @if(!empty($site->logo))<td class="logo"><img src="data:image/jpeg;base64,{{ $site->logo }}" alt=""></td>@endif
        <td>
            <div class="hospital">{{ $site->site_name }}</div>
            <div class="contact">{{ implode('  ·  ', array_filter([$site->contact_address, $site->contact_phones, $site->contact_emails])) }}</div>
        </td>
    </tr>
</table>
