<?php

namespace Webkul\MetaLead\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Webkul\MetaLead\Services\MetaLeadProcessorService;

class ProcessMetaLeadWebhookJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public string $leadgenId,
        public ?int $pageId = null,
        public ?array $webhookValue = null,
    ) {}

    public function handle(MetaLeadProcessorService $processor): void
    {
        $processor->process($this->leadgenId, $this->pageId, $this->webhookValue);
    }

    public function backoff(): array
    {
        return [60, 120, 300];
    }
}
