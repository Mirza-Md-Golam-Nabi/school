@php
    /**
     * One compact admit card (no routine): the school header with the QR code
     * and photo on the right, the "Admit Card" pill with the exam's name, the
     * student details in two columns and the head signatory on the right.
     * As wide as an A4 page, so three fit on one page. Shared by the
     * single-card PDF and the class sheet.
     *
     * The title and student details are in the card's student_info_language.
     *
     * @var \App\Models\AdmitCard $admitCard
     * @var \App\Support\AdmitCardBranding $branding
     */
    use App\Models\SchoolSetting;
    use App\Support\AdmitCardBranding;
    use App\Support\BengaliNumber;
    use App\Support\DocumentLocale;

    $student = $admitCard->student;
    $exam = $admitCard->exam;
    $photoSrc = AdmitCardBranding::imagePath($student->photo);

    $info = DocumentLocale::using($admitCard->student_info_language, fn (): array => [
        'title' => __('Admit Card'),
        'photo' => __('Photo'),
        'examName' => $exam->examType?->name.' ('.BengaliNumber::localize($exam->session_label).')',
        'leftDetails' => collect([
            ['label' => __('Name'), 'value' => $student->user?->name, 'isName' => true],
            ['label' => __('Class'), 'value' => $student->class?->display_name],
            ['label' => __('Roll No'), 'value' => BengaliNumber::localize(sprintf('%02d', $student->roll_no))],
            ['label' => __('Group'), 'value' => $student->group?->display_name],
        ])->filter(fn (array $detail): bool => filled($detail['value']))->values(),
        'rightDetails' => collect([
            ['label' => __('Section'), 'value' => $student->section?->name],
            ['label' => __('Student ID'), 'value' => BengaliNumber::localize($student->idCardNumber())],
            ['label' => __('Session'), 'value' => BengaliNumber::localize((string) $student->session_label)],
            ['label' => __('Registration No'), 'value' => BengaliNumber::localize((string) $student->registration_no), 'alwaysShown' => true],
            ['label' => __('Mobile No'), 'value' => BengaliNumber::localize((string) $student->guardian_phone)],
        ])->filter(fn (array $detail): bool => ($detail['alwaysShown'] ?? false) || filled($detail['value']))->values(),
        'headSignatoryTitle' => SchoolSetting::headSignatoryTitle(),
    ]);

    /** Height of the details area - with it the whole card is 87mm tall, as admit-card-compact-sheet expects. */
    $bodyHeightMm = 33.5;
@endphp

<div class="acc-frame">
    <div class="acc-card">
        <table class="acc-head">
            <tr>
                <td class="acc-logo-cell">
                    @if ($branding->logoSrc)
                        <img src="{{ $branding->logoSrc }}" alt="Logo" width="62" height="62" style="width: 62px; height: 62px;">
                    @endif
                </td>
                <td>
                    <div class="acc-school-name">{{ $branding->schoolName }}</div>
                    @if ($branding->addressLine)
                        <div class="acc-school-line">{{ $branding->addressLine }}</div>
                    @endif
                    @if ($branding->eiinLine)
                        <div class="acc-school-band">{{ $branding->eiinLine }}</div>
                    @endif
                </td>
                <td class="acc-qr-cell">
                    @include('documents.partials.admit-card-qr', ['admitCard' => $admitCard, 'size' => 0.7, 'captionSize' => '7px'])
                </td>
                <td class="acc-photo-cell">
                    @if ($photoSrc)
                        <img class="acc-photo" src="{{ $photoSrc }}" alt="Photo" width="72" height="86" style="width: 72px; height: 86px;">
                    @else
                        {{-- A table cell, not a div: mPDF ignores a div's size inside a table. --}}
                        <table class="acc-photo-placeholder" align="center">
                            <tr>
                                <td style="width: 72px; height: 86px;">{{ $info['photo'] }}</td>
                            </tr>
                        </table>
                    @endif
                </td>
            </tr>
        </table>

        {{-- Plain divs, not a table cell: mPDF rounds corners only outside tables. --}}
        <div class="acc-title">
            <div class="acc-pill">{{ $info['title'] }}</div>
            <div class="acc-exam-name">{{ $info['examName'] }}</div>
        </div>

        <table class="acc-body">
            <tr>
                @foreach ([$info['leftDetails'], $info['rightDetails']] as $details)
                    {{-- A fixed height, so every card is equally tall however many details it has. --}}
                    <td class="acc-col" style="width: {{ $loop->first ? '42%' : '36%' }}; height: {{ $bodyHeightMm }}mm;">
                        <table class="acc-info">
                            @foreach ($details as $detail)
                                <tr>
                                    <td class="acc-label">{{ $detail['label'] }}</td>
                                    <td class="acc-colon">:</td>
                                    <td class="acc-value" @if ($detail['isName'] ?? false) style="text-transform: uppercase;" @endif>{{ $detail['value'] }}</td>
                                </tr>
                            @endforeach
                        </table>
                    </td>
                @endforeach
                <td class="acc-sign-cell">
                    @if ($branding->signatureSrc)
                        <img src="{{ $branding->signatureSrc }}" alt="Signature" width="80" height="30" style="width: 80px; height: 30px;"><br>
                    @endif
                    <div class="acc-sign-line">{{ $info['headSignatoryTitle'] }}</div>
                </td>
            </tr>
        </table>

        <div class="acc-footer">
            @if ($branding->footerText)
                {{ $branding->footerText }} |
            @endif
            Powered by: {{ config('central.platform_name') }}
        </div>
    </div>
</div>
