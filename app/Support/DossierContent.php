<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

class DossierContent
{
    public static function matches(array $current, array $incoming): bool
    {
        foreach (range(1, 12) as $part) {
            $current['sections'][$part] ??= [];
            $incoming['sections'][$part] ??= [];
        }

        return self::orderKeys($current) === self::orderKeys($incoming);
    }

    private static function orderKeys(array $content): array
    {
        ksort($content);
        foreach ($content as &$value) {
            if (is_array($value)) {
                $value = self::orderKeys($value);
            }
        }

        return $content;
    }

    public static function validate(array $content, bool $signing, string $locale = 'en'): void
    {
        $fail = static function (string $key, array $parameters = []) use ($locale): never {
            throw ValidationException::withMessages(['content' => PatientRecordTranslation::message($locale, $key, $parameters)]);
        };
        $schema = json_decode(file_get_contents(resource_path('dossier-schema.json')), true, 512, JSON_THROW_ON_ERROR);
        foreach ($content['sections'] as $id => $answers) {
            if (! in_array((int) $id, range(1, 12), true) || ! is_array($answers)) $fail('invalidSection');
        }
        foreach ($schema as $section) {
            $entries = $section['id'] === 13 ? $content['followups'] : [$content['sections'][$section['id']] ?? []];
            foreach ($entries as $answers) {
                if (! is_array($answers)) $fail('invalidSession');
                foreach ($answers as $key => $answer) {
                    if (str_ends_with((string) $key, '_other') && $answer !== null && (! is_string($answer) || mb_strlen($answer) > 2000)) $fail('invalidOther');
                }
                foreach ($section['fields'] as $field) {
                    $parameters = ['field' => PatientRecordTranslation::term($locale, $field['label'])];
                    $value = $answers[$field['id']] ?? null;
                    $visible = ! $field['when'] || in_array($field['when'][1], (array) ($answers[$field['when'][0]] ?? []), true);
                    if ($signing && $visible && $field['id'] !== 'remote_checks' && in_array($field['type'], ['select', 'multi'], true) && ($value === null || $value === '' || $value === [])) {
                        // Diagnosis source is irrelevant when no diagnosis was reported.
                        if ($field['id'] === 'diagnosis_source' && ! array_diff($answers['diagnoses'] ?? [], ['No previously reported diagnosis', 'Unknown'])) continue;
                        $fail('requiredField', $parameters + ['part' => $section['id']]);
                    }
                    if ($value === null || $value === '' || $value === []) continue;
                    if ($field['type'] === 'select') {
                        if (! is_string($value) || ! in_array($value, $field['options'], true)) $fail('invalidResponse', $parameters);
                    } elseif ($field['type'] === 'multi') {
                        if (! is_array($value) || array_filter($value, fn ($v) => ! is_string($v) || ! in_array($v, $field['options'], true))) $fail('invalidChoices', $parameters);
                        $exclusive = array_filter($value, fn ($v) => preg_match('/^(No |None|Unknown$|Not assessed$|Not disclosed$|Not explored$|Not identified$|Not yet determined$|Unable to assess reliably$|Not observable$|Uncertain$|Reason for consultation not yet clear$|Living alone$)/', $v));
                        if ($exclusive && count($value) > 1) $fail('conflictingAnswers', $parameters);
                    } elseif (in_array($field['type'], ['medications', 'substances', 'diagnoses', 'goals', 'measures'], true)) {
                        if (! is_array($value) || count($value) > ($field['type'] === 'goals' ? 3 : 200)) $fail('invalidEntries', $parameters);
                        foreach ($value as $row) {
                            if (! is_array($row)) $fail('invalidRow', $parameters);
                            foreach ($row as $cell) if ($cell !== null && (! is_string($cell) || mb_strlen($cell) > 2000)) $fail('invalidEntry', $parameters);
                        }
                    } elseif (! is_string($value) || mb_strlen($value) > 15000) $fail('invalidText', $parameters);
                    if ($signing && $visible && in_array('Other', (array) $value, true) && ! trim($answers[$field['id'].'_other'] ?? '')) $fail('specifyOtherRequired', $parameters);
                }
                if ($signing && in_array('Treatment completion / Discharge', $answers['next_steps'] ?? [], true) && empty($answers['discharge_notes'])) $fail('completeDischarge');
            }
        }
    }
}
