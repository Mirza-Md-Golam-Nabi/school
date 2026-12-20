{{--
    The signature row of the tabulation sheet and exam report footers: class teacher(s), institute seal, school head.

    $exam: the sheet's exam
    $section: the section the sheet is limited to, if any (App\Models\Section)
--}}
@php
    use App\Models\SchoolSetting;
    use App\Support\ClassTeacherSignatures;
    use App\Support\PdfImage;

    $teacherSignatures = ClassTeacherSignatures::forSheet($exam, $section ?? null);
    $hasSectionLabels = collect($teacherSignatures)->contains(fn (array $signature): bool => $signature['label'] !== null);
    $signatureCellStyle = 'width: ' . round(100 / (count($teacherSignatures) + 2), 2) . '%;';
    $sealSrc = PdfImage::path(SchoolSetting::get('school_seal'));
    $signatureSrc = PdfImage::path(SchoolSetting::get('principal_signature'));
@endphp
<table class="signatures">
    <tr>
        @foreach ($teacherSignatures as $teacherSignature)
            <td style="{{ $signatureCellStyle }}">
                @if ($teacherSignature['path'])
                    <img src="{{ $teacherSignature['path'] }}" alt="Class Teacher Signature" width="80px"><br><br>
                @else
                    <br><br><br>
                @endif
                Class Teacher
                @if ($teacherSignature['label'])
                    <br>{{ $teacherSignature['label'] }}
                @endif
            </td>
        @endforeach
        <td style="{{ $signatureCellStyle }}">
            @if ($sealSrc)
                <img src="{{ $sealSrc }}" alt="Seal" width="50px"><br><br>
            @else
                <br><br>
            @endif
            Institute Seal
            {{-- Keeps the names on one line beside the class teachers' section names. --}}
            @if ($hasSectionLabels)
                <br>&nbsp;
            @endif
        </td>
        <td style="{{ $signatureCellStyle }}">
            @if ($signatureSrc)
                <img src="{{ $signatureSrc }}" alt="Signature" width="80px"><br><br>
            @else
                <br><br>
            @endif
            {{ SchoolSetting::headSignatoryTitle() }}
            @if ($hasSectionLabels)
                <br>&nbsp;
            @endif
        </td>
    </tr>
</table>
