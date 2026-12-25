{{-- The school's letterhead on top of every certificate. --}}
@php
    use App\Models\SchoolSetting;
    use App\Support\PdfImage;

    $logoSrc = PdfImage::path(SchoolSetting::get('school_logo'));
    $schoolEiinLine = SchoolSetting::eiinLine();
    $schoolAddress = SchoolSetting::schoolAddress();
@endphp
<div class="header">
    @if ($logoSrc)
        <img class="logo" src="{{ $logoSrc }}"><br>
    @endif
    <div class="school-name">{{ SchoolSetting::schoolName() }}</div>
    @if ($schoolEiinLine)
        <div class="school-meta">{{ $schoolEiinLine }}</div>
    @endif
    @if ($schoolAddress)
        <div class="school-meta">{{ $schoolAddress }}</div>
    @endif
</div>
