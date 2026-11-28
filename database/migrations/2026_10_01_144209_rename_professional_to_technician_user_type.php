<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Widen the enum first so both the old and new value are valid while
        // the data migrates, then narrow it back down once nothing uses
        // 'professional' anymore — MySQL rejects rows holding a value that
        // isn't in the enum at the moment of the ALTER.
        $this->setUserTypes(['farmer','professional','admin','technician']);
        DB::table('users')->where('user_type', 'professional')->update(['user_type' => 'technician']);
        $this->setUserTypes(['farmer','technician','admin']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $this->setUserTypes(['farmer','professional','admin','technician']);
        DB::table('users')->where('user_type', 'technician')->update(['user_type' => 'professional']);
        $this->setUserTypes(['farmer','professional','admin']);
    }

    /** MySQL can MODIFY an enum in place; SQLite (local dev) needs Laravel's table rebuild. */
    private function setUserTypes(array $types): void
    {
        if (DB::getDriverName() === 'mysql') {
            $list = implode(',', array_map(fn ($t) => "'{$t}'", $types));
            DB::statement("ALTER TABLE users MODIFY user_type ENUM({$list}) DEFAULT 'farmer'");
            return;
        }

        Schema::table('users', function (Blueprint $table) use ($types) {
            $table->enum('user_type', $types)->default('farmer')->change();
        });
    }
};
