<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->setStatuses(['pending', 'in_progress', 'completed', 'cancelled']);
    }

    public function down(): void
    {
        $this->setStatuses(['pending', 'completed', 'cancelled']);
    }

    /** MySQL can MODIFY an enum in place; SQLite (local dev) needs Laravel's table rebuild. */
    private function setStatuses(array $statuses): void
    {
        if (DB::getDriverName() === 'mysql') {
            $list = implode(', ', array_map(fn ($s) => "'{$s}'", $statuses));
            DB::statement("ALTER TABLE soil_test_assignments MODIFY status ENUM({$list}) NOT NULL DEFAULT 'pending'");
            return;
        }

        Schema::table('soil_test_assignments', function (Blueprint $table) use ($statuses) {
            $table->enum('status', $statuses)->default('pending')->change();
        });
    }
};
