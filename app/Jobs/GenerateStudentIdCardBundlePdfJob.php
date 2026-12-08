<?php

namespace App\Jobs;

use App\Actions\BuildClassStudentIdCardsPdfAction;
use App\Filament\Pages\StudentIdCards;
use App\Models\StudentIdCardBundle;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Builds the one PDF of every active student's ID card across all classes
 * and stores it, then tells the admin who asked for it that it is ready.
 */
class GenerateStudentIdCardBundlePdfJob implements ShouldQueue
{
    use Queueable;

    public const FILE_PATH = 'documents/id_cards/students/all-classes.pdf';

    public int $timeout = 1800;

    public int $tries = 1;

    /**
     * $generationToken ties this job to one generation run - if a newer run
     * has started meanwhile, this job's (stale) result is dropped.
     */
    public function __construct(public int $studentIdCardBundleId, public string $generationToken) {}

    public function handle(BuildClassStudentIdCardsPdfAction $buildStudentIdCards): void
    {
        $bundle = StudentIdCardBundle::find($this->studentIdCardBundleId);

        if (! $bundle || ! $this->isCurrentGeneration($bundle)) {
            return;
        }

        ['pdf' => $pdf, 'card_count' => $cardCount] = $buildStudentIdCards->buildAllClasses();

        if (! $this->isCurrentGeneration($bundle->refresh())) {
            return;
        }

        $path = null;

        if ($pdf === null) {
            $bundle->deleteStoredFile();
        } else {
            $path = self::FILE_PATH;
            Storage::disk('local')->put($path, $pdf);
        }

        $bundle->update([
            'file_path' => $path,
            'card_count' => $cardCount,
            'is_generated' => true,
            'file_generated_at' => now(),
            'failed_at' => null,
        ]);

        $this->notifyRequester($bundle, $cardCount);
    }

    /**
     * Free the page from "তৈরি হচ্ছে" and tell the admin, so they can try again.
     */
    public function failed(?Throwable $exception): void
    {
        $bundle = StudentIdCardBundle::find($this->studentIdCardBundleId);

        if (! $bundle || ! $this->isCurrentGeneration($bundle)) {
            return;
        }

        $bundle->update(['failed_at' => now()]);

        if ($bundle->requestedBy !== null) {
            Notification::make()
                ->danger()
                ->title('Student ID Card PDF তৈরি করা যায়নি')
                ->body('সব ক্লাসের ID card-এর PDF তৈরির সময় সমস্যা হয়েছে। Student ID Card পেজ থেকে আবার চেষ্টা করুন।')
                ->sendToDatabase($bundle->requestedBy);
        }
    }

    private function notifyRequester(StudentIdCardBundle $bundle, int $cardCount): void
    {
        if ($bundle->requestedBy === null) {
            return;
        }

        if ($cardCount === 0) {
            Notification::make()
                ->warning()
                ->title('কোনো Student ID Card পাওয়া যায়নি')
                ->body('কোনো active ক্লাসে এখনো active student নেই, তাই PDF তৈরি হয়নি।')
                ->sendToDatabase($bundle->requestedBy);

            return;
        }

        Notification::make()
            ->success()
            ->title('Student ID Card PDF তৈরি হয়েছে')
            ->body("সব ক্লাসের {$cardCount}টি ID card এক PDF-এ তৈরি - এখন ডাউনলোড করা যাবে।")
            ->actions([
                Action::make('download')
                    ->label('Download')
                    ->url(route('student-id-cards.all.download')),
                Action::make('open')
                    ->label('Student ID Card')
                    ->url(StudentIdCards::getUrl(panel: 'admin')),
            ])
            ->sendToDatabase($bundle->requestedBy);
    }

    private function isCurrentGeneration(StudentIdCardBundle $bundle): bool
    {
        return $bundle->generation_token === $this->generationToken;
    }
}
