<?php

namespace Webkul\Admin\Http\Middleware;

use Illuminate\Support\Facades\Route;
use Webkul\User\Services\ActiveRoleService;

class Bouncer
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  string|null  $guard
     * @return mixed
     */
    public function handle($request, \Closure $next, $guard = 'user')
    {
        if (! auth()->guard($guard)->check()) {
            return redirect()->route('admin.session.create');
        }

        /**
         * If user status is changed by admin. Then session should be
         * logged out.
         */
        if (! (bool) auth()->guard($guard)->user()->status) {
            auth()->guard($guard)->logout();

            session()->flash('error', __('admin::app.errors.401'));

            return redirect()->route('admin.session.create');
        }

        $activeRoleService = app(ActiveRoleService::class);
        $user = auth()->guard($guard)->user();

        if ($activeRoleService->requiresRoleSelection($user)) {
            if (! $request->routeIs('admin.session.role.*') && ! $request->routeIs('admin.session.destroy')) {
                return redirect()->route('admin.session.role.create');
            }
        } else {
            $activeRoleService->applyActiveRole($user);
        }

        /**
         * If somehow the user deleted all permissions, then it should be
         * auto logged out and need to contact the administrator again.
         */
        if (! $request->routeIs('admin.session.role.*') && $this->isPermissionsEmpty()) {
            auth()->guard($guard)->logout();

            session()->flash('error', __('admin::app.errors.401'));

            return redirect()->route('admin.session.create');
        }

        return $next($request);
    }

    /**
     * Check for user, if they have empty permissions or not except admin.
     *
     * @return bool
     */
    public function isPermissionsEmpty()
    {
        $user = auth()->guard('user')->user();
        $role = app(ActiveRoleService::class)->getActiveRole($user) ?? $user?->role;

        if (! $role) {
            abort(401, 'This action is unauthorized.');
        }

        if ($role->permission_type === 'all') {
            return false;
        }

        if ($role->permission_type !== 'all' && empty($role->permissions)) {
            return true;
        }

        $this->checkIfAuthorized();

        return false;
    }

    /**
     * Check authorization.
     *
     * @return null
     */
    public function checkIfAuthorized()
    {
        $roles = acl()->getRoles();

        // The shared landing route must be reachable for these role scoped
        // workspaces so DashboardController can redirect to their authorized
        // module. This does not grant permission to render the admin dashboard.
        if (Route::currentRouteName() === 'admin.dashboard.index' && $this->usesScopedDashboardLanding()) {
            return;
        }

        // LGE Jobs reuses the LGE dashboard Vue components and their JSON endpoints.
        // The controller validates the active LGE Jobs role and applies the Jobs visibility scope.
        if (
            in_array(Route::currentRouteName(), [
                'admin.dashboard.call_summary',
                'admin.dashboard.lead_sections',
                'admin.dashboard.calendar_events',
            ], true)
            && bouncer()->hasPermission('job_applications_dashboard')
        ) {
            return;
        }

        // Developers use the shared role dashboard calendar API, but their
        // access is scoped to assigned Developer Job Activities rather than
        // the generic Sales dashboard-calendar permission.
        if (
            Route::currentRouteName() === 'admin.dashboard.calendar_events'
            && (app(\Webkul\Lead\Services\DeveloperJobActivityService::class)->isDeveloper()
                || bouncer()->hasPermission('job_applications_today_calendar')
                || bouncer()->hasPermission('job_applications_calendar'))
        ) {
            return;
        }

        if (
            Route::currentRouteName() === 'admin.activities.store'
            && $this->isLeadMeetingStageWorkflowRequest()
        ) {
            return;
        }

        if (
            str_starts_with((string) Route::currentRouteName(), 'admin.settings.job_sources.')
            && app(\Webkul\Lead\Services\JobApplicationAccessService::class)->canUseJobSourceAction(str_replace('admin.settings.job_sources.', '', (string) Route::currentRouteName()))
        ) {
            return;
        }

        if (isset($roles[Route::currentRouteName()])) {
            bouncer()->allow($roles[Route::currentRouteName()]);
        }
    }

    protected function usesScopedDashboardLanding(): bool
    {
        $role = app(ActiveRoleService::class)->getActiveRole(auth()->guard('user')->user());
        $name = mb_strtolower(trim(str_replace(['–', '—'], '-', (string) ($role?->name ?? ''))));

        return $name === 'developer' || preg_match('/^lge\s*-\s*jobs$/u', $name) === 1;
    }

    /**
     * Allow the lead Meeting-stage workflow to create its required meeting
     * activity without granting the role general activities.create access.
     */
    protected function isLeadMeetingStageWorkflowRequest(): bool
    {
        if (! request()->boolean('stage_meeting')) {
            return false;
        }

        $leadId = (int) request()->input('lead_id');
        $targetStageId = (int) request()->input('lead_pipeline_stage_id');

        if (! $leadId || ! $targetStageId) {
            return false;
        }

        $sourceAccessService = app(\Webkul\Lead\Services\SourceAccessService::class);

        if (! (
            $sourceAccessService->isBdeUser()
            || $sourceAccessService->isSdrUser()
            || $sourceAccessService->isLgeUser()
            || $sourceAccessService->isDeDataScraperUser()
        )) {
            return false;
        }

        $lead = app(\Webkul\Lead\Repositories\LeadRepository::class)
            ->getModel()
            ->newQuery()
            ->with('pipeline.stages')
            ->find($leadId);

        if (! $lead || ! $sourceAccessService->canEditLead($lead)) {
            return false;
        }

        $targetStage = $lead->pipeline?->stages
            ?->firstWhere('id', $targetStageId);

        return $targetStage?->code === 'meeting';
    }
}
