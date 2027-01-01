<?php

namespace Webkul\Admin\Http\Controllers\Settings;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Webkul\Lead\Models\JobSource;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Webkul\Admin\DataGrids\Settings\JobSourceDataGrid;
use Webkul\Admin\Http\Controllers\Controller;
use Webkul\Lead\Repositories\JobSourceRepository;
use Webkul\Lead\Services\JobApplicationAccessService;

class JobSourceController extends Controller
{
    public function __construct(
        protected JobSourceRepository $jobSourceRepository,
        protected JobApplicationAccessService $accessService,
    ) {}

    public function index(): View|JsonResponse
    {
        abort_unless($this->accessService->canManageJobSources(), 403);

        if (request()->ajax()) {
            return datagrid(JobSourceDataGrid::class)->process();
        }

        return view('admin::settings.job-sources.index', [
            'canCreate' => $this->accessService->canUseJobSourceAction('store'),
            'canApprove' => $this->accessService->canUseJobSourceAction('toggle_visibility'),
        ]);
    }

    public function store(): JsonResponse
    {
        abort_unless(
            $this->accessService->canUseJobSourceAction('store'),
            403
        );

        request()->merge(['name' => is_string(request('name')) ? trim(request('name')) : request('name')]);
        request()->merge(['prefix' => \Webkul\Lead\Services\JobIdentifierService::normalize(request('prefix'))]);
        $data = $this->validate(request(), [
            'prefix' => \Webkul\Lead\Services\JobIdentifierService::sourceRules(),
            'name'       => ['required', 'string', 'max:255', Rule::unique('job_sources', 'name')],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_show'    => ['nullable', 'boolean'],
        ]);

        $visible = request()->has('is_show') ? request()->boolean('is_show') : $this->accessService->canUseJobSourceAction('toggle_visibility');
        abort_if($visible && ! $this->accessService->canUseJobSourceAction('toggle_visibility'), 403);
        try {
            $jobSource = $this->jobSourceRepository->create([
                'name'       => trim($data['name']),
                'prefix' => $data['prefix'],
                'sort_order' => (int) ($data['sort_order'] ?? 0),
                'is_show'    => $visible,
                'proposed_by' => auth()->guard('user')->id(),
                'approved_at' => $visible ? now() : null,
            ]);
        } catch (\Illuminate\Database\UniqueConstraintViolationException $exception) {
            $field = str_contains($exception->getMessage(), 'job_sources_prefix_unique') ? 'prefix' : 'name';
            throw \Illuminate\Validation\ValidationException::withMessages([$field => 'This job source '.$field.' is already in use.']);
        }

        return new JsonResponse([
            'data'    => $jobSource,
            'message' => 'Job source created successfully.',
        ]);
    }

    public function edit(int $id): JsonResponse
    {
        abort_unless(
            $this->accessService->canUseJobSourceAction('update'),
            403
        );

        $jobSource = $this->jobSourceRepository->findOrFail($id);

        return new JsonResponse([
            'data' => $jobSource,
        ]);
    }

    public function update(int $id): JsonResponse
    {
        abort_unless(
            $this->accessService->canUseJobSourceAction('update'),
            403
        );

        request()->merge(['name' => is_string(request('name')) ? trim(request('name')) : request('name')]);
        $data = $this->validate(request(), [
            'name'       => ['required', 'string', 'max:255', Rule::unique('job_sources', 'name')->ignore($id)],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_show'    => ['nullable', 'boolean'],
        ]);

        $jobSource = DB::transaction(function () use ($id, $data) {
            $source = JobSource::query()->lockForUpdate()->findOrFail($id);
            $canApprove = $this->accessService->canUseJobSourceAction('toggle_visibility');
            $changes = [
                'name' => $data['name'],
                'sort_order' => (int) ($data['sort_order'] ?? $source->sort_order),
            ];
            if (request()->has('is_show')) {
                $visible = request()->boolean('is_show');
                abort_if($visible !== $source->is_show && ! $canApprove, 403);
                if ($canApprove) {
                    $changes['is_show'] = $visible;
                    $changes['approved_at'] = $visible ? ($source->approved_at ?? now()) : $source->approved_at;
                }
            }
            $source->update($changes);
            return $source;
        }, 3);

        return new JsonResponse([
            'data'    => $jobSource->fresh(),
            'message' => 'Job source updated successfully.',
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        abort_unless(
            $this->accessService->canUseJobSourceAction('delete'),
            403
        );

        $source = $this->jobSourceRepository->findOrFail($id);
        abort_if($source->jobApplications()->exists(), 409, 'This source is used by applications. Hide it instead.');
        try {
            $this->jobSourceRepository->delete($id);
        } catch (\Illuminate\Database\QueryException $exception) {
            if (($exception->errorInfo[1] ?? null) === 1451) {
                abort(409, 'This source is used by applications. Hide it instead.');
            }
            throw $exception;
        }

        return new JsonResponse([
            'message' => 'Job source deleted successfully.',
        ]);
    }

    public function toggleVisibility(int $id): JsonResponse
    {
        abort_unless(
            $this->accessService->canUseJobSourceAction('toggle_visibility'),
            403
        );

        $jobSource = DB::transaction(function () use ($id) {
            $source = JobSource::query()->lockForUpdate()->findOrFail($id);
            $source->update([
                'is_show' => ! $source->is_show,
                'approved_at' => $source->is_show ? $source->approved_at : ($source->approved_at ?? now()),
            ]);
            return $source;
        }, 3);

        return new JsonResponse([
            'is_show' => (bool) $jobSource->is_show,
            'message' => $jobSource->is_show
                ? 'Job source is now visible in dropdowns.'
                : 'Job source is now hidden from dropdowns.',
        ]);
    }
}
