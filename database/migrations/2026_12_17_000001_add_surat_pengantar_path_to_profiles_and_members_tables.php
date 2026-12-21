<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('participant_profiles', function (Blueprint $table) {
            $table->string('surat_pengantar_path')->nullable()->after('cv_path');
        });

        Schema::table('application_members', function (Blueprint $table) {
            $table->string('surat_pengantar_path')->nullable()->after('cv_path');
        });
    }

    public function down(): void
    {
        Schema::table('participant_profiles', function (Blueprint $table) {
            $table->dropColumn('surat_pengantar_path');
        });

        Schema::table('application_members', function (Blueprint $table) {
            $table->dropColumn('surat_pengantar_path');
        });
    }
};
