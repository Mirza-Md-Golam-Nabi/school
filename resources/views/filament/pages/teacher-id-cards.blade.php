<x-filament-panels::page>
    @include('filament.pages.partials.student-id-card-design-picker', [
        'cardRole' => 'TEACHER',
        'sampleName' => 'Teacher Name',
        'sampleFrontRows' => ['ID NO' => 'T0010001', 'POST' => 'Asst. Teacher', 'BLOOD' => 'O+'],
        'sampleBackRows' => ['PHONE' => '01700-000000', 'EMAIL' => 'teacher@school.edu', 'BLOOD GROUP' => 'O+'],
        'sampleFooter' => 'SINCE',
        'sampleIdNumber' => 'T0010001',
        'pickerDescription' => 'Teacher-দের ID card-এর ডিজাইন বেছে নিন (student card থেকে আলাদা রাখলে সহজে চেনা যায়), লোগোর রং ঠিক করুন, প্রিভিউ দেখে Submit চাপুন।',
    ])

    @if (! $hasSubmittedDesign)
        <x-filament::empty-state
            icon="heroicon-o-swatch"
            heading="আগে কার্ডের ডিজাইন সাবমিট করুন"
            description="ওপর থেকে ডিজাইন বেছে প্রিভিউ দেখে Submit Design চাপুন - তারপর teacher-দের ID card তৈরি করা যাবে।"
        />
    @elseif ($employees->isEmpty())
        <x-filament::empty-state
            icon="heroicon-o-identification"
            heading="No active teachers found"
            description="Add active teachers first to generate teacher ID cards."
        />
    @else
        @include('filament.pages.partials.employee-id-card-list', [
            'listHeading' => 'Teachers',
            'listDescription' => 'কার্ডের ছবি হলো teacher-এর নিজের profile photo - teacher নিজে \'My ID Card\' পেজ থেকে ছবির পজিশন ঠিক করতে পারে। আপনিও নামের পাশের ⋮ মেনু থেকে \'ছবির পজিশন\' চেপে পজিশন ঠিক করে দিতে পারেন।',
            'photoPage' => \App\Filament\Pages\TeacherIdCardPhoto::class,
            'cardRoute' => 'teacher-id-cards.teacher.view',
        ])

        @include('filament.pages.partials.id-card-selection-bar')
    @endif
</x-filament-panels::page>
