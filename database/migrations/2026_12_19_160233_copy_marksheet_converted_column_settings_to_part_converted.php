<?php

use App\Models\Classes;
use App\Models\SchoolSetting;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * The "Converted" column of a result rule's other parts got its own
     * setting. It starts with the name and visibility the shared one had, so
     * a marksheet keeps the columns it printed before.
     */
    public function up(): void
    {
        $columns = json_decode((string) SchoolSetting::query()->where('key', 'marksheet_columns')->value('value'), true);

        if (is_array($columns) && isset($columns['converted']) && ! isset($columns['part_converted'])) {
            SchoolSetting::set('marksheet_columns', json_encode([...$columns, 'part_converted' => $columns['converted']], JSON_UNESCAPED_UNICODE));
        }

        Classes::query()->whereNotNull('marksheet_settings')->get()->each(function (Classes $class): void {
            $settings = $class->marksheet_settings;

            if (isset($settings['columns']['converted']) && ! isset($settings['columns']['part_converted'])) {
                $settings['columns']['part_converted'] = $settings['columns']['converted'];
                $class->forceFill(['marksheet_settings' => $settings])->saveQuietly();
            }
        });
    }

    /**
     * Nothing to undo: an unused "part_converted" key is ignored.
     */
    public function down(): void
    {
        //
    }
};
