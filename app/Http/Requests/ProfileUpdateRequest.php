<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    protected $redirectRoute = 'profile.edit';
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($this->user()->id),
            ],
            'current_password' => [
                Rule::excludeIf($this->input('email') === $this->user()->email),
                ...\App\Support\PasswordPolicy::existingRules('current_password:web'),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Add meg a nevedet.',
            'name.*' => 'A név legfeljebb 255 karakteres szöveg lehet.',
            'email.required' => 'Add meg az e-mail-címedet.',
            'email.unique' => 'Ez az e-mail-cím már használatban van.',
            'email.*' => 'Adj meg érvényes, kisbetűs e-mail-címet, legfeljebb 255 karakterrel.',
            'current_password.*' => 'Az e-mail-cím módosításához add meg a jelenlegi jelszavadat.',
        ];
    }
}
