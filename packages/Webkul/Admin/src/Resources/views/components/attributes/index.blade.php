@php
    $disabledAttributeCodes = $disabledAttributeCodes ?? [];
@endphp

@foreach ($customAttributes as $attribute)
    @php
        $validations = [];
        $value = isset($entity) ? ($entity[$attribute->code] ?? null) : null;
        $isDisabled = in_array($attribute->code, $disabledAttributeCodes, true);

        if ($attribute->is_required && ! $isDisabled) {
            $validations[] = 'required';
        }

        if ($attribute->type == 'price') {
            $validations[] = 'decimal';
        }

        $validations[] = $attribute->validation;

        $validations = implode('|', array_filter($validations));

        if (
            $attribute->code === 'lead_value'
            && is_numeric($value)
            && str_contains((string) $value, '.')
        ) {
            $value = rtrim(rtrim((string) $value, '0'), '.');
        }
    @endphp

    <x-admin::form.control-group class="mb-2.5 w-full">
        <x-admin::form.control-group.label
            for="{{ $attribute->code === 'next_followup_date' && $attribute->type === 'datetime' ? $attribute->code.'-wall' : $attribute->code }}"
            :class="$attribute->is_required && ! $isDisabled ? 'required' : ''"
        >
            {{ $attribute->name }}

            @if ($attribute->type == 'price')
                <span class="currency-code">({{ core()->currencySymbol(config('app.currency')) }})</span>
            @endif
        </x-admin::form.control-group.label>

        @if ($attribute->code === 'next_followup_date' && $attribute->type === 'datetime')
            <v-schedule-zone prospect-zone="{{ app(\Webkul\Lead\Services\UsStateTimezoneService::class)->timezoneFromPerson($entity->person ?? null) }}">
                <x-admin::form.control-group.control
                    type="zoned-datetime"
                    :id="$attribute->code"
                    :name="$attribute->code"
                    :value="old($attribute->code) ?? ($value ? \Carbon\Carbon::parse($value)->format('Y-m-d H:i:s') : '')"
                    :rules="implode('|', array_filter([$validations, 'zoned_datetime']))"
                    :label="$attribute->name"
                    :disabled="$isDisabled"
                />
            </v-schedule-zone>
        @elseif (isset($attribute))
            <x-admin::attributes.edit.index
                :attribute="$attribute"
                :validations="$validations"
                :value="$value"
                :disabled="$isDisabled"
            />
        @endif

        <x-admin::form.control-group.error :control-name="$attribute->code" />
    </x-admin::form.control-group>
@endforeach
