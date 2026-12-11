<?php

namespace App\Filament\Teacher\Resources\StudentProfiles;

use App\Filament\Resources\StudentProfiles\Schemas\StudentProfileForm;
use App\Filament\Resources\StudentProfiles\Schemas\StudentProfileInfolist;
use App\Filament\Teacher\Pages\MyClassStudents;
use App\Filament\Teacher\Resources\StudentProfiles\Pages\CreateStudentProfile;
use App\Filament\Teacher\Resources\StudentProfiles\Pages\EditStudentProfile;
use App\Filament\Teacher\Resources\StudentProfiles\Pages\ViewStudentProfile;
use App\Models\StudentProfile;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Lets a class teacher view (and download the profile PDF of) the students
 * of their own classes, and add students to and edit students of them -
 * these two only while the admin keeps them switched on for that class
 * (`classes.class_teacher_can_create_students` / `class_teacher_can_edit_students`).
 * The list itself is the "আমার ক্লাসের Students" page, so this resource has
 * no index page of its own and never deletes a student.
 */
class StudentProfileResource extends Resource
{
    protected static ?string $model = StudentProfile::class;

    protected static ?string $modelLabel = 'Student';

    protected static bool $shouldRegisterNavigation = false;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->whereIn('current_class_id', MyClassStudents::classTeacherClassIds());
    }

    /**
     * Breadcrumbs, Cancel and the after-save redirect all lead back to the
     * class students list page.
     *
     * @param  array<mixed>  $parameters
     */
    public static function getIndexUrl(array $parameters = [], bool $isAbsolute = true, ?string $panel = null, ?Model $tenant = null, bool $shouldGuessMissingParameters = false): string
    {
        return MyClassStudents::getUrl(isAbsolute: $isAbsolute, panel: $panel);
    }

    public static function getBreadcrumb(): string
    {
        return 'আমার ক্লাসের Students';
    }

    public static function canViewAny(): bool
    {
        return static::getViewAnyAuthorizationResponse()->allowed();
    }

    public static function canView(Model $record): bool
    {
        return static::getViewAuthorizationResponse($record)->allowed();
    }

    public static function canCreate(): bool
    {
        return static::getCreateAuthorizationResponse()->allowed();
    }

    public static function canEdit(Model $record): bool
    {
        return static::getEditAuthorizationResponse($record)->allowed();
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getViewAnyAuthorizationResponse(): Response
    {
        return MyClassStudents::classTeacherClassIds() !== []
            ? Response::allow()
            : Response::deny();
    }

    public static function getViewAuthorizationResponse(Model $record): Response
    {
        /** @var StudentProfile $record */
        return in_array($record->current_class_id, MyClassStudents::classTeacherClassIds(), true)
            ? Response::allow()
            : Response::deny();
    }

    public static function getCreateAuthorizationResponse(): Response
    {
        return MyClassStudents::classIdsWhereStudentsCanBeCreated() !== []
            ? Response::allow()
            : Response::deny('এই ক্লাসে নতুন student তৈরির অনুমতি অ্যাডমিন বন্ধ রেখেছেন।');
    }

    public static function getEditAuthorizationResponse(Model $record): Response
    {
        /** @var StudentProfile $record */
        return in_array($record->current_class_id, MyClassStudents::classIdsWhereStudentsCanBeEdited(), true)
            ? Response::allow()
            : Response::deny('এই ক্লাসের student এডিট করার অনুমতি অ্যাডমিন বন্ধ রেখেছেন।');
    }

    public static function getDeleteAuthorizationResponse(Model $record): Response
    {
        return Response::deny();
    }

    public static function getDeleteAnyAuthorizationResponse(): Response
    {
        return Response::deny();
    }

    public static function form(Schema $schema): Schema
    {
        return StudentProfileForm::configure(
            $schema,
            fn (string $operation): array => static::allowedClassIds($operation),
        );
    }

    public static function infolist(Schema $schema): Schema
    {
        return StudentProfileInfolist::configure($schema);
    }

    /**
     * The classes a student may be put into: on create the classes where the
     * class teacher may add students, on edit those where they may edit them,
     * so a student is never moved out of the teacher's reach.
     *
     * @return list<int>
     */
    public static function allowedClassIds(string $operation): array
    {
        return $operation === 'create'
            ? MyClassStudents::classIdsWhereStudentsCanBeCreated()
            : MyClassStudents::classIdsWhereStudentsCanBeEdited();
    }

    public static function getPages(): array
    {
        return [
            'create' => CreateStudentProfile::route('/create'),
            'view' => ViewStudentProfile::route('/{record}'),
            'edit' => EditStudentProfile::route('/{record}/edit'),
        ];
    }
}
