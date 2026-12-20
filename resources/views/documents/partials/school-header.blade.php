{{--
    School name, EIIN and address centred above a rule; pair with school-header-styles or the document's own .header styles.
    Pass $logoSheet (App\Enums\LogoSheet) to print the institute's logo where Institute Settings puts it for that sheet.
--}}
@php
    use App\Enums\MarksheetLogoPosition;
    use App\Models\SchoolSetting;

    $schoolEstablishedYear = SchoolSetting::get('school_established_year', '');
    $schoolEiinLine = SchoolSetting::eiinLine();
    $schoolAddressLine = collect([
        SchoolSetting::get('school_address', ''),
        $schoolEstablishedYear ? "Established: {$schoolEstablishedYear}" : null,
    ])->filter()->implode(' | ');

    $logoSrc = isset($logoSheet) ? $logoSheet->logoPath() : null;
    $isLogoOnLeft = $logoSrc && $logoSheet->logoPosition() === MarksheetLogoPosition::Left;
@endphp
<div class="header">
    {{-- The side cells are equally wide, so the name stays centred on the page beside the logo. --}}
    @if ($isLogoOnLeft)
        <table style="width: 100%; border-collapse: collapse;">
            <tr>
                <td style="width: 34mm; text-align: center; vertical-align: middle; padding: 0;">
                    <img src="{{ $logoSrc }}" alt="Logo" style="max-height: 55px; max-width: 32mm;">
                </td>
                <td style="text-align: center; vertical-align: middle; padding: 0;">
    @elseif ($logoSrc)
        <img src="{{ $logoSrc }}" alt="Logo" style="height: 50px;">
    @endif
    <div class="school-name">{{ SchoolSetting::get('school_name', '') }}</div>
    @if ($schoolEiinLine)
        <div class="school-address">{{ $schoolEiinLine }}</div>
    @endif
    @if ($schoolAddressLine)
        <div class="school-address">{{ $schoolAddressLine }}</div>
    @endif
    @if ($isLogoOnLeft)
                </td>
                <td style="width: 34mm; padding: 0;"></td>
            </tr>
        </table>
    @endif
</div>
