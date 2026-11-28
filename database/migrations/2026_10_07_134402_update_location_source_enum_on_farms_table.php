<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 'polygon' is renamed to 'live' now that farm boundaries are always GPS-point
     * based (Live GPS Capture or Manual GPS Entry) rather than drawn on the map.
     */
    public function up(): void
    {
        // Widen the enum first so 'live' is a valid value before any row is set to it.
        $this->setSources(['polygon', 'live', 'manual', 'corrected'], 'polygon');
        DB::statement("UPDATE farms SET location_source = 'live' WHERE location_source = 'polygon'");
        $this->setSources(['live', 'manual', 'corrected'], 'live');
    }

    public function down(): void
    {
        $this->setSources(['polygon', 'live', 'manual', 'corrected'], 'polygon');
        DB::statement("UPDATE farms SET location_source = 'polygon' WHERE location_source = 'live'");
        $this->setSources(['polygon', 'manual', 'corrected'], 'polygon');
    }

    /** MySQL can MODIFY an enum in place; SQLite (local dev) needs Laravel's table rebuild. */
    private function setSources(array $sources, string $default): void
    {
        if (DB::getDriverName() === 'mysql') {
            $list = implode(', ', array_map(fn ($s) => "'{$s}'", $sources));
            DB::statement("ALTER TABLE farms MODIFY location_source ENUM({$list}) NOT NULL DEFAULT '{$default}'");
            return;
        }

        Schema::table('farms', function (Blueprint $table) use ($sources, $default) {
            $table->enum('location_source', $sources)->default($default)->change();
        });
    }
};
