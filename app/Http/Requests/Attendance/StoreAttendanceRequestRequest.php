<?php

namespace App\Http\Requests\Attendance;

use App\Enums\AttendanceRequestType;
use App\Models\AttendanceRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

class StoreAttendanceRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', AttendanceRequest::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'shift_session_id' => ['nullable', 'integer', 'exists:shift_sessions,id'],
            'type' => ['required', new Enum(AttendanceRequestType::class)],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i'],
            'total_minutes' => ['nullable', 'integer', 'min:1', 'max:10080'],
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'user_id' => $this->input('user_id') ?: null,
            'branch_id' => $this->input('branch_id') ?: null,
            'shift_session_id' => $this->input('shift_session_id') ?: null,
            'start_time' => $this->input('start_time') ?: null,
            'end_time' => $this->input('end_time') ?: null,
            'total_minutes' => $this->input('total_minutes') ?: null,
        ]);
    }
}
