<?php

namespace App\Filament\Pages;

use App\Models\FeatureSearchMiss;
use App\Models\User;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * What admins and teachers typed in the feature search (Ctrl + K) that found nothing, most
 * searched first, so the missing words can be added to the search. Delete a
 * row once its words are added. Super admin only.
 */
class FeatureSearchMisses extends Page implements HasTable
{
    use InteractsWithTable;

    protected string $view = 'filament.pages.feature-search-misses';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMagnifyingGlassMinus;

    protected static string|UnitEnum|null $navigationGroup = 'Activity Log';

    protected static ?string $navigationLabel = 'Search Misses';

    protected static ?int $navigationSort = 20;

    protected static ?string $title = 'খোঁজায় যা পাওয়া যায়নি';

    protected static ?string $slug = 'feature-search-misses';

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        return $user !== null && ($user->isSuperAdmin() || $user->hasRole('super-admin'));
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(FeatureSearchMiss::query()->with('lastUser:id,name'))
            ->defaultSort('times', 'desc')
            ->columns([
                TextColumn::make('panel')
                    ->label('প্যানেল')
                    ->formatStateUsing(fn (string $state): string => $state === 'teacher' ? 'শিক্ষক' : 'অ্যাডমিন')
                    ->badge()
                    ->color(fn (string $state): string => $state === 'teacher' ? 'info' : 'gray'),
                TextColumn::make('query')
                    ->label('যা লেখা হয়েছিল')
                    ->searchable()
                    ->copyable(),
                TextColumn::make('times')
                    ->label('কতবার')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('lastUser.name')
                    ->label('শেষ খুঁজেছেন')
                    ->placeholder('-'),
                TextColumn::make('last_searched_at')
                    ->label('শেষ কবে')
                    ->dateTime('d M Y, h:i A')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('panel')
                    ->label('প্যানেল')
                    ->options(['admin' => 'অ্যাডমিন', 'teacher' => 'শিক্ষক']),
            ])
            ->recordActions([
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateHeading('এখনো এমন কিছু নেই')
            ->emptyStateDescription('মেনু খোঁজায় (Ctrl + K) কিছু না পেলে সেই লেখা এখানে আসবে।');
    }
}
