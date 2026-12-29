<?php

namespace Webkul\Lead\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/** Materialize reminders independently of a logged-in browser. */
class SalesNotificationCaptureService
{
    public function capture(?int $recipientId = null): int
    {
        $now = now();
        $end = $now->copy()->addMinutes(15);
        $inserted = 0;

        $leads = DB::table('leads')->join('users', 'users.id', '=', 'leads.user_id')
            ->where('users.status', 1)
            ->whereNull('leads.deleted_at')->whereNull('leads.archived_at')
            ->whereNull('leads.closed_at')->whereNull('leads.lead_disqualification_reason')
            ->whereNotNull('leads.next_followup_date')->where('leads.next_followup_date', '<=', $end)
            ->whereNotExists(function ($q) {
                $q->selectRaw('1')->from('crm_activity_notifications as n')
                    ->where('n.kind', 'lead-followup')
                    ->whereColumn('n.recipient_user_id', 'leads.user_id')
                    ->whereColumn('n.reference_id', 'leads.id')
                    ->whereColumn('n.scheduled_at', 'leads.next_followup_date')
                    ->whereRaw('n.version = COALESCE(leads.followup_count, 0)');
            })
            ->select('leads.id', 'leads.user_id', 'leads.title', 'leads.next_followup_date', 'leads.followup_count');

        if ($recipientId !== null) {
            $leads->where('leads.user_id', $recipientId);
        }

        $leads->chunkById(200, function ($rows) use (&$inserted, $now) {
            $notices = [];
            foreach ($rows as $row) {
                $notices[] = $this->notice(
                    (int) $row->user_id, 'lead-followup', (int) $row->id,
                    $row->next_followup_date, (int) $row->followup_count,
                    ['type' => 'followup', 'title' => 'Follow-up: '.$row->title], $now
                );
            }
            $new = DB::table('crm_activity_notifications')->insertOrIgnore($notices);
            $inserted += $new;
            if ($new) app(\App\Services\CrmRealtime::class)->inbox(array_column($notices, 'recipient_user_id'));
        }, 'leads.id', 'id');

        $activities = DB::table('activities')
            ->whereIn('type', ['call', 'meeting'])->where('is_done', 0)
            ->whereBetween('schedule_from', [$now->copy()->subMinutes(15), $end])
            ->select('id', 'user_id', 'type', 'title', 'schedule_from');

        if ($recipientId !== null) {
            $activities->where(fn ($q) => $q->where('user_id', $recipientId)
                ->orWhereExists(fn ($p) => $p->selectRaw('1')->from('activity_participants')
                    ->whereColumn('activity_participants.activity_id', 'activities.id')->where('user_id', $recipientId)));
        }

        $activities->chunkById(200, function ($rows) use (&$inserted, $now, $recipientId) {
            $participants = DB::table('activity_participants')->whereIn('activity_id', $rows->pluck('id'))
                ->whereNotNull('user_id')->get(['activity_id', 'user_id'])->groupBy('activity_id');
            $ids = $rows->pluck('user_id')->merge($participants->flatten(1)->pluck('user_id'))->unique();
            $active = DB::table('users')->whereIn('id', $ids)->where('status', 1)->pluck('id')->map(fn ($id) => (int) $id)->flip();
            $notices = [];
            foreach ($rows as $row) {
                $kind = Carbon::parse($row->schedule_from)->isFuture() ? 'activity-before' : 'activity-start';
                $recipients = collect([$row->user_id])->merge($participants->get($row->id, collect())->pluck('user_id'))->map(fn ($id) => (int) $id)->unique();
                foreach ($recipients as $id) {
                    if (! $active->has($id) || ($recipientId !== null && $recipientId !== $id)) {
                        continue;
                    }
                    $notices[] = $this->notice(
                        $id, $kind, (int) $row->id, $row->schedule_from, 0,
                        ['type' => $row->type, 'title' => ucfirst($row->type).($kind === 'activity-before' ? ' starting soon: ' : ' starting now: ').$row->title], $now
                    );
                }
            }
            foreach (array_chunk($notices, 200) as $batch) {
                $new = DB::table('crm_activity_notifications')->insertOrIgnore($batch);
                $inserted += $new;
                if ($new) app(\App\Services\CrmRealtime::class)->inbox(array_column($batch, 'recipient_user_id'));
            }
        });

        return $inserted;
    }

    private function notice(int $recipient, string $kind, int $id, string $scheduled, int $version, array $payload, Carbon $now): array
    {
        return [
            'recipient_user_id' => $recipient,
            'kind' => $kind,
            'reference_id' => $id,
            'scheduled_at' => $scheduled,
            'version' => $version,
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }
}
