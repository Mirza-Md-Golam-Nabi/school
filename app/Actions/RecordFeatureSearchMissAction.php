<?php

namespace App\Actions;

use App\Models\FeatureSearchMiss;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Remembers a feature-search text that found nothing in a panel: the first
 * time as a new row, after that by counting it again. Case and extra spaces do not make a
 * new row.
 */
class RecordFeatureSearchMissAction
{
    public function handle(string $query, ?User $user, string $panelId = 'admin'): ?FeatureSearchMiss
    {
        $query = Str::limit(mb_strtolower(Str::squish($query)), 100, '');

        if ($query === '') {
            return null;
        }

        $miss = FeatureSearchMiss::firstOrNew(['panel' => $panelId, 'query' => $query]);
        $miss->times = $miss->exists ? $miss->times + 1 : 1;
        $miss->last_user_id = $user?->getKey();
        $miss->last_searched_at = now();
        $miss->save();

        return $miss;
    }
}
