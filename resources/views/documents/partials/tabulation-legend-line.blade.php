{{-- One line under a tabulation sheet's title: the part legend ("C = CQ, M = MCQ, P = Practical") centred, "Result Published: ..." on the right. The side cells are equally wide, so the legend stays centred with or without the date. --}}
@php($resultPublishedLabel = $exam->resultPublishedLabel())
@if (! empty($partLegend) || $resultPublishedLabel)
    <table class="legend-line" style="width: 100%; margin-top: 2px; border-collapse: collapse; table-layout: fixed;">
        <tr>
            <td style="width: 25%; border: none; padding: 0;"></td>
            <td style="width: 50%; border: none; padding: 0; text-align: center;">
                @if (! empty($partLegend))
                    <span class="part-legend">{{ $partLegend }}</span>
                @endif
            </td>
            <td style="width: 25%; border: none; padding: 0; text-align: right;">
                @if ($resultPublishedLabel)
                    <span class="result-published" style="font-size: 10px; color: #444;">{{ $resultPublishedLabel }}</span>
                @endif
            </td>
        </tr>
    </table>
@endif
