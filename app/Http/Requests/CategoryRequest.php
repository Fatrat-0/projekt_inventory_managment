<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CategoryRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function messages(): array
    {
        return [
            'category_name.required' => 'Add meg a kategória nevét.',
            'category_name.*' => 'A kategórianév legfeljebb 100 karakteres szöveg lehet.',
            'parent_id.*' => 'Válassz létező szülőkategóriát, vagy hagyd üresen a mezőt.',
            'default_item_min_stock.*' => 'A termékenkénti minimum 0 és 2 147 483 647 közötti egész szám lehet.',
            'aggregate_min_stock.*' => 'A kategóriaminimum 0 és 2 147 483 647 közötti egész szám lehet.',
        ] + \App\Services\MasterDataEditor::messages();
    }

    public function rules(): array
    {
        return [
            'category_name' => 'required|string|max:100',
            'parent_id' => 'nullable|integer|exists:categories,category_id',
            'default_item_min_stock' => 'nullable|integer|min:0|max:2147483647',
            'aggregate_min_stock' => 'nullable|integer|min:0|max:2147483647',
        ] + ($this->isMethod('PUT') || $this->isMethod('PATCH') ? \App\Services\MasterDataEditor::rules() : []);
    }

    public function attributes(): array
    {
        return ['category_name' => 'kategória neve', 'parent_id' => 'szülő kategória', 'default_item_min_stock' => 'termékenkénti minimum', 'aggregate_min_stock' => 'kategória minimum']
            + \App\Services\MasterDataEditor::attributes();
    }
}
