{{--
    The QR code, institute seal and head's signature pinned to the bottom of
    every certificate, in the current app locale.

    @var \App\Models\TransferCertificate|\App\Models\StudentCertificate $certificate
--}}
@php
    use App\Models\SchoolSetting;
    use App\Support\PdfImage;

    $t = fn (string $bengali, string $english): string => app()->getLocale() === 'en' ? $english : $bengali;
    $sealSrc = PdfImage::path(SchoolSetting::get('school_seal'));
    $signatureSrc = PdfImage::path(SchoolSetting::get('principal_signature'));
    $shortVerifyLink = preg_replace('#^https?://#', '', route('verify'));
@endphp
<htmlpagefooter name="certificateFooter">
    <table class="footer">
        <tr>
            <td>
                <barcode code="{{ $certificate->verificationUrl() }}" type="QR" error="M" size="0.6" disableborder="1" /><br>
                <span class="qr-caption">{{ $t('স্ক্যান করে যাচাই করুন', 'Scan to verify') }}</span><br>
                <span class="qr-link">{{ $shortVerifyLink }}</span><br>
                <span class="qr-code">{{ $t('কোড', 'Code') }}: {{ $certificate->formattedVerificationCode() }}</span>
            </td>
            <td style="text-align: center;">
                @if ($sealSrc)
                    <img src="{{ $sealSrc }}" alt="Seal" width="50px"><br><br>
                @else
                    <br><br>
                @endif
                {{ $t('প্রতিষ্ঠানের সীল', 'Institute Seal') }}
            </td>
            <td style="text-align: center;">
                @if ($signatureSrc)
                    <img src="{{ $signatureSrc }}" alt="Signature" width="80px"><br><br>
                @else
                    <br><br>
                @endif
                {{ $t(SchoolSetting::headSignatoryTitle().'-এর স্বাক্ষর', 'Signature of the '.SchoolSetting::headSignatoryTitle()) }}
            </td>
        </tr>
    </table>
</htmlpagefooter>
