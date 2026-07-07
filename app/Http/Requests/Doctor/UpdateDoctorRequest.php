<?php

namespace App\Http\Requests\Doctor;

use App\Enums\DoctorStatus;
use App\Models\Doctor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDoctorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('doctor')) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Doctor $doctor */
        $doctor = $this->route('doctor');

        return [
            'user_id' => ['nullable', 'integer', Rule::exists('users', 'id'), Rule::unique('doctors', 'user_id')->ignore($doctor->id)],
            'code' => ['nullable', 'string', 'max:50', 'alpha_dash', Rule::unique('doctors', 'code')->ignore($doctor->id)],
            'name' => ['required', 'string', 'max:150'],
            'specialization' => ['nullable', 'string', 'max:100'],
            'sip_number' => ['required', 'string', 'max:100', Rule::unique('doctors', 'sip_number')->ignore($doctor->id)],
            'str_number' => ['required', 'string', 'max:100', Rule::unique('doctors', 'str_number')->ignore($doctor->id)],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:150'],
            'service_fee' => ['required', 'numeric', 'min:0', 'max:999999999999.99'],
            'status' => ['required', Rule::enum(DoctorStatus::class)],
            'notes' => ['nullable', 'string', 'max:1000'],
            'schedules' => ['required', 'array', 'min:1'],
            'schedules.*.branch_id' => ['required', 'integer', Rule::exists('branches', 'id')],
            'schedules.*.day_of_week' => ['required', 'integer', 'between:0,6'],
            'schedules.*.start_time' => ['required', 'date_format:H:i'],
            'schedules.*.end_time' => ['required', 'date_format:H:i'],
            'schedules.*.quota' => ['nullable', 'integer', 'min:1', 'max:500'],
            'schedules.*.is_active' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $seen = [];

            collect($this->input('schedules', []))->each(function (array $schedule, int $index) use (&$seen, $validator): void {
                $startTime = $schedule['start_time'] ?? null;
                $endTime = $schedule['end_time'] ?? null;

                if ($startTime !== null && $endTime !== null && $endTime <= $startTime) {
                    $validator->errors()->add("schedules.{$index}.end_time", 'Jam selesai harus setelah jam mulai.');
                }

                $key = implode('|', [
                    $schedule['branch_id'] ?? '',
                    $schedule['day_of_week'] ?? '',
                    $startTime ?? '',
                    $endTime ?? '',
                ]);

                if (isset($seen[$key])) {
                    $validator->errors()->add("schedules.{$index}.start_time", 'Jadwal praktik duplikat.');
                }

                $seen[$key] = true;
            });
        });
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => $this->input('code') ? str($this->input('code'))->upper()->replace(' ', '-')->toString() : null,
            'sip_number' => str($this->input('sip_number'))->upper()->replace(' ', '-')->toString(),
            'str_number' => str($this->input('str_number'))->upper()->replace(' ', '-')->toString(),
            'user_id' => $this->input('user_id') ?: null,
        ]);
    }
}
