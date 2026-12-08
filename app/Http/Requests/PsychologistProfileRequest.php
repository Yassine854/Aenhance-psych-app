<?php

namespace App\Http\Requests;

use App\Models\PsychologistProfile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

class PsychologistProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null; // require auth; refine as needed
    }

    protected function prepareForValidation(): void
    {
        // Admin Create.vue posts availabilities as JSON in FormData.
        $raw = $this->input('availabilities');
        if (is_string($raw) && $raw !== '') {
            try {
                $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
                $this->merge(['availabilities' => $decoded]);
            } catch (\Throwable $e) {
                // Leave as-is; validation will surface a clean error.
            }
        }

        // Some clients may send languages as a JSON string in FormData.
        $rawLang = $this->input('languages');
        if (is_string($rawLang) && $rawLang !== '') {
            try {
                $decoded = json_decode($rawLang, true, 512, JSON_THROW_ON_ERROR);
                if (is_array($decoded)) {
                    $this->merge(['languages' => $decoded]);
                }
            } catch (\Throwable $e) {
                // Leave as-is; validation will surface a clean error.
            }
        }

        // Normalize languages to lowercase for consistency
        $langs = $this->input('languages');
        if (is_array($langs)) {
            $normalized = array_map('strtolower', array_filter($langs, 'is_string'));
            $this->merge(['languages' => array_values($normalized)]);
        }

        if ($this->input('specialisation_ids') === '[]') {
            $this->merge(['specialisation_ids' => []]);
        }

        // Some clients may send expertise_ids as a JSON string when using FormData.
        $rawExp = $this->input('expertise_ids');
        if (is_string($rawExp) && $rawExp !== '') {
            try {
                $decoded = json_decode($rawExp, true, 512, JSON_THROW_ON_ERROR);
                if (is_array($decoded)) {
                    $this->merge(['expertise_ids' => $decoded]);
                }
            } catch (\Throwable $e) {
                // Leave as-is; validation will surface a clean error.
            }
        }
    }

    public function rules(): array
    {
        // For create we require key fields; for update we make them nullable.
        // Be robust to method spoofing when the client sends POST with _method=PUT/PATCH.
        $spoofed = strtoupper((string) $this->input('_method', ''));
        $effectiveMethod = $spoofed !== '' ? $spoofed : strtoupper($this->method());
        $isCreate = $effectiveMethod === 'POST';

        $hasCustomSpecialisation = ! $isCreate && $this->route('psychologist_profile')?->catalogProposals()
            ->where('kind', 'specialisation')->exists();

        return [
            'user_id' => ['nullable', 'exists:users,id'],
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'languages' => ['required', 'array', 'min:1'],
            'languages.*' => ['required', 'string', 'distinct', 'in:english,french,arabic'],
            'specialisation_ids' => $hasCustomSpecialisation ? ['sometimes', 'array'] : ['required', 'array', 'min:1'],
            'specialisation_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('specialisations', 'id')->where(fn ($query) => $query
                    ->where(fn ($filter) => $filter->whereNull('catalog_key')->orWhere('catalog_key', '<>', 'other'))),
            ],
            'expertise_ids' => ['nullable', 'array'],
            // Each item may be an existing id (integer) or a new tag/name (string/object).
            // Validation is lenient here; controller will normalize/create names as needed.
            'expertise_ids.*' => ['nullable', 'distinct'],
            'phone' => ['required', 'string', 'max:50'],
            'country_code' => ['nullable', 'string', 'max:10'],
            'phone_country' => ['nullable', 'string', 'regex:/^[A-Z]{2}$/D', 'not_in:IL'],
            // diplomas are stored in the separate `psychologist_diplomas` table
            'cv' => ['nullable', 'string', 'max:1024'],
            'gender' => ['nullable', 'string', 'max:50'],
            'country' => ['required', 'string', 'max:100'],
            'city' => ['required', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:255'],
            'date_of_birth' => ['required', 'date'],
            'bio' => ['required', 'string', 'max:'.PsychologistProfile::BIO_MAX_LENGTH],
            'price_per_session' => ['required', 'numeric', 'min:0'],
            'is_approved' => ['nullable', 'boolean'],
            'profile_image_url' => ['nullable', 'string', 'max:1024'],

            // File uploads
            'profile_image' => ['nullable', 'image', 'max:1024'],
            // Accept either a single diploma file (legacy) or multiple diploma files.
            'diploma_file' => ['nullable', 'mimes:pdf', 'max:1024'],
            'diploma_files' => ['nullable', 'array'],
            'diploma_files.*' => ['file', 'mimes:pdf', 'max:1024'],
            // CIN removed
            'cv_file' => [$isCreate ? 'required' : 'nullable', 'mimes:pdf', 'max:1024'],

            // Weekly availability slots
            'availabilities' => ['nullable', 'array'],
            'availabilities.*.day_of_week' => ['required', 'integer', 'between:0,6'],
            'availabilities.*.start_time' => ['required', 'date_format:H:i'],
            'availabilities.*.end_time' => [
                'required',
                'date_format:H:i',
                function ($attribute, $value, $fail) {
                    // attribute looks like availabilities.0.end_time
                    $parts = explode('.', (string) $attribute);
                    $index = $parts[1] ?? null;
                    if ($index === null) {
                        return;
                    }

                    $slots = $this->input('availabilities', []);
                    $start = Arr::get($slots, $index . '.start_time');
                    if (!is_string($start) || !is_string($value)) {
                        return;
                    }

                    $startTs = strtotime('1970-01-01 ' . $start);
                    $endTs = strtotime('1970-01-01 ' . $value);
                    if ($startTs === false || $endTs === false) {
                        return;
                    }

                    if ($endTs <= $startTs) {
                        $fail('The end time must be after the start time.');
                    }
                },
            ],
        ];
    }
}
