<x-filament-panels::page>
    @include('filament.pages.partials.student-id-card-design-picker', [
        'cardRole' => 'STAFF',
        'sampleName' => 'Staff Name',
        'sampleFrontRows' => ['ID NO' => 'S0010001', 'POST' => 'Office Assistant', 'BLOOD' => 'O+'],
        'sampleBackRows' => ['PHONE' => '01700-000000', 'JOINING DATE' => '01 Jan 2020', 'BLOOD GROUP' => 'O+'],
        'sampleFooter' => 'SINCE',
        'sampleIdNumber' => 'S0010001',
        'pickerDescription' => 'Staff-দের ID card-এর ডিজাইন বেছে নিন (student ও teacher card থেকে আলাদা রাখলে সহজে চেনা যায়), লোগোর রং ঠিক করুন, প্রিভিউ দেখে Submit চাপুন।',
    ])

    @if (! $hasSubmittedDesign)
        <x-filament::empty-state
            icon="heroicon-o-swatch"
            heading="আগে কার্ডের ডিজাইন সাবমিট করুন"
            description="ওপর থেকে ডিজাইন বেছে প্রিভিউ দেখে Submit Design চাপুন - তারপর staff-দের ID card তৈরি করা যাবে।"
        />
    @elseif ($employees->isEmpty())
        <x-filament::empty-state
            icon="heroicon-o-identification"
            heading="No active staff found"
            description="Add active staff first to generate staff ID cards."
        />
    @else
        @include('filament.pages.partials.employee-id-card-list', [
            'listHeading' => 'Staff',
            'listDescription' => 'কার্ডের ছবি হলো staff-এর profile photo - staff নিজে প্যানেলের Edit Profile থেকে ছবি দিতে ও \'My ID Card\' পেজ থেকে ছবির পজিশন ঠিক করতে পারে। আপনিও নামের পাশের ⋮ মেনু থেকে \'ছবির পজিশন\' চেপে পজিশন ঠিক করে দিতে পারেন।',
            'photoPage' => \App\Filament\Pages\StaffIdCardPhoto::class,
            'cardRoute' => 'staff-id-cards.staff.view',
        ])

        @include('filament.pages.partials.id-card-selection-bar')
    @endif
</x-filament-panels::page>
