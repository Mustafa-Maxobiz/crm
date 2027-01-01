<?php

namespace Webkul\MetaLead\Services;

use GuzzleHttp\Client;
use Illuminate\Support\Facades\Log;

class MetaGraphApiService
{
    public function __construct(protected Client $client) {}

    public function fetchLeadData(string $leadgenId): ?array
    {
        $data = $this->get($leadgenId, ['fields' => 'id,created_time,field_data,ad_id,form_id,campaign_id']);

        if (! $data || (string) ($data['id'] ?? '') !== $leadgenId || ! is_array($data['field_data'] ?? null)) {
            return null;
        }

        foreach (['form', 'campaign'] as $resource) {
            if (! empty($data[$resource.'_id'])) {
                $data[$resource.'_name'] = $this->get((string) $data[$resource.'_id'], ['fields' => 'name'])['name'] ?? null;
            }
        }

        return $data;
    }

    protected function get(string $path, array $query): ?array
    {
        $token = config('meta_lead.page_access_token');
        if (! $token || ! preg_match('/^\d+(?:\/(?:leadgen_forms|leads))?$/D', $path)) {
            Log::warning('Meta Lead Ads: missing token or invalid resource.');
            return null;
        }

        try {
            $version = config('meta_lead.graph_api_version', 'v21.0');
            $response = $this->client->get("https://graph.facebook.com/{$version}/{$path}", [
                'headers' => ['Authorization' => 'Bearer '.$token],
                'query' => $query,
                'http_errors' => false,
                'allow_redirects' => false,
                'connect_timeout' => 5,
                'timeout' => 20,
            ]);
            $data = json_decode((string) $response->getBody(), true);
            if ($response->getStatusCode() !== 200 || ! is_array($data) || isset($data['error'])) {
                Log::warning('Meta Lead Ads: Graph request failed.', [
                    'http_status' => $response->getStatusCode(),
                    'error_code' => (int) ($data['error']['code'] ?? 0),
                    'error_subcode' => (int) ($data['error']['error_subcode'] ?? 0),
                ]);
                return null;
            }
            return $data;
        } catch (\Throwable) {
            Log::warning('Meta Lead Ads: Graph request failed due to transport error.');
            return null;
        }
    }

    /**
     * Discover recent lead IDs without downloading contact data or following
     * Graph's paging URLs (which may contain access tokens).
     */
    public function recentLeadIds(string $pageId, \DateTimeInterface $cutoff): iterable
    {
        foreach ($this->pages($pageId.'/leadgen_forms', ['fields' => 'id,status']) as $form) {
            if (($form['status'] ?? '') !== 'ACTIVE' || ! preg_match('/^\d+$/D', (string) ($form['id'] ?? ''))) {
                continue;
            }

            foreach ($this->pages($form['id'].'/leads', [
                'fields' => 'id,created_time',
                'filtering' => json_encode([['field' => 'time_created', 'operator' => 'GREATER_THAN_OR_EQUAL', 'value' => $cutoff->getTimestamp()]]),
            ]) as $lead) {
                $time = strtotime($lead['created_time'] ?? '');
                if ($time !== false && $time >= $cutoff->getTimestamp() && preg_match('/^\d+$/D', (string) ($lead['id'] ?? ''))) {
                    yield (string) $lead['id'];
                }
            }
        }
    }

    protected function pages(string $path, array $query): iterable
    {
        $query['limit'] = 100;
        for ($page = 0; $page < 20; $page++) {
            $data = $this->get($path, $query);
            if (! $data || ! is_array($data['data'] ?? null)) {
                throw new \RuntimeException('Meta discovery request failed.');
            }
            yield from $data['data'];
            if (empty($data['paging']['next'])) {
                return;
            }
            $after = $data['paging']['cursors']['after'] ?? null;
            if (! is_string($after) || $after === ($query['after'] ?? null)) {
                throw new \RuntimeException('Meta discovery cursor missing or repeated.');
            }
            $query['after'] = $after;
        }
        throw new \RuntimeException('Meta discovery page limit reached.');
    }

    public function parseFieldData(array $fieldData): array
    {
        $parsed = [
            'full_name' => null,
            'email'     => null,
            'phone'     => null,
        ];

        foreach ($fieldData as $field) {
            $name = strtolower($field['name'] ?? '');
            $value = $field['values'][0] ?? null;

            if (! $value) {
                continue;
            }

            if (in_array($name, ['full_name', 'name', 'first_name'])) {
                $parsed['full_name'] = $parsed['full_name']
                    ? trim($parsed['full_name'].' '.$value)
                    : $value;
            } elseif (in_array($name, ['last_name']) && $parsed['full_name']) {
                $parsed['full_name'] = trim($parsed['full_name'].' '.$value);
            } elseif (in_array($name, ['email', 'email_address'])) {
                $parsed['email'] = $value;
            } elseif (in_array($name, ['phone_number', 'phone', 'mobile', 'contact_number'])) {
                $parsed['phone'] = $value;
            }
        }

        return $parsed;
    }
}
