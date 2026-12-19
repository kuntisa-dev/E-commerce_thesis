<?php

namespace App\Services;

use App\Models\Listing;
use App\Models\ModerationAction;
use App\Models\Notice;
use App\Models\Report;
use App\Models\ReviewRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class Moderation
{
    public static function file(User $actor, array $data): Report
    {
        Gate::forUser($actor)->authorize('reports.create');

        return DB::transaction(function () use ($actor, $data) {
            $type = $data['target_type'];
            $subject = $type === 'listing' ? Listing::class : User::class;
            // A subject can have one open case, with every submission preserved.
            $target = $subject::lockForUpdate()->findOrFail($data['target_id']);
            $parent = Report::where($type.'_id', $target->id)->whereNull('parent_id')->whereNull('reviewed_at')->lockForUpdate()->first();
            $report = Report::create([
                'reporter_id' => $actor->id, $type.'_id' => $target->id, 'reason' => $data['reason'],
                'details' => $data['details'] ?? null, 'parent_id' => $parent?->id,
            ]);
            $case = $parent ?? $report;
            $case->update(self::assignment(fn ($reviewer) => ! $case->hasConflict($reviewer)));

            return $report;
        }, 3);
    }

    public static function appeal(User $owner, Listing $listing, string $reason): ReviewRequest
    {
        return DB::transaction(function () use ($owner, $listing, $reason) {
            $listing = Listing::lockForUpdate()->findOrFail($listing->id);
            Gate::forUser($owner)->authorize('appeal', $listing);
            abort_unless($listing->canAppeal(), 422, 'This removal cannot be appealed again.');
            $removal = ModerationAction::where('listing_id', $listing->id)->where('action', 'remove')->latest('id')->firstOrFail();
            $assignment = self::assignment(fn ($reviewer) => self::independent($reviewer, $removal));
            $review = $removal->review()->create(['reason' => $reason] + $assignment);
            $message = $review->escalated_at
                ? 'Your appeal is open and has been escalated for independent review.'
                : 'Your appeal is open for independent review.';
            Notice::send($owner->id, $listing, $message, action: 'mine');

            return $review;
        }, 3);
    }

    /** Assignment routes the case. Every decision still rechecks the operator's current access. */
    private static function assignment(callable $eligible): array
    {
        $reviewer = User::active()->orderBy('id')->lazyById()->first(fn (User $candidate) => $candidate->can('reports.review') && $candidate->can('reports.resolve') && $eligible($candidate)
        );

        return ['assigned_to' => $reviewer?->id, 'escalated_at' => $reviewer ? null : now()];
    }

    public static function independent(User $actor, ModerationAction $removal): bool
    {
        return $actor->id !== $removal->admin_id && $actor->id !== $removal->listing->owner_id
            && ! self::reportedBy($actor, $removal->listing)
            && $actor->can('reports.review') && $actor->can('reports.resolve') && $actor->can('listings.restore');
    }

    public static function canRemove(User $actor, Listing $listing): bool
    {
        return $listing->owner_id !== $actor->id && $actor->can('listings.remove')
            && ! self::reportedBy($actor, $listing);
    }

    private static function reportedBy(User $actor, Listing $listing): bool
    {
        // A removal from Listings can have no report_id even if an open case exists.
        return Report::where('listing_id', $listing->id)->where('reporter_id', $actor->id)->exists();
    }

    public static function decide(User $actor, string $action, int $id, string $reason): void
    {
        DB::transaction(function () use ($actor, $action, $id, $reason) {
            $gate = Gate::forUser($actor);
            $gate->authorize('panel.access');
            $gate->authorize($action === 'removeListing' ? 'moderation.view' : 'reports.review');
            if (in_array($action, ['restore', 'uphold'], true)) {
                $gate->authorize('reports.resolve');
                $gate->authorize('listings.restore');
                self::reconsider($actor, $id, $action, $reason);

                return;
            }
            if ($action === 'removeListing') {
                $gate->authorize('listings.remove');
                $listing = Listing::lockForUpdate()->findOrFail($id);
                self::remove($actor, $listing, $reason);

                return;
            }

            abort_unless(in_array($action, ['remove', 'resolve'], true), 403);
            $gate->authorize($action === 'remove' ? 'listings.remove' : 'reports.resolve');
            $report = Report::whereNull('parent_id')->findOrFail($id);
            // Follow the same subject-then-case lock order used by new submissions.
            $subject = $report->listing_id ? $report->listing() : $report->user();
            $target = $subject->lockForUpdate()->firstOrFail();
            $report = Report::lockForUpdate()->findOrFail($report->id);
            abort_if($report->hasConflict($actor), 403);
            self::requireOpen(! $report->reviewed_at, $id);
            if ($action === 'remove') {
                abort_unless($target instanceof Listing, 403);
                self::remove($actor, $target, $reason, $report);

                return;
            }

            $reviewedAt = now();
            Report::whereKey($id)->orWhere('parent_id', $id)->update(['reviewed_at' => $reviewedAt]);
            ModerationAction::create(['admin_id' => $actor->id, 'report_id' => $id, 'action' => 'review', 'reason' => $reason]);
            Audit::record($actor, 'reports.resolve', "Report #$id", ['reviewed_at' => null], ['reviewed_at' => $reviewedAt, 'submissions' => 1 + $report->repeats->count()], $reason);
            $listing = $report->listing;
            $guidance = $listing?->canAppeal()
                ? 'Request review from My listings.'
                : 'For further review, contact the Norton marketplace team.';
            Notice::send($listing?->owner_id ?? $report->user_id, $listing, "Report #$id was closed. $guidance", action: 'mine');
        }, 3);
    }

    private static function requireOpen(bool $open, int $id): void
    {
        if (! $open) {
            throw ValidationException::withMessages(["reasons.$id" => 'The case changed. Refresh before continuing.']);
        }
    }

    private static function remove(User $actor, Listing $listing, string $reason, ?Report $report = null): void
    {
        abort_unless(self::canRemove($actor, $listing), 403);
        self::requireOpen($listing->moderation_status === 'visible', $report?->id ?? $listing->id);
        $listing->update(['moderation_status' => 'removed']);
        ModerationAction::create(['admin_id' => $actor->id, 'listing_id' => $listing->id, 'report_id' => $report?->id, 'action' => 'remove', 'reason' => $reason]);
        Audit::record($actor, 'listings.remove', "Listing #$listing->id", ['moderation_status' => 'visible'], ['moderation_status' => 'removed', 'status' => $listing->status], $reason);
        Notice::send($listing->owner_id, $listing, "$listing->title was removed. You can request review from My listings.", action: 'mine');
        Handoffs::pause($listing, 'The listing is under review.');
        foreach ($listing->requests()->where('status', 'pending')->get() as $pending) {
            Notice::send($pending->requester_id, $listing, "$listing->title is under review. Your request is pending.", action: 'requests');
        }
    }

    private static function reconsider(User $actor, int $id, string $action, string $reason): void
    {
        $review = ReviewRequest::lockForUpdate()->findOrFail($id);
        $removal = $review->removal;
        $listing = Listing::lockForUpdate()->findOrFail($removal->listing_id);
        abort_unless(self::independent($actor, $removal), 403);
        self::requireOpen(! $review->reviewed_at && $listing->moderation_status === 'removed', $id);
        $decision = ModerationAction::create(['admin_id' => $actor->id, 'listing_id' => $listing->id, 'report_id' => $removal->report_id, 'action' => $action, 'reason' => $reason]);
        $review->update(['decision_id' => $decision->id, 'reviewed_at' => now()]);
        if ($action === 'restore') {
            $listing->update(['moderation_status' => 'visible']);
            Notice::send($listing->owner_id, $listing, "Removal of $listing->title was reversed. Its availability is unchanged.", action: 'mine');
            foreach ($listing->requests()->open()->get() as $request) {
                if ($request->status === 'paused') {
                    $request->transition('paused', 'Removal reversed', $actor->id, ['pause_reason' => 'Both participants must confirm pickup again.']);
                    $request->notifyBoth($listing, 'The removal was reversed. The donor can propose a new pickup for the recipient to accept.');
                } else {
                    Notice::send($request->requester_id, $listing, "$listing->title is back. Your request is pending.", action: 'requests');
                }
            }
        } else {
            $listing->closeRequests('cancelled');
            if ($listing->isDonation() && ! $listing->isClosed()) {
                $listing->reconcileStock();
            }
            Notice::send($listing->owner_id, $listing, "The removal of $listing->title was upheld. Outstanding requests were cancelled.", action: 'mine');
        }
        Audit::record($actor, "listings.$action", "Listing #$listing->id",
            ['moderation_status' => 'removed', 'removal_id' => $removal->id],
            ['moderation_status' => $listing->moderation_status, 'status' => $listing->status, 'decision_id' => $decision->id], $reason);
    }
}
