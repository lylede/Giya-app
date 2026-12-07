<?php

use App\Models\Church;
use App\Models\ChurchService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marks a fee as an estimate, then gives every church the usual four
 * services (baptism, confirmation, wedding, funeral) with estimated fees.
 * Services the admin already priced are left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('church_services', function (Blueprint $table) {
            $table->boolean('is_estimate')->default(false)->after('is_active');
        });

        Church::query()->select('id')->orderBy('id')->each(fn (Church $c) => ChurchService::fillEstimates($c));
    }

    public function down(): void
    {
        Schema::table('church_services', function (Blueprint $table) {
            $table->dropColumn('is_estimate');
        });
    }
};
