<?php

namespace Webkul\Lead\Services;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Webkul\Lead\Models\JobSource;
use Webkul\User\Models\User;

class JobIdentifierService
{
    public static function normalize(mixed $value): mixed
    {
        return is_string($value) ? strtoupper(trim($value)) : $value;
    }

    public static function sourceRules(): array
    {
        return ['required', 'string', 'max:12', 'regex:/^[A-Z][A-Z0-9]*$/D', 'not_in:NOSRC', 'unique:job_sources,prefix'];
    }

    private function initials(User $user): string
    {
        $words = preg_split('/[^A-Za-z0-9]+/', Str::ascii($user->name), -1, PREG_SPLIT_NO_EMPTY);
        return substr(strtoupper(implode('', array_map(fn ($word) => $word[0], $words))), 0, 6) ?: 'DEV';
    }

    public function previewDeveloperPrefix(User $user): string
    {
        if ($user->job_developer_prefix) {
            return $user->job_developer_prefix;
        }
        $code = $this->initials($user).$user->id;
        while (DB::table('users')->where('job_developer_prefix', $code)->where('id', '!=', $user->id)->exists()) {
            $code .= 'X';
        }
        return $code;
    }

    public function ensureDeveloperPrefix(int $userId, bool $preferInitials = false): string
    {
        return DB::transaction(function () use ($userId, $preferInitials) {
            $user = User::query()->lockForUpdate()->findOrFail($userId);
            if ($user->job_developer_prefix) {
                return $user->job_developer_prefix;
            }
            $base = $this->initials($user);
            $code = $preferInitials && $base !== 'NODEV' ? $base : $base.$user->id;
            while (true) {
                try {
                    DB::table('users')->where('id', $userId)->update(['job_developer_prefix' => $code]);
                    return $code;
                } catch (UniqueConstraintViolationException $exception) {
                    $code = $code === $base ? $base.$userId : $code.'X';
                    if (strlen($code) > 32) {
                        throw $exception;
                    }
                }
            }
        });
    }

    public function forNewApplication(array $data): array
    {
        $suffix = self::normalize($data['external_job_id'] ?? null);
        if (! is_string($suffix) || ! preg_match('/^[A-Z0-9][A-Z0-9-]{0,79}$/D', $suffix) || str_starts_with($suffix, 'LEGACY-')) {
            throw ValidationException::withMessages(['external_job_id' => 'Enter a Job ID of up to 80 letters, digits or hyphens. LEGACY- is reserved.']);
        }
        $source = JobSource::query()->find($data['job_source_id'] ?? null);
        if (! $source) {
            throw ValidationException::withMessages(['job_source_id' => 'Select a job source.']);
        }
        $developer = app(DeveloperJobActivityService::class)->developerUsers()->find($data['developer_profile_user_id'] ?? null);
        if (! $developer) {
            throw ValidationException::withMessages(['developer_profile_user_id' => 'Select an active Developer account.']);
        }
        $prefix = $this->ensureDeveloperPrefix($developer->id);
        $data['developer_profile'] = $developer->name;
        $data['external_job_id'] = $suffix;
        $data['job_id'] = $source->prefix.'_'.$prefix.'_'.$suffix;
        return $data;
    }
}
