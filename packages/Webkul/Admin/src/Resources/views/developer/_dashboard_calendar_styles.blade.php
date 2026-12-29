@pushOnce('styles')
        <style>
            .sdr-dashboard-split {
                align-items: start;
            }

            .sdr-dashboard-left-scroll {
                max-height: calc(100vh - 150px);
                overflow-y: auto;
                padding-right: 4px;
            }

            .sdr-dashboard-right-static {
                position: sticky;
                top: 16px;
            }

            .sdr-section-count {
                align-items: center;
                background: #fff;
                border: 1px solid #e5e7eb;
                border-radius: 9999px;
                color: #111827;
                display: inline-flex;
                font-size: 12px;
                font-weight: 700;
                height: 28px;
                justify-content: center;
                min-width: 34px;
                padding: 0 10px;
            }

            .sdr-summary-badge {
                align-items: center;
                border: 1px solid transparent;
                border-radius: 9999px;
                cursor: pointer;
                display: inline-flex;
                font-size: 11px;
                font-weight: 700;
                height: 28px;
                padding: 0 10px;
                transition: all 160ms ease;
                white-space: nowrap;
            }

            .sdr-summary-badge:hover,
            .sdr-summary-badge.active {
                border-color: currentColor;
                box-shadow: 0 0 0 2px rgba(255, 255, 255, 0.8);
            }

            .sdr-summary-badge.meeting {
                background: #dbeafe;
                color: #1d4ed8;
            }

            .sdr-summary-badge.followup {
                background: #fee2e2;
                color: #b91c1c;
            }

            .sdr-summary-badge.total {
                background: #f3f4f6;
                color: #111827;
            }

            .dark .sdr-summary-badge.meeting {
                background: rgba(30, 58, 138, 0.45);
                color: #bfdbfe;
            }

            .dark .sdr-summary-badge.followup {
                background: rgba(127, 29, 29, 0.45);
                color: #fecaca;
            }

            .dark .sdr-summary-badge.total {
                background: rgba(55, 65, 81, 0.6);
                color: #e5e7eb;
            }

            .sdr-row-type-badge {
                align-items: center;
                border-radius: 9999px;
                display: inline-flex;
                font-size: 10px;
                font-weight: 800;
                gap: 5px;
                letter-spacing: 0;
                line-height: 1;
                padding: 5px 8px;
                text-transform: uppercase;
                white-space: nowrap;
            }

            .sdr-row-type-badge::before {
                border-radius: 9999px;
                content: "";
                height: 6px;
                width: 6px;
            }

            .sdr-row-type-badge.followup {
                background: #fee2e2;
                color: #b91c1c;
            }

            .sdr-row-type-badge.followup::before {
                background: #ef4444;
            }

            .sdr-row-type-badge.meeting {
                background: #dbeafe;
                color: #1d4ed8;
            }

            .sdr-row-type-badge.meeting::before {
                background: #2563eb;
            }

            .sdr-row-type-badge.call {
                background: #ccfbf1;
                color: #0f766e;
            }

            .sdr-row-type-badge.call::before {
                background: #14b8a6;
            }

            .sdr-row-type-badge.warm-source {
                background: #fee2e2;
                color: #991b1b;
            }

            .sdr-row-type-badge.warm-source::before {
                background: #dc2626;
            }

            .sdr-row-source-badge {
                align-items: center;
                background: #dbeafe;
                border-radius: 9999px;
                color: #1e3a8a;
                display: inline-flex;
                font-size: 10px;
                font-weight: 700;
                line-height: 1;
                padding: 5px 8px;
                white-space: nowrap;
            }

            .sdr-row-source-badge.warm {
                background: #fecaca;
                color: #7f1d1d;
            }

            .sdr-row-card-warm {
                background: #fff7f7;
                border-color: #fecaca !important;
            }

            .sdr-row-card-warm:hover {
                background: #fee2e2 !important;
                border-color: #ef4444 !important;
            }

            .sdr-row-card-priority {
                border-color: #16a34a !important;
                border-width: 3px !important;
            }

            .sdr-row-card-priority:hover {
                border-color: #15803d !important;
            }

            .sdr-priority-legend-swatch {
                border: 3px solid #16a34a;
                border-radius: 4px;
                display: inline-block;
                flex-shrink: 0;
                height: 14px;
                width: 22px;
            }

            .sdr-row-lead-title {
                cursor: pointer;
                overflow-wrap: anywhere;
                text-decoration: none;
                text-underline-offset: 3px;
            }

            .sdr-row-lead-title:hover {
                text-decoration: underline;
            }

            .sdr-row-time-badge {
                align-items: center;
                align-self: flex-end;
                background: #fff7ed;
                border: 1px solid #fed7aa;
                border-radius: 9999px;
                color: #ea580c;
                display: inline-flex;
                flex-shrink: 0;
                font-size: 11px;
                font-weight: 800;
                height: 28px;
                justify-content: center;
                line-height: 1;
                padding: 0 10px;
                white-space: nowrap;
            }

            .sdr-row-time-badge-us {
                background: #eff6ff;
                border-color: #bfdbfe;
                color: #1d4ed8;
            }

            .sdr-dashboard-calendar-day {
                border-bottom: 1px solid #e5e7eb;
                border-right: 1px solid #e5e7eb;
                min-width: 0;
                overflow: hidden;
                padding: 8px;
            }

            .sdr-dashboard-calendar-scroll {
                overflow-x: auto;
                padding-bottom: 2px;
            }

            .sdr-dashboard-calendar-board {
                border-left: 1px solid #e5e7eb;
                border-top: 1px solid #e5e7eb;
                min-width: 900px;
            }

            .sdr-dashboard-calendar-grid {
                display: grid;
                grid-template-columns: repeat(7, minmax(0, 1fr));
                width: 100%;
            }

            .sdr-dashboard-calendar-weekday-row {
                background: #f3f4f6;
                border-bottom: 1px solid #e5e7eb;
                display: grid;
                grid-template-columns: repeat(7, minmax(0, 1fr));
                width: 100%;
            }

            .sdr-dashboard-calendar-weekday {
                border-right: 1px solid #e5e7eb;
                color: #4b5563;
                font-size: 11px;
                font-weight: 800;
                letter-spacing: 0;
                padding: 8px;
                text-align: center;
                text-transform: uppercase;
            }

            .sdr-dashboard-calendar-day-header {
                align-items: center;
                display: flex;
                gap: 8px;
                justify-content: space-between;
                margin-bottom: 8px;
            }

            .sdr-dashboard-calendar-day-month {
                min-height: 92px;
            }

            .sdr-dashboard-calendar-day-muted {
                background: #e5e7eb;
                color: #6b7280;
            }

            .sdr-dashboard-calendar-day-week {
                min-height: 235px;
            }

            .sdr-dashboard-calendar-events {
                display: grid;
                gap: 6px;
                min-width: 0;
            }

            .sdr-dashboard-calendar-event {
                box-sizing: border-box;
                border-radius: 6px;
                display: grid;
                font-size: 12px;
                gap: 2px;
                grid-template-columns: minmax(0, 1fr);
                line-height: 1.25;
                max-width: 100%;
                min-height: 26px;
                min-width: 0;
                overflow: hidden;
                padding: 5px 7px;
                text-align: left;
                transition: all 160ms ease;
                width: 100%;
            }

            .sdr-dashboard-calendar-event span {
                max-width: 100%;
                min-width: 0;
                overflow: hidden;
            }

            .sdr-dashboard-calendar-event .event-time-type {
                font-weight: 700;
                text-overflow: ellipsis;
                white-space: nowrap;
            }

            .sdr-dashboard-calendar-event .event-title {
                display: -webkit-box;
                line-height: 1.2;
                overflow-wrap: anywhere;
                -webkit-box-orient: vertical;
                -webkit-line-clamp: 2;
            }

            .sdr-dashboard-calendar-event.meeting {
                background: #dbeafe;
                color: #1d4ed8;
            }

            .sdr-dashboard-calendar-event.meeting-attended {
                background: #dcfce7;
                color: #15803d;
                border: 1px solid #22c55e;
            }

            .sdr-dashboard-calendar-event.followup {
                background: #fee2e2;
                color: #b91c1c;
            }

            .sdr-dashboard-calendar-event.assessment {
                background: #ede9fe;
                color: #6d28d9;
            }

            .sdr-dashboard-calendar-event:hover {
                filter: brightness(0.97);
            }

            .dark .sdr-section-count {
                background: #111827;
                border-color: #1f2937;
                color: #e5e7eb;
            }

            .dark .sdr-row-type-badge.followup {
                background: rgba(127, 29, 29, 0.35);
                color: #fca5a5;
            }

            .dark .sdr-row-type-badge.meeting {
                background: rgba(30, 64, 175, 0.35);
                color: #bfdbfe;
            }

            .dark .sdr-dashboard-calendar-event.meeting-attended {
                background: rgba(22, 163, 74, 0.28);
                border-color: #22c55e;
                color: #bbf7d0;
            }

            .dark .sdr-row-type-badge.warm-source {
                background: rgba(127, 29, 29, 0.55);
                color: #fecaca;
            }

            .dark .sdr-row-source-badge {
                background: rgba(30, 58, 138, 0.45);
                color: #bfdbfe;
            }

            .dark .sdr-row-source-badge.warm {
                background: rgba(127, 29, 29, 0.45);
                color: #fecaca;
            }

            .dark .sdr-row-card-warm {
                background: rgba(127, 29, 29, 0.16);
                border-color: rgba(248, 113, 113, 0.35) !important;
            }

            .dark .sdr-row-card-warm:hover {
                background: rgba(127, 29, 29, 0.28) !important;
                border-color: rgba(248, 113, 113, 0.7) !important;
            }

            .dark .sdr-row-card-priority {
                border-color: #22c55e !important;
            }

            .dark .sdr-row-card-priority:hover {
                border-color: #4ade80 !important;
            }

            .dark .sdr-row-time-badge {
                background: rgba(124, 45, 18, 0.28);
                border-color: rgba(251, 146, 60, 0.35);
                color: #fdba74;
            }

            .dark .sdr-row-time-badge-us {
                background: rgba(30, 64, 175, 0.28);
                border-color: rgba(147, 197, 253, 0.35);
                color: #93c5fd;
            }

            .dark .sdr-dashboard-calendar-board,
            .dark .sdr-dashboard-calendar-day,
            .dark .sdr-dashboard-calendar-weekday-row,
            .dark .sdr-dashboard-calendar-weekday {
                border-color: #1f2937;
            }

            .dark .sdr-dashboard-calendar-weekday-row {
                background: #111827;
            }

            .dark .sdr-dashboard-calendar-weekday {
                color: #d1d5db;
            }

            .dark .sdr-dashboard-calendar-day-muted {
                background: #1f2937;
                color: #9ca3af;
            }

            .dark .sdr-dashboard-calendar-event.meeting {
                background: rgba(30, 64, 175, 0.35);
                color: #bfdbfe;
            }

            .dark .sdr-dashboard-calendar-event.assessment {
                background: rgba(109, 40, 217, 0.28);
                color: #ddd6fe;
            }

            .dark .sdr-dashboard-calendar-event.followup {
                background: rgba(127, 29, 29, 0.35);
                color: #fca5a5;
            }

            @media (max-width: 1279px) {
                .sdr-dashboard-left-scroll {
                    max-height: none;
                    overflow-y: visible;
                    padding-right: 0;
                }

                .sdr-dashboard-right-static {
                    position: static;
                }
            }

        </style>
@endPushOnce
