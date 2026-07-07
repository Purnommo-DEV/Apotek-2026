<?php

namespace App\Http\Resources\Api\V1;

use App\Http\Resources\Api\V1\Concerns\FormatsApiValues;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DoctorResource extends JsonResource
{
    use FormatsApiValues;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'specialization' => $this->specialization,
            'sip_number' => $this->sip_number,
            'str_number' => $this->str_number,
            'phone' => $this->phone,
            'email' => $this->email,
            'service_fee' => $this->decimal($this->service_fee),
            'status' => $this->enum($this->status),
            'notes' => $this->notes,
            'created_at' => $this->dateTimeString($this->created_at),
            'updated_at' => $this->dateTimeString($this->updated_at),
        ];
    }
}
