<?php

return [
    /**
     * Dashboard.
     */
    [
        'key'        => 'dashboard',
        'name'       => 'admin::app.acl.dashboard',
        'route'      => 'admin.dashboard.index',
        'sort'       => 1,
        'icon-class' => 'icon-dashboard',
    ],

    /**
     * SDR Dashboard.
     */
    [
        'key'        => 'sdr_dashboard',
        'name'       => 'admin::app.layouts.dashboard',
        'route'      => 'admin.dashboard.sdr',
        'sort'       => 2,
        'icon-class' => 'icon-dashboard',
    ],

    /**
     * BD Executive Dashboard.
     */
    [
        'key'        => 'bde_dashboard',
        'name'       => 'admin::app.layouts.dashboard',
        'route'      => 'admin.dashboard.bde',
        'sort'       => 3,
        'icon-class' => 'icon-dashboard',
    ],

    /**
     * Lead Clouser Dashboard.
     */
    [
        'key'        => 'lead_clouser_dashboard',
        'name'       => 'admin::app.layouts.dashboard',
        'route'      => 'admin.dashboard.lead_clouser',
        'sort'       => 4,
        'icon-class' => 'icon-dashboard',
    ],

    /**
     * LGE Dashboard.
     */
    [
        'key'        => 'lge_dashboard',
        'name'       => 'admin::app.layouts.dashboard',
        'route'      => 'admin.dashboard.lge',
        'sort'       => 5,
        'icon-class' => 'icon-dashboard',
    ],

    /**
     * Data Scraper Dashboard.
     */
    [
        'key'        => 'data_scraper_dashboard',
        'name'       => 'admin::app.layouts.dashboard',
        'route'      => 'admin.dashboard.data_scraper',
        'sort'       => 6,
        'icon-class' => 'icon-dashboard',
    ],

    /** LGE Jobs workspace: exactly three primary screens. */
    [
        'key'        => 'job_applications_dashboard',
        'name'       => 'admin::app.layouts.dashboard',
        'route'      => 'admin.job_applications.dashboard',
        'active-routes' => ['admin.job_applications.dashboard', 'admin.job_applications.team_performance.index', 'admin.job_applications.team_performance.show'],
        'sort'       => 1,
        'icon-class' => 'icon-dashboard',
        'exact'      => true,
    ],
    [
        'key'        => 'job_applications',
        'name'       => 'Leads',
        'route'         => 'admin.job_applications.index',
        'exact'         => true,
        'active-routes' => [
            'admin.job_applications.index',
            'admin.job_applications.create',
            'admin.job_applications.store',
            'admin.job_applications.show',
            'admin.job_applications.edit',
            'admin.job_applications.update',
        ],
        'sort'          => 2,
        'icon-class'    => 'icon-leads',
    ],
    [
        'key'        => 'job_applications_calendar',
        'name'       => 'Calendar',
        'route'      => 'admin.job_applications.calendar',
        'sort'       => 3,
        'icon-class' => 'icon-calendar',
    ],

    [
        'key'        => 'developer_dashboard',
        'name'       => 'admin::app.layouts.dashboard',
        'route'      => 'admin.developer.dashboard',
        'sort'       => 7,
        'icon-class' => 'icon-dashboard',
        'exact'      => true,
    ],
    [
        'key'        => 'developer_activities_index',
        'name'       => 'admin::app.developer.my-activities',
        'route'      => 'admin.developer.activities.index',
        'sort'       => 8,
        'icon-class' => 'icon-activity',
    ],
    [
        'key'        => 'developer_calendar',
        'name'       => 'admin::app.developer.calendar',
        'route'      => 'admin.developer.calendar',
        'sort'       => 9,
        'icon-class' => 'icon-calendar',
    ],
    [
        'key'        => 'developer_notifications',
        'name'       => 'admin::app.developer.notifications-inbox',
        'route'      => 'admin.developer.notifications.index',
        'sort'       => 10,
        'icon-class' => 'icon-notification',
    ],

    /**
     * Leads.
     */
    [
        'key'        => 'leads',
        'name'       => 'admin::app.layouts.leads',
        'route'      => 'admin.leads.index',
        'sort'       => 6,
        'icon-class' => 'icon-leads',
    ],

    /**
     * BD Executive Leads.
     */
    [
        'key'        => 'bde_leads',
        'name'       => 'admin::app.layouts.leads',
        'route'      => 'admin.leads.bde',
        'sort'       => 7,
        'icon-class' => 'icon-leads',
    ],

    /**
     * Lead Clouser Leads.
     */
    [
        'key'        => 'lead_clouser_leads',
        'name'       => 'admin::app.layouts.leads',
        'route'      => 'admin.leads.lead_clouser',
        'sort'       => 8,
        'icon-class' => 'icon-leads',
    ],

    /**
     * SDR Leads.
     */
    [
        'key'        => 'sdr_leads',
        'name'       => 'admin::app.layouts.leads',
        'route'      => 'admin.leads.sdr',
        'sort'       => 9,
        'icon-class' => 'icon-leads',
    ],

    /**
     * LGE Leads.
     */
    [
        'key'        => 'lge_leads',
        'name'       => 'admin::app.layouts.leads',
        'route'      => 'admin.leads.lge',
        'sort'       => 10,
        'icon-class' => 'icon-leads',
    ],



    /**
     * Data Scraper Leads.
     */
    [
        'key'        => 'de_data_scraper_leads',
        'name'       => 'admin::app.layouts.leads',
        'route'      => 'admin.leads.de_data_scraper',
        'sort'       => 11,
        'icon-class' => 'icon-leads',
    ],

    /**
     * Meta Leads.
     */
    [
        'key'        => 'meta_leads',
        'name'       => 'admin::app.layouts.meta-leads',
        'route'      => 'admin.meta_leads.index',
        'sort'       => 10,
        'icon-class' => 'icon-leads',
    ],

    /**
     * LinkedIn Entries.
     */
    [
        'key'        => 'linkedin_entries',
        'name'       => 'LinkedIn',
        'route'      => 'admin.linkedin_entries.index',
        'sort'       => 11,
        'icon-class' => 'icon-leads',
    ],

    /**
     * smrtPhone Call Logs.
     */
    [
        'key'        => 'smrtphone',
        'name'       => 'admin::app.layouts.smrtphone',
        'route'      => 'admin.smrtphone.index',
        'sort'       => 11,
        'icon-class' => 'icon-call',
    ],

    /**
     * Quotes.
     */
    [
        'key'        => 'quotes',
        'name'       => 'admin::app.layouts.quotes',
        'route'      => 'admin.quotes.index',
        'sort'       => 11,
        'icon-class' => 'icon-quote',
    ],

    /**
     * Emails.
     */
    [
        'key'        => 'mail',
        'name'       => 'admin::app.layouts.mail.title',
        'route'      => 'admin.mail.index',
        'params'     => ['route' => 'inbox'],
        'sort'       => 10,
        'icon-class' => 'icon-mail',
    ], [
        'key'        => 'mail.inbox',
        'name'       => 'admin::app.layouts.mail.inbox',
        'route'      => 'admin.mail.index',
        'params'     => ['route' => 'inbox'],
        'sort'       => 2,
        'icon-class' => '',
    ], [
        'key'        => 'mail.draft',
        'name'       => 'admin::app.layouts.mail.draft',
        'route'      => 'admin.mail.index',
        'params'     => ['route' => 'draft'],
        'sort'       => 3,
        'icon-class' => '',
    ], [
        'key'        => 'mail.outbox',
        'name'       => 'admin::app.layouts.mail.outbox',
        'route'      => 'admin.mail.index',
        'params'     => ['route' => 'outbox'],
        'sort'       => 4,
        'icon-class' => '',
    ], [
        'key'        => 'mail.sent',
        'name'       => 'admin::app.layouts.mail.sent',
        'route'      => 'admin.mail.index',
        'params'     => ['route' => 'sent'],
        'sort'       => 4,
        'icon-class' => '',
    ], [
        'key'        => 'mail.trash',
        'name'       => 'admin::app.layouts.mail.trash',
        'route'      => 'admin.mail.index',
        'params'     => ['route' => 'trash'],
        'sort'       => 5,
        'icon-class' => '',
    ],
    // , [
    //     'key'        => 'mail.setting',
    //     'name'       => 'admin::app.layouts.mail.setting',
    //     'route'      => 'admin.mail.index',
    //     'params'     => ['route' => 'setting'],
    //     'sort'       => 5,
    // ]

    /**
     * Activities.
     */
    [
        'key'        => 'activities',
        'name'       => 'admin::app.layouts.activities',
        'route'      => 'admin.activities.index',
        'sort'       => 10,
        'icon-class' => 'icon-activity',
    ],

    /**
     * Contacts.
     */
    [
        'key'        => 'contacts',
        'name'       => 'admin::app.layouts.contacts',
        'route'      => 'admin.contacts.persons.index',
        'sort'       => 11,
        'icon-class' => 'icon-contact',
    ], [
        'key'        => 'contacts.persons',
        'name'       => 'admin::app.layouts.persons',
        'route'      => 'admin.contacts.persons.index',
        'sort'       => 1,
        'icon-class' => '',
    ], [
        'key'        => 'contacts.organizations',
        'name'       => 'admin::app.layouts.organizations',
        'route'      => 'admin.contacts.organizations.index',
        'sort'       => 2,
        'icon-class' => '',
    ], [
        'key'        => 'contacts.teams',
        'name'       => 'admin::app.layouts.teams',
        'route'      => 'admin.contacts.teams.index',
        'sort'       => 3,
        'icon-class' => '',
    ],

    /**
     * Products.
     */
    [
        'key'        => 'products',
        'name'       => 'admin::app.layouts.products',
        'route'      => 'admin.products.index',
        'sort'       => 12,
        'icon-class' => 'icon-product',
    ],

    /**
     * Settings.
     */
    [
        'key'        => 'settings',
        'name'       => 'admin::app.layouts.settings',
        'route'      => 'admin.settings.index',
        'sort'       => 13,
        'icon-class' => 'icon-setting',
    ], [
        'key'        => 'settings.user',
        'name'       => 'admin::app.layouts.user',
        'route'      => 'admin.settings.groups.index',
        'info'       => 'admin::app.layouts.user-info',
        'sort'       => 1,
        'icon-class' => 'icon-settings-group',
    ], [
        'key'        => 'settings.user.groups',
        'name'       => 'admin::app.layouts.groups',
        'info'       => 'admin::app.layouts.groups-info',
        'route'      => 'admin.settings.groups.index',
        'sort'       => 1,
        'icon-class' => 'icon-settings-group',
    ], [
        'key'        => 'settings.user.roles',
        'name'       => 'admin::app.layouts.roles',
        'info'       => 'admin::app.layouts.roles-info',
        'route'      => 'admin.settings.roles.index',
        'sort'       => 2,
        'icon-class' => 'icon-role',
    ], [
        'key'        => 'settings.user.users',
        'name'       => 'admin::app.layouts.users',
        'info'       => 'admin::app.layouts.users-info',
        'route'      => 'admin.settings.users.index',
        'sort'       => 3,
        'icon-class' => 'icon-user',
    ], [
        'key'        => 'settings.user.working_hours',
        'name'       => 'admin::app.layouts.working-hours',
        'info'       => 'admin::app.layouts.working-hours-info',
        'route'      => 'admin.settings.working_hours.index',
        'sort'       => 4,
        'icon-class' => 'icon-calendar',
    ], [
        'key'        => 'settings.lead',
        'name'       => 'admin::app.layouts.lead',
        'info'       => 'admin::app.layouts.lead-info',
        'route'      => 'admin.settings.pipelines.index',
        'sort'       => 2,
        'icon-class' => '',
    ], [
        'key'        => 'settings.lead.pipelines',
        'name'       => 'admin::app.layouts.pipelines',
        'info'       => 'admin::app.layouts.pipelines-info',
        'route'      => 'admin.settings.pipelines.index',
        'sort'       => 1,
        'icon-class' => 'icon-settings-pipeline',
    ], [
        'key'        => 'settings.lead.sources',
        'name'       => 'admin::app.layouts.sources',
        'info'       => 'admin::app.layouts.sources-info',
        'route'      => 'admin.settings.sources.index',
        'sort'       => 2,
        'icon-class' => 'icon-settings-sources',
    ], [
        'key'        => 'settings.lead.types',
        'name'       => 'admin::app.layouts.types',
        'info'       => 'admin::app.layouts.types-info',
        'route'      => 'admin.settings.types.index',
        'sort'       => 3,
        'icon-class' => 'icon-settings-type',
    ], [
        'key'        => 'settings.lead.industries',
        'name'       => 'admin::app.layouts.industries',
        'info'       => 'admin::app.layouts.industries-info',
        'route'      => 'admin.settings.industries.index',
        'sort'       => 4,
        'icon-class' => 'icon-settings-type',
    ], [
        'key'        => 'settings.lead.services_offered',
        'name'       => 'admin::app.layouts.services-offered',
        'info'       => 'admin::app.layouts.services-offered-info',
        'route'      => 'admin.settings.services_offered.index',
        'sort'       => 5,
        'icon-class' => 'icon-settings-type',
    ], [
        'key'        => 'settings.lead.job_sources',
        'name'       => 'Job Sources',
        'info'       => 'Manage job platform sources and dropdown visibility for Job Applications.',
        'route'      => 'admin.settings.job_sources.index',
        'sort'       => 6,
        'icon-class' => 'icon-settings-sources',
    ], [
        'key'        => 'settings.lead.archived_leads',
        'name'       => 'admin::app.layouts.archived-leads',
        'info'       => 'admin::app.layouts.archived-leads-info',
        'route'      => 'admin.settings.archived_leads.index',
        'sort'       => 6,
        'icon-class' => 'icon-archive',
    ], [
        'key'        => 'settings.lead.deleted_leads',
        'name'       => 'admin::app.layouts.deleted-leads',
        'info'       => 'admin::app.layouts.deleted-leads-info',
        'route'      => 'admin.settings.deleted_leads.index',
        'sort'       => 7,
        'icon-class' => 'icon-delete',
    ], [
        'key'        => 'settings.lead.followup_schedule',
        'name'       => 'admin::app.layouts.followup-schedule',
        'info'       => 'admin::app.layouts.followup-schedule-info',
        'route'      => 'admin.settings.followup_schedule.index',
        'sort'       => 8,
        'icon-class' => 'icon-calendar',
    ], [
        'key'        => 'settings.warehouse',
        'name'       => 'admin::app.layouts.warehouse',
        'info'       => 'admin::app.layouts.warehouses-info',
        'route'      => 'admin.settings.pipelines.index',
        'icon-class' => '',
        'sort'       => 2,
    ], [
        'key'        => 'settings.warehouse.warehouses',
        'name'       => 'admin::app.layouts.warehouses',
        'info'       => 'admin::app.layouts.warehouses-info',
        'route'      => 'admin.settings.warehouses.index',
        'sort'       => 1,
        'icon-class' => 'icon-settings-warehouse',
    ], [
        'key'        => 'settings.automation',
        'name'       => 'admin::app.layouts.automation',
        'info'       => 'admin::app.layouts.automation-info',
        'route'      => 'admin.settings.attributes.index',
        'sort'       => 3,
        'icon-class' => '',
    ], [
        'key'        => 'settings.automation.attributes',
        'name'       => 'admin::app.layouts.attributes',
        'info'       => 'admin::app.layouts.attributes-info',
        'route'      => 'admin.settings.attributes.index',
        'sort'       => 1,
        'icon-class' => 'icon-attribute',
    ], [
        'key'        => 'settings.automation.email_templates',
        'name'       => 'admin::app.layouts.email-templates',
        'info'       => 'admin::app.layouts.email-templates-info',
        'route'      => 'admin.settings.email_templates.index',
        'sort'       => 2,
        'icon-class' => 'icon-settings-mail',
    ], [
        'key'        => 'settings.automation.events',
        'name'       => 'admin::app.layouts.events',
        'info'       => 'admin::app.layouts.events-info',
        'route'      => 'admin.settings.marketing.events.index',
        'sort'       => 2,
        'icon-class' => 'icon-calendar',
    ], [
        'key'        => 'settings.automation.campaigns',
        'name'       => 'admin::app.layouts.campaigns',
        'info'       => 'admin::app.layouts.campaigns-info',
        'route'      => 'admin.settings.marketing.campaigns.index',
        'sort'       => 2,
        'icon-class' => 'icon-note',
    ], [
        'key'        => 'settings.automation.webhooks',
        'name'       => 'admin::app.layouts.webhooks',
        'info'       => 'admin::app.layouts.webhooks-info',
        'route'      => 'admin.settings.webhooks.index',
        'sort'       => 2,
        'icon-class' => 'icon-settings-webhooks',
    ], [
        'key'        => 'settings.automation.workflows',
        'name'       => 'admin::app.layouts.workflows',
        'info'       => 'admin::app.layouts.workflows-info',
        'route'      => 'admin.settings.workflows.index',
        'sort'       => 3,
        'icon-class' => 'icon-settings-flow',
    ],
    [
        'key'        => 'settings.automation.data_transfer',
        'name'       => 'admin::app.layouts.data_transfer',
        'info'       => 'admin::app.layouts.data_transfer_info',
        'route'      => 'admin.settings.data_transfer.imports.index',
        'sort'       => 4,
        'icon-class' => 'icon-download',
    ], [
        'key'        => 'settings.other_settings',
        'name'       => 'admin::app.layouts.other-settings',
        'info'       => 'admin::app.layouts.other-settings-info',
        'route'      => 'admin.settings.tags.index',
        'sort'       => 4,
        'icon-class' => 'icon-settings',
    ], [
        'key'        => 'settings.other_settings.tags',
        'name'       => 'admin::app.layouts.tags',
        'info'       => 'admin::app.layouts.tags-info',
        'route'      => 'admin.settings.tags.index',
        'sort'       => 1,
        'icon-class' => 'icon-settings-tag',
    ], [
        'key'        => 'settings.other_settings.linkedin_profiles',
        'name'       => 'LinkedIn Profiles',
        'info'       => 'Manage LinkedIn working profiles and user assignments',
        'route'      => 'admin.settings.linkedin_profiles.index',
        'sort'       => 2,
        'icon-class' => 'icon-settings-user',
    ],

    /**
     * Configuration.
     */
    [
        'key'        => 'configuration',
        'name'       => 'admin::app.layouts.configuration',
        'route'      => 'admin.configuration.index',
        'sort'       => 14,
        'icon-class' => 'icon-configuration',
    ],

];
