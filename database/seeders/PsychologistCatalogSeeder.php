<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PsychologistCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $catalog = json_decode(file_get_contents(__DIR__.'/psychologist-catalog.json'), true, 512, JSON_THROW_ON_ERROR);

        DB::transaction(function () use ($catalog) {
            foreach ($catalog as [$table, $key, $family, $fr, $en, $ar]) {
                $id = DB::table($table)->where('catalog_key', $key)->value('id')
                    ?? DB::table($table)->whereNull('catalog_key')->where('name', $fr)->orderBy('id')->value('id');

                $attributes = [
                    'catalog_key' => $key,
                    'family' => $family,
                    'name' => $fr,
                    'translations' => json_encode(compact('fr', 'en', 'ar'), JSON_THROW_ON_ERROR),
                ];

                if ($id) {
                    DB::table($table)->where('id', $id)->update($attributes);
                } else {
                    DB::table($table)->insert($attributes + ['created_at' => now(), 'updated_at' => now()]);
                }
            }
        });
    }
}
