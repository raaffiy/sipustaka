<?php

namespace App\Http\Requests;

use App\Models\Loan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateLoanRequest extends FormRequest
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
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $tanggalPinjam = $this->input('tanggal_pinjam');

        if ($tanggalPinjam === null && $this->route('id') !== null) {
            $tanggalPinjam = Loan::find($this->route('id'))?->tanggal_pinjam?->format('Y-m-d');
        }

        $tanggalKembaliRules = ['sometimes', 'nullable', 'date'];

        if (is_string($tanggalPinjam) && $tanggalPinjam !== '') {
            $tanggalKembaliRules[] = 'after_or_equal:'.$tanggalPinjam;
        }

        return [
            'book_id' => ['sometimes', 'required', 'integer', 'exists:books,id'],
            'tanggal_pinjam' => ['sometimes', 'required', 'date'],
            'tanggal_kembali' => $tanggalKembaliRules,
            'status' => ['sometimes', 'required', 'string', Rule::in(['Dipinjam', 'Dikembalikan'])],
        ];
    }
}

