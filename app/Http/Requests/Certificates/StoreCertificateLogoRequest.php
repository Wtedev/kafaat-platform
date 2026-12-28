<?php

namespace App\Http\Requests\Certificates;

use App\Models\TrainingProgram;
use Illuminate\Foundation\Http\FormRequest;

class StoreCertificateLogoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $program = $this->route('program');

        return $program instanceof TrainingProgram
            && ($this->user()?->can('designCertificate', $program) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'logo' => ['required', 'file', 'max:2048'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'logo.required' => 'اختر صورة لشعار البرنامج.',
            'logo.file' => 'الملف يجب أن يكون صورة PNG أو JPG.',
            'logo.max' => 'حجم الصورة يجب ألا يتجاوز 2 ميغابايت.',
        ];
    }
}
