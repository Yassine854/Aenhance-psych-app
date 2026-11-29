<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PROPOSALS = 'psychologist_catalog_proposals';

    public function up(): void
    {
        // MySQL may retain schema changes from a failed migration.
        foreach (['specialisations', 'expertises'] as $catalog) {
            $columns = Schema::getColumnListing($catalog);
            if (array_diff(['catalog_key', 'family', 'translations'], $columns)) {
                Schema::table($catalog, function (Blueprint $table) use ($columns) {
                    if (! in_array('catalog_key', $columns, true)) {
                        $table->string('catalog_key')->nullable();
                    }
                    if (! in_array('family', $columns, true)) {
                        $table->string('family')->nullable();
                    }
                    if (! in_array('translations', $columns, true)) {
                        $table->json('translations')->nullable();
                    }
                });
            }

            if (! Schema::hasIndex($catalog, ['catalog_key'], 'unique')) {
                Schema::table($catalog, fn (Blueprint $table) => $table->unique('catalog_key'));
            }
        }

        if (! Schema::hasTable(self::PROPOSALS)) {
            Schema::create(self::PROPOSALS, function (Blueprint $table) {
                $table->id();
                $table->foreignId('psychologist_profile_id')->constrained()->cascadeOnDelete();
                $table->string('kind');
                $table->string('name');
                $table->string('status')->default('pending');
                $table->timestamps();
            });
        }

        if (! Schema::hasIndex(self::PROPOSALS, ['psychologist_profile_id', 'kind'], 'unique')) {
            Schema::table(self::PROPOSALS, fn (Blueprint $table) => $table->unique(
                ['psychologist_profile_id', 'kind'],
                'psych_catalog_profile_kind_unique'
            ));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists(self::PROPOSALS);

        foreach (['specialisations', 'expertises'] as $catalog) {
            Schema::table($catalog, function (Blueprint $table) {
                $table->dropUnique(['catalog_key']);
                $table->dropColumn(['catalog_key', 'family', 'translations']);
            });
        }
    }
};
