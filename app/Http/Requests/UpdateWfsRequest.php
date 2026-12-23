<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Schema;

class UpdateWfsRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return auth()->check() && auth()->user()->hasAnyRole(['super_admin', 'admin']);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'layerId'   => 'required|string',
            'featureId' => 'required|string',
            'column'    => 'required|string',
            'value'     => 'required',
        ];
    }

    /**
     * Custom "after" validation hook.
     */
    public function after(): array
    {
        return [
            function (\Illuminate\Validation\Validator $validator) {
                $column = strtolower($this->input('column', ''));
                $value = $this->input('value');

                // Validasi whitelist kolom: pastikan kolom benar-benar ada di tabel
                $tableName = str_replace(config('map.workspace', 'webgis') . ':', '', $this->input('layerId', ''));
                $validCols = Schema::getColumnListing($tableName);

                if (!empty($validCols) && !in_array($this->input('column'), $validCols)) {
                    $validator->errors()->add('column', 'Kolom tidak valid untuk tabel ini.');
                    return; // Tidak perlu validasi lanjutan jika kolom tidak valid
                }
                

            }
        ];
    }
}
