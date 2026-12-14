<?php

use App\Models\KerjaPraktikFormGuide;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('kerja_praktik_form_guides', function (Blueprint $table) {
            $table->string('previous_slot', 40)->nullable()->after('slot');
        });

        DB::table('kerja_praktik_form_guides')
            ->whereIn('slot', [KerjaPraktikFormGuide::SLOT_CANCELLATION, KerjaPraktikFormGuide::SLOT_REJECTION])
            ->update(['previous_slot' => DB::raw('slot'), 'slot' => KerjaPraktikFormGuide::SLOT_HISTORY]);
    }

    public function down(): void
    {
        DB::table('kerja_praktik_form_guides')->whereNotNull('previous_slot')->update(['slot' => DB::raw('previous_slot')]);
        Schema::table('kerja_praktik_form_guides', function (Blueprint $table) {
            $table->dropColumn('previous_slot');
        });
    }
};
