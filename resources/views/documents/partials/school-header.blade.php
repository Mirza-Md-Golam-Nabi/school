{{-- School name, EIIN and address centred above a rule - shared by the student list and profile PDFs; pair with school-header-styles. --}}
@php
    use App\Models\SchoolSetting;

    $schoolEstablishedYear = SchoolSetting::get('school_established_year', '');
    $schoolEiinLine = SchoolSetting::eiinLine();
    $schoolAddressLine = collect([
        SchoolSetting::get('school_address', ''),
        $schoolEstablishedYear ? "Established: {$schoolEstablishedYear}" : null,
    ])->filter()->implode(' | ');
@endphp
<div class="header">
    <div class="school-name">{{ SchoolSetting::get('school_name', '') }}</div>
    @if ($schoolEiinLine)
        <div class="school-address">{{ $schoolEiinLine }}</div>
    @endif
    @if ($schoolAddressLine)
        <div class="school-address">{{ $schoolAddressLine }}</div>
    @endif
</div>
