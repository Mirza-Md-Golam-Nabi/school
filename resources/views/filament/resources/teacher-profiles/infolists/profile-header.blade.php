@php
    $teacher = $getRecord();
    $user = $teacher->user;
@endphp

@include('filament.shared.profile-header', [
    'colorKey' => $teacher->id,
    'photoUrl' => $user?->getFilamentAvatarUrl(),
    'name' => $user?->name ?? 'Unknown Teacher',
    'lines' => ['Teacher ID: '.$teacher->idCardNumber(), $teacher->qualification],
    'badges' => [$teacher->designation, $teacher->department],
    'status' => $teacher->status,
])
