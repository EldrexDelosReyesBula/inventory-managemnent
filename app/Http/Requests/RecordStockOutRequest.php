<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Class RecordStockOutRequest
 *
 * Validates outbound stock dispatches and decrements.
 */
class RecordStockOutRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'sku' => ['required', 'string', 'max:50'],
            'quantity' => ['required', 'integer', 'min:1'],
            'dispatch_to' => ['nullable', 'string', 'max:255'],
            'reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * Custom message definitions.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'sku.exists' => 'The specified product SKU was not found in the inventory.',
            'dispatch_to.max' => 'The dispatch destination must be 255 characters or fewer.',
            'reference.max' => 'The dispatch reference must be 100 characters or fewer.',
            'notes.max' => 'Dispatch notes must be 1,000 characters or fewer.',
        ];
    }
}
