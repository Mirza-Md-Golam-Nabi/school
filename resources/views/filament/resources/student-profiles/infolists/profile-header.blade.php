@php
    $student = $getRecord();
@endphp

{{-- photoUrl() is the official photo the school uploaded - never the avatar the
     student set on their own account, which stays private to the student. --}}
@include('filament.shared.profile-header', [
    'colorKey' => $student->id,
    'photoUrl' => $student->photoUrl(),
    'name' => $student->user?->name ?? 'Unknown Student',
    'lines' => [
        'Student ID: '.$student->idCardNumber(),
        $student->registration_no ? 'Reg: '.$student->registration_no : null,
    ],
    'badges' => [
        'Roll: '.sprintf('%02d', $student->roll_no),
        $student->class?->name,
        $student->section?->name,
        $student->group?->name,
        'Session: '.$student->session_label,
    ],
    'status' => $student->status,
])
