<?php

declare(strict_types=1);

namespace App\Http\Requests\Panel\Admin;

use Illuminate\Foundation\Http\FormRequest;

final class ResetUserPasswordRequest extends FormRequest
{
    protected $redirectRoute = 'panel.admin.users.index';

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['password' => self::passwordRules()];
    }

    /** @return list<string> */
    public static function passwordRules(): array
    {
        // Bcrypt menerima maksimal 72 byte dan tidak menerima byte NUL.
        return ['bail', 'required', 'string', 'min:8', 'regex:/\A[^\x00]{1,72}\z/'];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return self::passwordMessages();
    }

    /** @return array<string, string> */
    public static function passwordMessages(): array
    {
        return [
            'password.required' => 'Isi kata sandi.',
            'password.string' => 'Kata sandi harus berupa teks.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'password.regex' => 'Gunakan kata sandi tanpa karakter kontrol NUL dan maksimal 72 byte.',
        ];
    }
}
