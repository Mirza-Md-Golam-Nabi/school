<?php

namespace App\Filament\Resources\StudentFeeDiscounts\Schemas;

use App\Enums\StudentStatus;
use App\Enums\UserType;
use App\Models\Classes;
use App\Models\FeeDiscount;
use App\Models\FeeType;
use App\Models\StudentProfile;
use App\Support\AcademicSession;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class StudentFeeDiscountForm
{
    /**
     * @param  Closure(): list<int>|null  $allowedClassIdsUsing  limits the classes and students offered (all when null)
     */
    public static function configure(Schema $schema, ?Closure $allowedClassIdsUsing = null): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Section::make('Student & Discount')
                    ->columns(2)
                    ->schema([
                        Select::make('class_id_filter')
                            ->label('Class')
                            ->options(fn () => Classes::active()
                                ->when($allowedClassIdsUsing, fn ($query) => $query->whereIn('id', $allowedClassIdsUsing()))
                                ->orderBy('order')
                                ->pluck('name', 'id'))
                            ->default(fn () => request()->integer('class_id') ?: null)
                            ->live()
                            ->dehydrated(false)
                            ->native(false)
                            ->afterStateHydrated(function ($component, $record): void {
                                if ($record?->student) {
                                    $component->state($record->student->current_class_id);
                                }
                            })
                            ->afterStateUpdated(fn (Set $set) => $set('student_id', null)),

                        Select::make('student_id')
                            ->label('Student')
                            ->options(fn (Get $get) => StudentProfile::with('user')
                                ->where('status', StudentStatus::Active)
                                ->when($allowedClassIdsUsing, fn ($q) => $q->whereIn('current_class_id', $allowedClassIdsUsing()))
                                ->when(
                                    $get('class_id_filter'),
                                    fn ($q, $classId) => $q->where('current_class_id', $classId)
                                )
                                ->orderBy('roll_no')
                                ->get()
                                ->mapWithKeys(fn ($s) => [$s->id => $s->user->name.' (Roll: '.$s->roll_no.')'])
                            )
                            ->searchable()
                            ->required()
                            ->native(false)
                            ->live()
                            ->afterStateUpdated(function (Set $set, mixed $state, string $operation): void {
                                if ($operation === 'create' && $state) {
                                    $set('session_year', AcademicSession::currentYearFor(StudentProfile::find($state)?->class));
                                }
                            }),

                        Select::make('fee_type_id')
                            ->label('Fee Type')
                            ->options(fn () => FeeType::where('is_active', true)->pluck('name', 'id'))
                            ->required()
                            ->native(false),

                        Select::make('discount_id')
                            ->label('Discount')
                            ->options(
                                fn () => FeeDiscount::all()
                                    ->mapWithKeys(fn ($d) => [$d->id => $d->name.' ('.$d->discount_type->getLabel().': '.$d->discount_value.')'])
                            )
                            ->searchable()
                            ->required()
                            ->native(false)
                            ->columnSpanFull(),
                    ]),

                Section::make('Approval & Remarks')
                    ->columns(2)
                    ->schema([
                        TextInput::make('session_year')
                            ->label('Session Year')
                            ->required()
                            ->numeric()
                            ->minValue(2000)
                            ->maxValue(2100)
                            ->default(fn (): int => AcademicSession::currentYearFor(Classes::find(request()->integer('class_id'))))
                            ->helperText('কলেজ (একাদশ-দ্বাদশ) ক্লাসে সেশন শুরুর বছর, যেমন 2026-27 সেশনের জন্য 2026'),
                        Select::make('approved_by')
                            ->label('Approved By')
                            ->relationship(
                                name: 'approvedBy',
                                titleAttribute: 'name',
                                modifyQueryUsing: fn (Builder $query) => $query
                                    ->where('is_active', true)
                                    ->whereIn('user_type', [
                                        UserType::SuperAdmin,
                                        UserType::Admin,
                                        UserType::Teacher,
                                        UserType::Staff,
                                    ]),
                            )
                            ->searchable()
                            ->preload()
                            ->nullable()
                            ->native(false),
                        Textarea::make('remarks')
                            ->nullable()
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
