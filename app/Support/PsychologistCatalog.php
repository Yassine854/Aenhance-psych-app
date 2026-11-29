<?php

namespace App\Support;

use App\Models\Expertise;
use App\Models\PsychologistProfile;
use App\Models\Specialisation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PsychologistCatalog
{
    public const EXPERTISE_LIMIT = 8;

    private const MODELS = [
        'specialisation' => Specialisation::class,
        'expertise' => Expertise::class,
    ];

    public static function options(string $kind, bool $includeOther = true)
    {
        return self::MODELS[$kind]::query()
            ->when(! $includeOther, fn ($query) => $query->where(fn ($filter) => $filter
                ->whereNull('catalog_key')->orWhere('catalog_key', '<>', 'other')))
            ->orderByRaw('CASE WHEN catalog_key = ? THEN 2 WHEN catalog_key IS NULL THEN 1 ELSE 0 END', ['other'])
            ->orderBy('id')
            ->get(['id', 'name', 'catalog_key', 'family', 'translations']);
    }

    public static function rules(Request $request): array
    {
        $rules = [];
        foreach (self::MODELS as $kind => $model) {
            $ids = $request->input("{$kind}_ids");
            $other = $model::query()->where('catalog_key', 'other')->value('id');
            $selected = $other !== null && is_array($ids) && in_array($other, $ids);
            $rules["other_{$kind}"] = [
                Rule::excludeIf(! $selected), 'required', 'string', 'max:255',
            ];
        }

        return $rules;
    }

    public static function expertiseLimit(?PsychologistProfile $profile = null): int
    {
        if (! $profile) {
            return self::EXPERTISE_LIMIT;
        }

        $previousCount = $profile->expertises()->count()
            + (int) $profile->catalogProposals()->where('kind', 'expertise')->exists();

        return max(self::EXPERTISE_LIMIT, $previousCount);
    }

    public static function sync(PsychologistProfile $profile, array $data): void
    {
        DB::transaction(function () use ($profile, $data) {
            PsychologistProfile::query()->whereKey($profile->id)->lockForUpdate()->firstOrFail();

            foreach (self::MODELS as $kind => $model) {
                $name = $data["other_{$kind}"] ?? null;
                $ids = $data["{$kind}_ids"] ?? [];
                $relation = $kind.'s';

                $profile->{$relation}()->sync(
                    $model::query()->whereKey($ids)->where(function ($query) {
                        $query->whereNull('catalog_key')->orWhere('catalog_key', '<>', 'other');
                    })->pluck('id')->all()
                );

                $proposals = $profile->catalogProposals()->where('kind', $kind);
                if ($proposals->first()?->name === $name) {
                    continue;
                }

                $proposals->delete();
                if ($name !== null) {
                    $profile->catalogProposals()->create(['kind' => $kind, 'name' => $name]);
                }
            }
        });
    }
}
