@php
    use App\Actions\StudentCertificates\BuildStudentCertificatePdfAction;
    use App\Filament\Resources\StudentCertificates\Actions\CertificateActions;

    /** @var \Illuminate\Support\Collection<int, \App\Models\StudentCertificate> $certificates */
@endphp
<div class="divide-y divide-gray-200 dark:divide-white/10">
    @foreach ($certificates as $certificate)
        <div class="flex flex-wrap items-center justify-between gap-3 py-3 text-xs sm:text-sm">
            <div>
                <div class="font-semibold text-gray-950 dark:text-white">{{ $certificate->certificate_no }}</div>
                <div class="text-gray-500 dark:text-gray-400">
                    {{ $certificate->type->getLabel() }} · {{ $certificate->issue_date->format('d/m/Y') }}
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <x-filament::badge :color="$certificate->status->getColor()">{{ $certificate->status->getLabel() }}</x-filament::badge>
                @foreach (BuildStudentCertificatePdfAction::LANGUAGES as $language => $name)
                    <x-filament::link :href="CertificateActions::pdfUrl($certificate, $language)" target="_blank">View ({{ $name }})</x-filament::link>
                @endforeach
            </div>
        </div>
    @endforeach
</div>
