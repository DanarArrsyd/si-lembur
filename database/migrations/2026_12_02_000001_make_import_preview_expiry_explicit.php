<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['employee_import_previews', 'holiday_import_previews'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                // MariaDB 10.6 dapat menambahkan ON UPDATE CURRENT_TIMESTAMP ke kolom TIMESTAMP pertama.
                $table->dateTime('expires_at')->change();
            });
        }
    }

    public function down(): void
    {
        foreach (['employee_import_previews', 'holiday_import_previews'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->timestamp('expires_at')->change();
            });
        }
    }
};
