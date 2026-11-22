<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('psychologist_profiles')->whereNull('bio')->update(['bio' => '']);

        // SQLite cannot change a column's nullability in place.
        if (DB::getDriverName() === 'sqlite') {
            DB::statement("CREATE TRIGGER psychologist_bio_required_insert
                BEFORE INSERT ON psychologist_profiles WHEN NEW.bio IS NULL
                BEGIN SELECT RAISE(ABORT, 'Psychologist bio cannot be null'); END");
            DB::statement("CREATE TRIGGER psychologist_bio_required_update
                BEFORE UPDATE OF bio ON psychologist_profiles WHEN NEW.bio IS NULL
                BEGIN SELECT RAISE(ABORT, 'Psychologist bio cannot be null'); END");

            return;
        }

        Schema::table('psychologist_profiles', function (Blueprint $table) {
            $table->text('bio')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('DROP TRIGGER IF EXISTS psychologist_bio_required_insert');
            DB::statement('DROP TRIGGER IF EXISTS psychologist_bio_required_update');

            return;
        }

        Schema::table('psychologist_profiles', function (Blueprint $table) {
            $table->text('bio')->nullable()->change();
        });
    }
};
