<?php

namespace App\Support;

class PatientRecordTranslation
{
    private static array $catalogs = [];

    private static function catalog(string $locale): array
    {
        $locale = in_array($locale, ['en', 'fr', 'ar'], true) ? $locale : 'en';

        return self::$catalogs[$locale] ??= json_decode(
            file_get_contents(resource_path("js/i18n/$locale.json")), true, 512, JSON_THROW_ON_ERROR
        )['patientRecord'];
    }

    public static function message(string $locale, string $key, array $parameters = []): string
    {
        $message = self::catalog($locale)['ui'][$key];
        foreach ($parameters as $name => $value) {
            $message = str_replace('{'.$name.'}', (string) $value, $message);
        }

        return $message;
    }

    public static function term(string $locale, string $text): string
    {
        $key = array_search($text, self::catalog('en')['terms'], true);

        return $key === false ? $text : self::catalog($locale)['terms'][$key];
    }
}
