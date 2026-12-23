{{-- "Result Published: 23 December 2026" on the right under a result document's title; nothing while unpublished, without a date, or with the school setting off. --}}
@php($resultPublishedLabel = $exam->resultPublishedLabel())
@if ($resultPublishedLabel)
    <div class="result-published" style="margin-top: 2px; text-align: right; font-size: 10px; color: #444;">{{ $resultPublishedLabel }}</div>
@endif
