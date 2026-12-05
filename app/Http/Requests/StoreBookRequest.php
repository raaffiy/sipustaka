<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreBookRequest extends FormRequest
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
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'judul' => ['required', 'string', 'max:200'],
            'penulis' => ['required', 'string', 'max:150'],
            'penerbit' => ['required', 'string', 'max:150'],
            'tahun_terbit' => ['required', 'integer', 'min:1000', 'max:2100'],
            'stok' => ['required', 'integer', 'min:0'],
            'cover' => self::coverRules(),
        ];
    }

    /**
     * Get custom validation messages for the request.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return self::coverMessages();
    }

    /**
     * Shared validation rules for uploaded book cover images.
     *
     * @return list<string>
     */
    public static function coverRules(): array
    {
        return ['nullable', 'file', 'max:2048', 'mimes:jpg,jpeg,png'];
    }

    /**
     * Shared validation messages for book cover uploads.
     *
     * @return array<string, string>
     */
    public static function coverMessages(): array
    {
        return [
            'cover.max' => 'Ukuran file sampul maksimal 2 MB.',
            'cover.mimes' => 'Format file sampul harus jpg, jpeg, atau png.',
            'cover.uploaded' => 'File sampul gagal diunggah, periksa ukuran file.',
        ];
    }
}

