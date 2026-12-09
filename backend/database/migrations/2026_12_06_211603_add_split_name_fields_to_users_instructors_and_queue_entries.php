<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('first_name')->nullable()->after('name');
            $table->string('middle_name')->nullable()->after('first_name');
            $table->string('last_name')->nullable()->after('middle_name');
            $table->string('suffix', 10)->nullable()->after('last_name');
        });

        Schema::table('instructors', function (Blueprint $table): void {
            $table->string('first_name')->nullable()->after('name');
            $table->string('middle_name')->nullable()->after('first_name');
            $table->string('last_name')->nullable()->after('middle_name');
            $table->string('suffix', 10)->nullable()->after('last_name');
        });

        Schema::table('queue_entries', function (Blueprint $table): void {
            $table->string('first_name')->nullable()->after('customer_name');
            $table->string('middle_name')->nullable()->after('first_name');
            $table->string('last_name')->nullable()->after('middle_name');
            $table->string('suffix', 10)->nullable()->after('last_name');
        });

        $this->backfillNames('users', 'name');
        $this->backfillNames('instructors', 'name');
        $this->backfillNames('queue_entries', 'customer_name');

        foreach (['users', 'instructors', 'queue_entries'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->string('first_name')->nullable(false)->change();
                $table->string('last_name')->nullable(false)->change();
            });
        }
    }

    public function down(): void
    {
        foreach (['queue_entries', 'instructors', 'users'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropColumn(['first_name', 'middle_name', 'last_name', 'suffix']);
            });
        }
    }

    private function backfillNames(string $tableName, string $legacyNameColumn): void
    {
        DB::table($tableName)
            ->select(['id', $legacyNameColumn])
            ->orderBy('id')
            ->chunkById(100, function ($records) use ($tableName, $legacyNameColumn): void {
                foreach ($records as $record) {
                    $parts = preg_split('/\s+/u', trim((string) $record->{$legacyNameColumn}), -1, PREG_SPLIT_NO_EMPTY) ?: [];
                    $suffixes = ['jr.' => 'Jr.', 'sr.' => 'Sr.', 'ii' => 'II', 'iii' => 'III', 'iv' => 'IV', 'v' => 'V'];
                    $suffix = null;

                    if (count($parts) > 1 && isset($suffixes[strtolower(end($parts))])) {
                        $suffix = $suffixes[strtolower((string) array_pop($parts))];
                    }

                    $firstName = array_shift($parts) ?? 'Unknown';
                    $lastName = count($parts) > 0 ? array_pop($parts) : $firstName;
                    $middleName = $parts === [] ? null : implode(' ', $parts);

                    DB::table($tableName)
                        ->where('id', $record->id)
                        ->update([
                            'first_name' => $firstName,
                            'middle_name' => $middleName,
                            'last_name' => $lastName,
                            'suffix' => $suffix,
                        ]);
                }
            });
    }
};
