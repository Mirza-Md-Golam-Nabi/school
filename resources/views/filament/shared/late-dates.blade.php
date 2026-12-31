<table class="w-full text-left text-sm">
    <thead>
        <tr class="border-b border-gray-200 text-xs text-gray-500 dark:border-gray-700 dark:text-gray-400">
            <th class="py-2 pr-3 font-semibold">Date</th>
            <th class="py-2 pr-3 font-semibold">Arrived</th>
            <th class="py-2 font-semibold">Late By</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($days as $day)
            <tr class="border-b border-gray-100 last:border-0 dark:border-gray-800">
                <td class="py-2 pr-3 text-gray-900 dark:text-white">{{ $day['date'] }}</td>
                <td class="py-2 pr-3 text-gray-700 dark:text-gray-300">{{ $day['arrived'] }}</td>
                <td class="py-2">
                    <x-filament::badge color="warning" size="sm" class="w-fit">{{ $day['late_by'] }}</x-filament::badge>
                </td>
            </tr>
        @endforeach
    </tbody>
</table>
