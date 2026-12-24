<?php

namespace App\Filament\Pages\InstituteSettings;

use App\Filament\Concerns\HasSchoolSettingsPermission;
use Filament\Actions\Action;
use Filament\Navigation\NavigationItem;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * One sub-menu of Institute Settings: the sidebar shows "Institute Settings"
 * inside the Institute Settings group, and these pages under it. Each page
 * fills and saves only its own settings, so saving one never touches the
 * others.
 *
 * @property-read Schema $form
 */
abstract class InstituteSettingsPage extends Page
{
    use HasSchoolSettingsPermission;

    /**
     * The sidebar item the sub-menus sit under (registered in the admin panel provider).
     */
    public const string PARENT_ITEM = 'Institute Settings';

    protected string $view = 'filament.pages.school-settings';

    protected static string|UnitEnum|null $navigationGroup = 'Institute Settings';

    protected static ?string $navigationParentItem = self::PARENT_ITEM;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /**
     * The form's starting values, read from the settings.
     *
     * @return array<string, mixed>
     */
    abstract protected function formState(): array;

    /**
     * The form's sections.
     *
     * @return array<int, mixed>
     */
    abstract protected function formComponents(): array;

    /**
     * Store the validated form values.
     *
     * @param  array<string, mixed>  $data
     */
    abstract protected function saveSettings(array $data): void;

    /**
     * The "Institute Settings" sidebar item: opens the first sub-menu, and
     * Filament lists the sub-menus under it while one of them is open.
     */
    public static function parentNavigationItem(): NavigationItem
    {
        return NavigationItem::make(self::PARENT_ITEM)
            ->group('Institute Settings')
            ->icon(Heroicon::OutlinedCog6Tooth)
            ->url(fn (): string => InstituteProfileSettings::getUrl())
            ->visible(fn (): bool => static::canAccess())
            ->sort(0);
    }

    public function mount(): void
    {
        $this->form->fill($this->formState());
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->disabled(! static::canEditSettings())
            ->components($this->formComponents())
            ->statePath('data');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('save')
                ->label('Save Settings')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->visible(fn (): bool => static::canEditSettings())
                ->action('save'),
        ];
    }

    public function save(): void
    {
        $this->authorizeSettingsEdit();

        $this->saveSettings($this->form->getState());

        Notification::make()
            ->title('Settings saved.')
            ->success()
            ->send();

        $this->afterSave();
    }

    /**
     * Anything to tell the admin once the settings are saved.
     */
    protected function afterSave(): void {}
}
