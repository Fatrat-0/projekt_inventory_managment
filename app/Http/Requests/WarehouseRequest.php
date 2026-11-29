<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class WarehouseRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function messages(): array
    {
        return [
            'warehouse_name.required' => 'Add meg a raktár nevét.',
            'warehouse_name.*' => 'A raktárnév legfeljebb 100 karakteres szöveg lehet.',
            'location.required' => 'Add meg a raktár címét vagy lokációját.',
            'location.*' => 'A cím / lokáció legfeljebb 255 karakteres szöveg lehet.',
        ] + \App\Services\MasterDataEditor::messages();
    }

    public function rules(): array
    {
        return ['warehouse_name' => 'required|string|max:100', 'location' => 'required|string|max:255']
            + ($this->isMethod('PUT') || $this->isMethod('PATCH') ? \App\Services\MasterDataEditor::rules() : []);
    }

    public function attributes(): array
    {
        return ['warehouse_name' => 'raktár neve', 'location' => 'cím / lokáció'] + \App\Services\MasterDataEditor::attributes();
    }
}
