@php
    use App\Support\BengaliNumber;

    /** @var \App\Models\TransferCertificate|null $certificate */
    $student = $certificate?->student;
    $formatDate = fn ($date): ?string => $date ? BengaliNumber::convert($date->format('d/m/Y')) : null;

    $details = $certificate ? collect([
        ['TC নং', $certificate->tc_no],
        ['শিক্ষার্থীর নাম', $student?->name_bn ?: $student?->user?->name],
        ['পিতার নাম', $student?->father_name],
        ['স্টুডেন্ট আইডি', BengaliNumber::convert((string) $student?->idCardNumber())],
        ['সর্বশেষ শ্রেণি', $certificate->class?->display_name],
        ['রোল নং', $certificate->roll_no ? BengaliNumber::convert((string) $certificate->roll_no) : null],
        ['সেশন', $certificate->session_year ? BengaliNumber::convert((string) $certificate->session_year) : null],
        ['দেওয়ার তারিখ', $formatDate($certificate->issue_date)],
        ['প্রতিষ্ঠান ত্যাগের তারিখ', $formatDate($certificate->leaving_date)],
    ])->filter(fn (array $detail): bool => filled($detail[1])) : collect();
@endphp
@extends('verify-layout')

@section('title', 'ছাড়পত্র যাচাই')

@push('styles')
    <style>
        .meta { margin-top: .9rem; color: var(--muted); text-align: center; font-size: .9em; }
        .meta strong { color: var(--ink); letter-spacing: .08em; }
        .verify-link { color: var(--accent); font-weight: 600; }
    </style>
@endpush

@section('content')
    @if ($certificate && $certificate->isIssued())
        <div class="status status--ok">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>
            <span>বৈধ ছাড়পত্র — স্কুলের রেকর্ডে আছে</span>
        </div>
    @elseif ($certificate)
        <div class="status status--bad">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z"/></svg>
            <span>এই ছাড়পত্র বাতিল করা হয়েছে — বৈধ নয়</span>
        </div>
    @else
        <div class="status status--bad">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z"/></svg>
            <span>ছাড়পত্র পাওয়া যায়নি</span>
        </div>
        <div class="body">
            <p style="margin: 0;">এই কোডের কোনো ছাড়পত্র স্কুলের রেকর্ডে নেই। এটি জাল হতে পারে — স্কুল অফিসে যোগাযোগ করুন।</p>
            <p class="meta"><a class="verify-link" href="{{ route('verify') }}">আবার কোড দিয়ে চেষ্টা করুন</a></p>
        </div>
    @endif

    @if ($certificate)
        <div class="body">
            <table class="details">
                @foreach ($details as [$label, $value])
                    <tr>
                        <th>{{ $label }}</th>
                        <td>{{ $value }}</td>
                    </tr>
                @endforeach
            </table>

            <p class="hint">ছাড়পত্রের তথ্য এই পেজের সঙ্গে মিলিয়ে দেখুন। কোনো অমিল থাকলে স্কুল অফিসে যোগাযোগ করুন।</p>

            <p class="meta">যাচাই কোড: <strong>{{ $certificate->formattedVerificationCode() }}</strong></p>
        </div>
    @endif
@endsection
