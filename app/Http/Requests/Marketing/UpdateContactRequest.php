<?php

namespace App\Http\Requests\Marketing;

use App\Models\MarketingContact;
use App\Services\Marketing\PhoneNormalizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateContactRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => 'required_without:organization|nullable|string|max:255',
            'phone' => 'required|string|max:50',
            'organization' => 'nullable|string|max:255',
            'email' => 'nullable|email|max:255',
            'designation' => 'nullable|string|max:120',
            'contact_type' => 'nullable|string|max:40',
            'website' => 'nullable|string|max:255',
            'address' => 'nullable|string|max:500',
            'area' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:255',
            'state' => 'nullable|string|max:255',
            'pincode' => 'nullable|string|max:10',
            'source' => 'nullable|string|max:120',
            'notes' => 'nullable|string|max:2000',
            'interest_status' => 'nullable|in:new,contacted,interested,not_interested,converted',
            'marketing_status' => 'required|string|in:active,opted_out,suppressed',
            'tags' => 'nullable|array',
            'tags.*' => 'string|max:100',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required_without' => 'Add a contact person, or the organization they work for.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $phone = $this->input('phone');
            if (empty($phone)) {
                return;
            }

            if (! PhoneNormalizer::isValid($phone)) {
                $v->errors()->add('phone', 'Invalid phone number format.');

                return;
            }

            $normalized = PhoneNormalizer::normalize($phone);
            $orgId = auth()->user()?->organization_id;
            $contactId = $this->route('contact');

            if ($contactId instanceof MarketingContact) {
                $contactId = $contactId->id;
            }

            $exists = MarketingContact::query()
                ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
                ->where('normalized_phone', $normalized)
                ->where('id', '!=', $contactId)
                ->exists();

            if ($exists) {
                $v->errors()->add('phone', 'A contact with this phone number already exists.');
            }
        });
    }
}
