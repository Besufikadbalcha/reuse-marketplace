<?php

namespace App\Http\Requests;

use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SellerAnalyticsRequest extends FormRequest
{
    public const PERIOD_7_DAYS = '7';

    public const PERIOD_30_DAYS = '30';

    public const PERIOD_90_DAYS = '90';

    public const PERIOD_ALL_TIME = 'all';

    public const PERIOD_CUSTOM = 'custom';

    public const MAX_CUSTOM_RANGE_DAYS = 365;

    /** @var array<string, string> */
    public const PERIODS = [
        self::PERIOD_7_DAYS => 'Last 7 days',
        self::PERIOD_30_DAYS => 'Last 30 days',
        self::PERIOD_90_DAYS => 'Last 90 days',
        self::PERIOD_ALL_TIME => 'All time',
        self::PERIOD_CUSTOM => 'Custom range',
    ];

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        if ($this->input('period') === null) {
            $this->merge(['period' => self::PERIOD_30_DAYS]);
        }

        foreach (['from', 'to'] as $field) {
            $value = $this->input($field);

            if (is_string($value)) {
                $trimmedValue = trim($value);

                $this->merge([$field => $trimmedValue === '' ? null : $trimmedValue]);
            }
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'period' => ['required', 'string', Rule::in(array_keys(self::PERIODS))],
            'from' => [
                'nullable',
                'required_if:period,custom',
                'date_format:Y-m-d',
                'before_or_equal:to',
            ],
            'to' => [
                'nullable',
                'required_if:period,custom',
                'date_format:Y-m-d',
                'after_or_equal:from',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'period.in' => __('Select a valid date range.'),
            'from.required_if' => __('The start date is required for a custom range.'),
            'to.required_if' => __('The end date is required for a custom range.'),
            'from.date_format' => __('Enter a valid start date in Y-m-d format.'),
            'to.date_format' => __('Enter a valid end date in Y-m-d format.'),
            'from.before_or_equal' => __('The start date must be on or before the end date.'),
            'to.after_or_equal' => __('The end date must be on or after the start date.'),
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->input('period') !== self::PERIOD_CUSTOM || $validator->errors()->isNotEmpty()) {
                    return;
                }

                $from = Carbon::createFromFormat('!Y-m-d', (string) $this->input('from'));
                $to = Carbon::createFromFormat('!Y-m-d', (string) $this->input('to'));

                if ($from->isAfter(today())) {
                    $validator->errors()->add('from', __('The start date may not be in the future.'));
                }

                if ($to->isAfter(today())) {
                    $validator->errors()->add('to', __('The end date may not be in the future.'));
                }

                if ($from->diffInDays($to) > self::MAX_CUSTOM_RANGE_DAYS) {
                    $validator->errors()->add(
                        'to',
                        __('The custom date range may not exceed 365 days.'),
                    );
                }
            },
        ];
    }
}
