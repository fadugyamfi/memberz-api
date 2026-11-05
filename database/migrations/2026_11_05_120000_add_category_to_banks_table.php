<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const GHANA = 80;

    /** Defunct/merged Ghana banks. Production already flags all but HFC and TRB; listing them all makes old dev DBs converge too. */
    private const RETIRED = ['ARB', 'BOB', 'ENRB', 'FCPB', 'HFC', 'ICB', 'TRB', 'TB', 'UNI', 'UT', 'GNB'];

    /** In-place corrections: [match, changes]. Runs before the upserts (Republic needs its short_code first). */
    private const UPDATES = [
        [['short_code' => 'BSIC'], ['swift_code' => 'OMBLGHAC']],
        [['short_code' => 'GCB'], ['name' => 'GCB Bank Plc']],
        [['short_code' => 'GTB'], ['name' => 'Guaranty Trust Bank (Ghana) Limited']],
        [['name' => 'Republic Bank Ghana Limited'], ['short_code' => 'RBG']],
    ];

    /** Upserted by short_code. Keep in sync with BanksTableSeeder ids 32-38. */
    private const ROWS = [
        ['name' => 'Consolidated Bank Ghana Limited', 'short_code' => 'CBG', 'swift_code' => 'CBGHGHAC', 'category' => 'BANK'],
        ['name' => 'FBNBank Ghana Limited', 'short_code' => 'FBN', 'swift_code' => 'INCEGHAC', 'category' => 'BANK'],
        ['name' => 'Republic Bank Ghana Limited', 'short_code' => 'RBG', 'swift_code' => 'HFCAGHAC', 'category' => 'BANK'],
        ['name' => 'First National Bank (Ghana) Limited', 'short_code' => 'FNB', 'swift_code' => 'FIRNGHAC', 'category' => 'BANK'],
        ['name' => 'MTN Mobile Money', 'short_code' => 'MTN', 'swift_code' => null, 'category' => 'TELCO'],
        ['name' => 'AT Money (AirtelTigo)', 'short_code' => 'AT', 'swift_code' => null, 'category' => 'TELCO'],
        ['name' => 'Telecel Cash', 'short_code' => 'TCL', 'swift_code' => null, 'category' => 'TELCO'],
    ];

    public function up(): void
    {
        Schema::table('banks', function (Blueprint $table) {
            $table->enum('category', ['BANK', 'TELCO', 'RETAIL_MERCHANT'])->default('BANK')->after('swift_code');
        });

        // Fresh/test databases have no countries yet (FK banks_ibfk_1); BanksTableSeeder covers those.
        if (! DB::table('countries')->where('id', self::GHANA)->exists()) {
            return;
        }

        $now = now();
        $ghana = fn () => DB::table('banks')->where('country_id', self::GHANA);

        $ghana()->whereIn('short_code', self::RETIRED)->update(['deleted' => 1, 'modifid' => $now]);

        foreach (self::UPDATES as [$match, $changes]) {
            $ghana()->where($match)->update($changes + ['modifid' => $now]);
        }

        foreach (self::ROWS as $row) {
            DB::table('banks')->updateOrInsert(
                ['country_id' => self::GHANA, 'short_code' => $row['short_code']],
                $row + ['modifid' => $now, 'deleted' => 0]
            );
        }
    }

    /** Data changes are corrections and new rows may already be referenced, so only the column is reverted. */
    public function down(): void
    {
        Schema::table('banks', fn (Blueprint $table) => $table->dropColumn('category'));
    }
};
