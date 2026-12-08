<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Until now a voter's study programme was read out of their student number,
 * which is wrong for anyone who transferred: the number they were given on
 * day one never changes, so a student who moved from Informatika to Sistem
 * Informasi kept being offered the Informatika HIMA ballot.
 *
 * Two columns, because the two answers come from different places and must not
 * overwrite each other: prodi_id is what SISKA says, refreshed on every pull;
 * prodi_override_id is a decision an admin made by hand, which no automated
 * job is allowed to undo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('prodi_id')->nullable()->after('nim');
            $table->string('prodi_override_id')->nullable()->after('prodi_id');

            $table->foreign('prodi_id')
                ->references('id_prodi')
                ->on('prodis')
                ->nullOnDelete();

            $table->foreign('prodi_override_id')
                ->references('id_prodi')
                ->on('prodis')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['prodi_id']);
            $table->dropForeign(['prodi_override_id']);
            $table->dropColumn(['prodi_id', 'prodi_override_id']);
        });
    }
};
