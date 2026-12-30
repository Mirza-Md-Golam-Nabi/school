@if ($classes->isEmpty())
    <p class="text-xs text-gray-400 italic dark:text-gray-500 sm:text-sm">No subjects assigned in the current session.</p>
@else
    @include('filament.shared.teacher-class-subject-cards', ['classes' => $classes])
@endif
