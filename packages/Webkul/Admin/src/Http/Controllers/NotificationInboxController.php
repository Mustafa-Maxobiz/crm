<?php

namespace Webkul\Admin\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Webkul\Admin\Services\NotificationInboxService;
use Webkul\Admin\Services\PersonalActivitiesService;
use Webkul\Admin\Support\DateDisplay;
use Webkul\User\Services\ActiveRoleService;
use Webkul\Lead\Services\SalesNotificationCaptureService;

class NotificationInboxController extends Controller
{
    public function __construct(
        private NotificationInboxService $inbox,
        private PersonalActivitiesService $activities,
        private SalesNotificationCaptureService $capture,
    ) {}

    public function index(Request $request): View|JsonResponse
    {
        $request->validate(['filter' => 'nullable|in:all,read,unread', 'cursor' => 'nullable|string|max:1000']);
        $user = auth()->guard('user')->user();
        $filter = ($request->input('filter') ?? 'all');
        $this->capture->capture((int) $user->id);
        $page = $this->inbox->page($user, $filter, $request->filled('cursor') ? 5 : 10);
        $next = $page->nextCursor()?->encode();
        $unread = $this->inbox->unreadCount((int) $user->id);
        $inboxRoute = $request->route()->getName();
        $dateTimeFormat = DateDisplay::dateTimeFormat(app(ActiveRoleService::class)->getActiveRole($user)?->name);

        if ($request->expectsJson() || $request->boolean('ajax')) {
            return response()->json([
                'html' => view('admin::notifications.items', compact('page', 'dateTimeFormat'))->render(),
                'has_more' => $page->hasMorePages(),
                'next_cursor' => $next,
                'unread_count' => $unread,
            ]);
        }

        return view('admin::notifications.index', compact('page', 'next', 'filter', 'unread', 'inboxRoute', 'dateTimeFormat'));
    }

    public function preview(): JsonResponse
    {
        $user = auth()->guard('user')->user();
        $this->capture->capture((int) $user->id);

        return response()->json([
            'count' => $this->inbox->unreadCount((int) $user->id),
            'notifications' => $this->inbox->preview($user),
        ]);
    }

    public function read(string $id): JsonResponse|RedirectResponse
    {
        $this->inbox->markRead((int) auth()->guard('user')->id(), $id);

        return $this->readResponse(__('admin::notifications.marked-read'));
    }

    public function readAll(): JsonResponse|RedirectResponse
    {
        $this->inbox->markAllRead((int) auth()->guard('user')->id());

        return $this->readResponse(__('admin::notifications.marked-all-read'));
    }

    public function activities(Request $request): View
    {
        $request->validate([
            'status' => 'nullable|in:all,scheduled,overdue,in_progress,completed,cancelled',
            'period' => 'nullable|in:all,today,week,month,custom',
            'from' => 'required_if:period,custom|nullable|date_format:Y-m-d',
            'to' => 'required_if:period,custom|nullable|date_format:Y-m-d|after_or_equal:from',
        ]);
        $period = ($request->input('period') ?? 'all');
        $status = ($request->input('status') ?? 'all');
        $now = now();
        [$from, $to] = match ($period) {
            'today' => [$now->toDateString(), $now->toDateString()],
            'week' => [$now->copy()->startOfWeek()->toDateString(), $now->copy()->endOfWeek()->toDateString()],
            'month' => [$now->copy()->startOfMonth()->toDateString(), $now->copy()->endOfMonth()->toDateString()],
            'custom' => [$request->input('from'), $request->input('to')],
            default => [null, null],
        };
        $items = $this->activities->page(auth()->guard('user')->user(), $status, $from ? $from.' 00:00:00' : null, $to ? $to.' 23:59:59' : null);

        $dateTimeFormat = DateDisplay::dateTimeFormat(app(ActiveRoleService::class)->getActiveRole(auth()->guard('user')->user())?->name);

        return view('admin::notifications.activities', compact('items', 'status', 'period', 'from', 'to', 'dateTimeFormat'));
    }

    private function readResponse(string $message): JsonResponse|RedirectResponse
    {
        return request()->expectsJson() ? response()->json(['message' => $message]) : back()->with('success', $message);
    }
}
