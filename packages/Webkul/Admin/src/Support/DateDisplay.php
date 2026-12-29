<?php

namespace Webkul\Admin\Support;

final class DateDisplay
{
    public static function usesDayFirst(?string $roleName): bool
    {
        $name = mb_strtolower(trim(str_replace(['–', '—'], '-', $roleName ?? '')));

        return in_array($name, ['lge', 'developer'], true)
            || preg_match('/^lge\s*-\s*jobs$/u', $name) === 1;
    }

    public static function dateTimeFormat(?string $roleName): string
    {
        return self::usesDayFirst($roleName) ? 'd/m/Y g:i A' : 'M d, Y g:i A';
    }
}
