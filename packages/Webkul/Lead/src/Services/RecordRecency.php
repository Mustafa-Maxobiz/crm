<?php

namespace Webkul\Lead\Services;

/**
 * The newest recorded change, rather than the original creation/application date.
 *
 * Linked activity timestamps are included even when a write does not touch the
 * parent. These correlated lookups use the indexed parent foreign keys. Only
 * fixed internal SQL expressions are returned; request values never enter SQL.
 */
final class RecordRecency
{
    public const SORT_KEY = 'recent_activity';

    public static function sales(): string
    {
        return self::greatest([
            'COALESCE(leads.updated_at, leads.created_at)',
            '(SELECT MAX(COALESCE(a.updated_at, a.created_at))
                FROM lead_activities la JOIN activities a ON a.id = la.activity_id
                WHERE la.lead_id = leads.id)',
            // A newly recorded email is an activity; merely reading one is not.
            '(SELECT MAX(e.created_at) FROM emails e WHERE e.lead_id = leads.id)',
        ]);
    }

    public static function jobs(): string
    {
        return self::greatest([
            'COALESCE(job_applications.updated_at, job_applications.created_at)',
            '(SELECT MAX(COALESCE(a.updated_at, a.created_at))
                FROM job_application_activities ja JOIN activities a ON a.id = ja.activity_id
                WHERE ja.job_application_id = job_applications.id)',
            '(SELECT MAX(COALESCE(d.updated_at, d.created_at))
                FROM developer_job_activities d WHERE d.job_application_id = job_applications.id)',
            '(SELECT MAX(COALESCE(f.updated_at, f.created_at))
                FROM job_application_follow_ups f WHERE f.job_application_id = job_applications.id)',
        ]);
    }

    private static function greatest(array $expressions): string
    {
        // GREATEST returns NULL if *any* argument is NULL; records without
        // activities must still sort by their own timestamp.
        return 'GREATEST('.implode(', ', array_map(
            static fn (string $expression): string => "COALESCE($expression, '1970-01-01 00:00:00')",
            $expressions
        )).')';
    }
}
