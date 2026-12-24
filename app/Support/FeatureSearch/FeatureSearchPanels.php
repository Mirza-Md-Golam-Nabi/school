<?php

namespace App\Support\FeatureSearch;

use App\Filament\Pages\UserGuide;
use App\Filament\Resources\StudentProfiles\StudentProfileResource;
use App\Filament\Teacher\Pages\UserGuide as TeacherUserGuide;
use App\Filament\Teacher\Resources\StudentProfiles\StudentProfileResource as TeacherStudentProfileResource;
use InvalidArgumentException;

/**
 * What the feature search reads for each panel it is in: the menus' other
 * names, the places inside pages, the extra words for guide sections, the
 * panel's guide page and the student resource whose access and list the
 * student search follows.
 */
class FeatureSearchPanels
{
    /**
     * The panels the feature search is in.
     *
     * @return list<string>
     */
    public static function ids(): array
    {
        return ['admin', 'teacher'];
    }

    /**
     * @return array{menus: array<class-string, array{keywords: list<string>, description: string}>, places: list<array{page: class-string, target: string, title: string, keywords: list<string>, description: string}>, howTos: array<string, array{keywords?: list<string>, menu?: class-string}>, guidePage: class-string<UserGuide>, studentResource: class-string}
     */
    public static function config(string $panelId): array
    {
        return match ($panelId) {
            'admin' => [
                'menus' => AdminFeatureKeywords::menus(),
                'places' => AdminFeaturePlaces::all(),
                'howTos' => AdminFeatureHowTos::extras(),
                'guidePage' => UserGuide::class,
                'studentResource' => StudentProfileResource::class,
            ],
            'teacher' => [
                'menus' => TeacherFeatureKeywords::menus(),
                'places' => [],
                'howTos' => TeacherFeatureKeywords::howTos(),
                'guidePage' => TeacherUserGuide::class,
                'studentResource' => TeacherStudentProfileResource::class,
            ],
            default => throw new InvalidArgumentException("The feature search is not in the [{$panelId}] panel."),
        };
    }
}
