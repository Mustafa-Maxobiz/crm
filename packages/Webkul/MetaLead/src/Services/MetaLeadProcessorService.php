<?php

namespace Webkul\MetaLead\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Webkul\Lead\Repositories\LeadRepository;
use Webkul\Lead\Repositories\PipelineRepository;
use Webkul\Lead\Repositories\SourceRepository;
use Webkul\Lead\Repositories\TypeRepository;
use Webkul\MetaLead\Models\MetaLead;
use Webkul\MetaLead\Repositories\MetaLeadRepository;

class MetaLeadProcessorService
{
    public function __construct(
        protected MetaLeadRepository $metaLeadRepository,
        protected MetaGraphApiService $graphApiService,
        protected MetaDuplicateChecker $duplicateChecker,
        protected MetaLeadNotificationService $notificationService,
        protected LeadRepository $leadRepository,
        protected PipelineRepository $pipelineRepository,
        protected SourceRepository $sourceRepository,
        protected TypeRepository $typeRepository,
    ) {}

    public function process(string $leadgenId, ?int $pageId = null, ?array $webhookValue = null): ?MetaLead
    {
        if (! preg_match('/^\d+$/D', $leadgenId) || ($pageId && config('meta_lead.page_id') && (string) $pageId !== (string) config('meta_lead.page_id'))) {
            return null;
        }

        $record = DB::transaction(function () use ($leadgenId, $webhookValue) {
            DB::table('meta_lead_import_locks')->where('id', 1)->lockForUpdate()->first();
            if (DB::table('meta_lead_import_tombstones')->where('leadgen_id', $leadgenId)->exists()) {
                return null;
            }
            return MetaLead::query()->firstOrCreate(['leadgen_id' => $leadgenId], [
                'status' => MetaLead::STATUS_NEW,
                'import_status' => $leadgenId === '444444444444' ? 'ignored' : 'pending',
                'received_at' => now(),
                'raw_payload' => ['webhook' => $webhookValue],
            ]);
        });
        if (! $record) {
            return null;
        }

        $attempt = DB::transaction(function () use ($record) {
            $row = MetaLead::query()->lockForUpdate()->find($record->id);
            if (! $row) {
                return null;
            }
            if (! in_array($row->import_status, ['pending', 'processing'], true)) {
                return null;
            }
            if ($row->import_status === 'processing' && $row->processing_started_at?->gt(now()->subMinutes(5))) {
                return null;
            }
            if ($row->import_attempts >= 8) {
                $row->update(['import_status' => 'failed', 'last_import_error' => 'attempts_exhausted', 'processing_started_at' => null, 'next_retry_at' => null]);
                return null;
            }
            $row->update([
                'import_status' => 'processing',
                'import_attempts' => $row->import_attempts + 1,
                'processing_started_at' => now(),
                'next_retry_at' => null,
            ]);
            return $row->import_attempts;
        });

        if ($attempt === null) {
            return null;
        }

        $reason = 'graph_fetch_failed';
        try {
            $graphData = $this->graphApiService->fetchLeadData($leadgenId);
            if (! $graphData) {
                throw new \RuntimeException('Graph data unavailable.');
            }
            $reason = 'crm_import_failed';
            $fields = $this->graphApiService->parseFieldData($graphData['field_data'] ?? []);
            $receivedAt = ! empty($graphData['created_time']) ? Carbon::parse($graphData['created_time'])->utc()->setTimezone(config('app.timezone')) : now();

            $metaLead = DB::transaction(function () use ($record, $attempt, $fields, $graphData, $receivedAt) {
                // Serialize final duplicate detection and CRM creation, not network requests.
                DB::table('meta_lead_import_locks')->where('id', 1)->lockForUpdate()->first();
                $row = MetaLead::query()->lockForUpdate()->find($record->id);
                if (! $row) {
                    return null;
                }
                if ($row->import_status !== 'processing' || $row->import_attempts !== $attempt) {
                    return null;
                }
                $duplicate = $this->duplicateChecker->findDuplicate($fields['phone'], $fields['email']);
                $lead = $duplicate ? null : $this->createCrmLead($fields, $graphData, $receivedAt);
                if (! $duplicate && ! $lead?->id) {
                    throw new \RuntimeException('CRM lead creation failed.');
                }
                $row->update([
                    'full_name' => $fields['full_name'],
                    'phone' => $fields['phone'],
                    'email' => $fields['email'],
                    'campaign_name' => $graphData['campaign_name'] ?? null,
                    'form_name' => $graphData['form_name'] ?? null,
                    'is_duplicate' => (bool) $duplicate,
                    'duplicate_of_id' => $duplicate?->id,
                    'lead_id' => $lead?->id,
                    'raw_payload' => $graphData,
                    'received_at' => $receivedAt,
                    'import_status' => $duplicate ? 'duplicate' : 'imported',
                    'processing_started_at' => null,
                    'next_retry_at' => null,
                    'last_import_error' => null,
                ]);
                return $row;
            }, 3);
        } catch (\Throwable) {
            // Never expose raw Graph/DB exceptions (which may contain credentials or PII).
            MetaLead::query()->whereKey($record->id)->where('import_status', 'processing')
                ->where('import_attempts', $attempt)->update([
                    'import_status' => $attempt >= 8 ? 'failed' : 'pending',
                    'next_retry_at' => $attempt >= 8 ? null : now()->addSeconds(min(3600, 60 * (2 ** ($attempt - 1)))),
                    'last_import_error' => $reason,
                    'processing_started_at' => null,
                ]);
            Log::warning('Meta Lead Ads: import attempt failed.', ['meta_lead_id' => $record->id, 'reason' => $reason, 'attempt' => $attempt]);
            throw new \RuntimeException('Meta lead import failed: '.$reason);
        }

        if ($metaLead?->import_status === 'imported') {
            try {
                $this->notificationService->notifyTeam($metaLead->fresh('users'));
            } catch (\Throwable) {
                Log::warning('Meta Lead Ads: notification failed.', ['meta_lead_id' => $metaLead->id]);
            }
        }

        return $metaLead;
    }

