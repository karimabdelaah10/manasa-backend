<?php

namespace App\Actions\Registration;

use App\Enums\RequestStatus;
use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\RegistrationRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * An admin's decision on an application: approved, rejected, or needs more information.
 * Approving activates the applicant and (for families) every child on the request.
 */
class ReviewApplication
{
    public function __invoke(RegistrationRequest $request, User $reviewer, RequestStatus $decision, ?string $note = null): RegistrationRequest
    {
        if ($decision === RequestStatus::Pending) {
            throw new \InvalidArgumentException('Pending is not a decision.');
        }
        if (! $request->isOpen()) {
            throw ValidationException::withMessages(['status' => 'الطلب ده اتقفل قبل كده.']);
        }
        if (in_array($decision, [RequestStatus::Rejected, RequestStatus::NeedsInfo], true) && blank($note)) {
            throw ValidationException::withMessages(['note' => 'اكتب السبب علشان يوصل لصاحب الطلب.']);
        }

        return DB::transaction(function () use ($request, $reviewer, $decision, $note) {
            $before = $request->only(['status', 'review_note']);

            $request->update([
                'status' => $decision,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'review_note' => $note,
            ]);

            $userStatus = match ($decision) {
                RequestStatus::Approved => UserStatus::Active,
                RequestStatus::Rejected => UserStatus::Rejected,
                default => null,
            };
            if ($userStatus) {
                $ids = collect($request->payload['children'] ?? [])->pluck('user_id')->push($request->user_id);
                User::whereIn('id', $ids)->update(['status' => $userStatus]);
            }

            AuditLog::record($reviewer, 'application.'.$decision->value, $request, $before, $request->only(['status', 'review_note']));

            return $request->refresh();
        });
    }
}
