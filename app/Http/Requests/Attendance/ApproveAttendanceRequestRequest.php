<?php

namespace App\Http\Requests\Attendance;

use App\Models\AttendanceRequest;
use Illuminate\Foundation\Http\FormRequest;

class ApproveAttendanceRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        $attendanceRequest = $this->route('attendanceRequest');

        return $attendanceRequest instanceof AttendanceRequest
            && ($this->user()?->can('approve', $attendanceRequest) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'approval_notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
