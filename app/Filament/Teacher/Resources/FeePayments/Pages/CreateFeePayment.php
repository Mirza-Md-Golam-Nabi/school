<?php

namespace App\Filament\Teacher\Resources\FeePayments\Pages;

use App\Actions\CollectFeeCounterPackageAction;
use App\Actions\ProcessFeePaymentAction;
use App\Filament\Teacher\Concerns\ScopesToClassTeacherStudents;
use App\Filament\Teacher\Resources\FeePayments\FeePaymentResource;
use App\Models\FeePayment;
use App\Models\StudentProfile;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreateFeePayment extends CreateRecord
{
    use ScopesToClassTeacherStudents;

    protected static string $resource = FeePaymentResource::class;

    protected function fillForm(): void
    {
        parent::fillForm();

        if ($studentId = request()->integer('student_id')) {
            $this->data['student_id'] = $studentId;
        }
    }

    /**
     * Defends against a tampered request submitting a student_id outside the
     * teacher's own class-teacher classes - the form's Select options already
     * restrict this in the UI, but that alone isn't a server-side guarantee.
     */
    protected function handleRecordCreation(array $data): Model
    {
        $belongsToOwnClass = StudentProfile::query()
            ->whereKey($data['student_id'])
            ->whereIn('current_class_id', static::currentTeacherClassIds())
            ->exists();

        if (! $belongsToOwnClass) {
            Notification::make()
                ->danger()
                ->title('This student is not in a class you are the class teacher for.')
                ->send();

            throw new Halt;
        }

        if (filled($data['fee_package_id'] ?? null)) {
            return app(CollectFeeCounterPackageAction::class)->handle($data);
        }

        return app(ProcessFeePaymentAction::class)->handle($data);
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function getCreatedNotification(): ?Notification
    {
        /** @var FeePayment $record */
        $record = $this->record;

        return Notification::make()
            ->success()
            ->title('Payment recorded successfully')
            ->actions([
                Action::make('downloadSlip')
                    ->label('Download Payment Slip')
                    ->url(route('fee-payments.slip.download', $record->payment_batch_id))
                    ->openUrlInNewTab()
                    ->button(),
            ]);
    }
}