    protected function createCrmLead(array $fields, array $graphData, Carbon $receivedAt)
    {
        $pipeline = $this->pipelineRepository->getDefaultPipeline();
        $stage = $pipeline?->stages()->where('code', 'new')->first() ?? $pipeline?->stages()->orderBy('sort_order')->first();
        $source = $this->sourceRepository->findOneByField('name', config('meta_lead.lead_source_name'));
        if (! $pipeline || ! $stage || ! $source) {
            throw new \RuntimeException('Meta import pipeline, stage or source is not configured.');
        }
        $type = $this->typeRepository->first();

        $person = [];

        if ($fields['full_name']) {
            $person['name'] = $fields['full_name'];
        }

        if ($fields['email']) {
            $person['emails'] = [['value' => $fields['email'], 'label' => 'work']];
        }

        if ($fields['phone']) {
            $person['contact_numbers'] = [['value' => $fields['phone'], 'label' => 'work']];
        }

        $title = $fields['full_name']
            ? 'Meta Lead: '.$fields['full_name']
            : 'Meta Lead from '.($graphData['form_name'] ?? 'Lead Form');

        $description = collect([
            'Campaign' => $graphData['campaign_name'] ?? null,
            'Form'     => $graphData['form_name'] ?? null,
            'Source'   => config('meta_lead.lead_source_name'),
            'Received' => $receivedAt->toDateTimeString(),
        ])->filter()->map(fn ($value, $key) => "{$key}: {$value}")->implode("\n");

        $data = [
            'entity_type'            => 'leads',
            'title'                  => $title,
            'description'            => $description,
            'status'                 => 1,
            'lead_value'             => 0,
            'lead_pipeline_id'       => $pipeline->id,
            'lead_pipeline_stage_id' => $stage->id,
            'lead_source_id'         => $source?->id,
            'lead_type_id'           => $type?->id,
            'source_link'            => $graphData['id'] ?? null,
            'person'                 => $person,
        ];

        Event::dispatch('lead.create.before');

        $lead = $this->leadRepository->create($data);

        Event::dispatch('lead.create.after', $lead);

        return $lead;
    }

}
